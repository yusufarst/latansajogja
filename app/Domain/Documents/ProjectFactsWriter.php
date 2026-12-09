<?php

namespace App\Domain\Documents;

use App\Exceptions\StaleVersion;
use App\Models\Client;
use App\Models\ClientContact;
use App\Models\Document;
use App\Models\Project;
use App\Models\User;
use App\Support\Activity;
use App\Support\Tx;
use Illuminate\Validation\ValidationException;

/**
 * A-PRJ-06 *Simpan data untuk dokumen*: stores the shared facts on the project and, only when asked, saves the
 * officials back to the client's contacts. One transaction under the project row lock; the project version moves, so a
 * colleague holding an older form is told (409). Drafts need nothing else: they read the facts live.
 */
final class ProjectFactsWriter
{
    /**
     * @param  array<string, mixed>  $facts  the request's facts
     */
    public static function save(Project $project, array $facts, int $version, bool $saveContacts, User $user): Project
    {
        return Tx::run(function () use ($project, $facts, $version, $saveContacts, $user): Project {
            /** @var Project $locked */
            $locked = Project::query()->whereKey($project->id)->lock('for no key update')->firstOrFail();
            if ($locked->status->value === 'cancelled') {
                throw ValidationException::withMessages(['facts' => __('projects.closed')]);
            }
            StaleVersion::check($version, $locked->version, $locked->editor?->name);

            $before = ProjectFacts::of($locked);
            $after = ProjectFacts::normalize($facts);
            $stored = is_array($locked->facts) ? $locked->facts : [];
            unset($stored['f01']);
            $locked->facts = [...$stored, ...$after];
            $locked->save();

            $changes = [];
            foreach ($after as $key => $value) {
                if (($before[$key] ?? null) !== $value) {
                    $changes[$key] = [$before[$key] ?? null, $value];
                }
            }
            if ($saveContacts) {
                $saved = self::saveContacts($locked->client_id, $after);
                if ($saved !== []) {
                    $changes['contacts'] = [null, $saved];
                }
            }
            if ($changes !== []) {
                Activity::log('A-PRJ-06', $locked, $changes, companyId: $locked->company_id, projectId: $locked->id, userId: $user->id);
            }

            return $locked;
        });
    }

    /** How many drafts of the project are *Siap* now (the `{n}` of the success message). */
    public static function readyDrafts(Project $project): int
    {
        $ready = 0;
        foreach (Document::query()->where('project_id', $project->id)->where('status', 'draft')->orderBy('id')->get() as $draft) {
            if (! $draft->type()->isBuilt() || $draft->source_type === 'purchase' || $draft->type === 'LKW') {
                continue;
            }
            $builder = $draft->type()->builder();
            if ($builder->readiness($draft, $builder->build($draft))->ready()) {
                $ready++;
            }
        }

        return $ready;
    }

    /**
     * Creates or updates the client's contacts for the officials entered: a contact with the same name (ignoring
     * case) gets the NIP and position and the role; otherwise a new contact is made. Nothing is ever deleted.
     *
     * @param  array<string, mixed>  $facts  normalised
     * @return list<string> the names saved
     */
    private static function saveContacts(int $clientId, array $facts): array
    {
        /** @var Client $client */
        $client = Client::query()->whereKey($clientId)->lockForUpdate()->firstOrFail();
        $people = [];
        foreach (ProjectFacts::FIELDS as $key => $field) {
            if ($field['role'] === null) {
                continue;
            }
            $entries = $key === 'inspection_team' ? ($facts[$key] ?? []) : (is_array($facts[$key] ?? null) ? [$facts[$key]] : []);
            foreach ($entries as $person) {
                $people[] = [$field['role'], $person];
            }
        }

        $saved = [];
        foreach ($people as [$role, $person]) {
            $contact = ClientContact::query()->where('client_id', $client->id)->whereRaw('lower(name) = ?', [mb_strtolower($person['name'])])
                ->orderByDesc('is_active')->orderBy('id')->first();
            if ($contact === null) {
                $contact = new ClientContact([
                    'name' => $person['name'], 'position' => $person['position'], 'nip' => $person['nip'],
                    'roles' => [$role], 'is_active' => true,
                ]);
                $contact->client_id = $client->id;
                $contact->save();
                Activity::log('A-MD-03', $contact, ['name' => [null, $contact->name], 'roles' => [null, $contact->roles]]);
            } else {
                $roles = $contact->roles;
                $contact->fill([
                    'position' => $person['position'] ?? $contact->position,
                    'nip' => $person['nip'] ?? $contact->nip,
                    'roles' => array_values(array_unique([...$roles, $role])),
                ]);
                $changes = Activity::diff($contact, ['position', 'nip']);
                if ($roles !== $contact->roles) {
                    $changes['roles'] = [$roles, $contact->roles];
                }
                if ($changes !== []) {
                    $contact->save();
                    Activity::log('A-MD-03', $contact, $changes);
                }
            }
            $saved[] = $person['name'];
        }

        return array_values(array_unique($saved));
    }
}
