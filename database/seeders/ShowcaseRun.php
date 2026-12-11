<?php

namespace Database\Seeders;

use App\Enums\Capability;
use App\Models\Company;
use App\Models\Project;
use App\Models\ProjectItem;
use App\Models\User;

/** What {@see ShowcaseScenario} remembers about one project while it plays its history. */
final class ShowcaseRun
{
    public ?Project $project = null;

    public ?Company $company = null;

    /** @var list<ProjectItem> */
    public array $items = [];

    /** @var list<int> */
    public array $purchases = [];

    /** @var list<int> */
    public array $deliveries = [];

    /** @var list<int> */
    public array $invoices = [];

    /** @var list<int> Deliveries an invoice already bills (per-delivery invoices). */
    public array $invoicedDeliveries = [];

    /** @var list<int> */
    public array $payments = [];

    public ?string $unitName = null;

    public bool $factsDone = false;

    public User $worker;

    /** The person who buys and receives: someone who may see costs. */
    public User $buyer;

    /**
     * @param  array<string, mixed>  $bp
     * @param  list<User>  $workers
     */
    public function __construct(public readonly int $index, public readonly array $bp, array $workers)
    {
        $this->worker = $workers[$index % count($workers)];
        $this->buyer = collect($workers)->first(fn (User $u) => $u->hasCapability(Capability::PurchasesManage)) ?? $workers[0];
    }
}
