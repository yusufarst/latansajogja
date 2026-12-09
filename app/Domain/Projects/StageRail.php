<?php

namespace App\Domain\Projects;

use App\Models\Project;

/**
 * The stage rail of the project workspace (docs/04-UI-UX.md §8.4): only the stages that apply, each with a state
 * (done, current, todo) shown as a symbol plus text, and a link where the stage page exists.
 */
final class StageRail
{
    /**
     * @return list<array{key: string, label: string, state: 'done'|'current'|'todo', href: string|null, meta: string|null}>
     */
    public static function for(Project $project, ProjectState $state, NextStepResult $step): array
    {
        $directOrder = $project->hasClientOrder() && $project->client_order_kind !== 'penawaran_disetujui' && $state->quotation === null;
        $stages = [
            'items' => ['Barang & Harga', $state->itemCount > 0, $state->itemCount > 0 ? "{$state->itemCount} barang" : null],
            'order' => [$directOrder ? 'Pesanan klien' : 'Penawaran & Pesanan', $project->hasClientOrder(), null],
            // Done once every item is sent or handed over, nothing waits as a draft and every Surat Jalan is received.
            'deliveries' => [
                $state->serviceOnly ? 'Serah terima' : 'Pengiriman',
                $state->itemCount > 0 && $state->deliveredItems === $state->itemCount && ! $state->draftDelivery && ! $state->sentNotReceived,
                $state->itemCount > 0 && $state->deliveredItems > 0 ? "{$state->deliveredItems} dari {$state->itemCount}" : null,
            ],
            'billing' => ['Tagihan & Pembayaran', $state->billingDone, $state->invoiceCount > 0 ? "{$state->invoiceCount} tagihan" : null],
            'completion' => ['Selesai', $state->closed, null],
        ];

        $rail = [];
        foreach ($stages as $key => [$label, $done, $meta]) {
            $route = StepTargets::STAGE_ROUTES[$key] ?? null;
            $rail[] = [
                'key' => $key,
                'label' => $label,
                'state' => $key === $step->stage && ! $state->closed ? 'current' : ($done ? 'done' : 'todo'),
                'href' => $route ? route($route, $project, false) : null,
                'meta' => $meta,
            ];
        }

        return $rail;
    }
}
