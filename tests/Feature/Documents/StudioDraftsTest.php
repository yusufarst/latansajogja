<?php

use App\Domain\Documents\DocumentDrafts;
use App\Domain\Documents\DocumentProfiles;
use App\Models\Project;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\DeliveryScenario;

test('T-V3-PROFILE the studio resolves several draft project numbers together within one company', function () {
    $first = DeliveryScenario::make();
    $other = DeliveryScenario::make('C002');
    $second = Project::factory()->for($first->company)->for($first->project->client)
        ->withItems([['Kertas', '2', 35000]])->create();

    foreach ([$first->project, $second, $other->project] as $project) {
        DocumentDrafts::create($project, 'PNW', (string) Str::uuid(), $first->owner);
    }

    DB::enableQueryLog();
    try {
        $studio = DocumentProfiles::studio($first->company, $first->owner);
        $queries = DB::getQueryLog();
    } finally {
        DB::disableQueryLog();
        DB::flushQueryLog();
    }

    $expected = collect([$first->project->number, $second->number])->sort()->values()->all();
    expect($studio['drafts'])->toHaveCount(2)
        ->and(collect($studio['drafts'])->pluck('project')->sort()->values()->all())->toBe($expected)
        ->and(collect($queries)->filter(fn ($query) => str_contains($query['query'], 'from "projects"'))->count())->toBe(1);
})->group('T-V3-PROFILE');
