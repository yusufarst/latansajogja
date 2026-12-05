<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Projects and their items (docs/03-DATABASE.md §3.4; BR-10–BR-16). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('projects', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->string('number', 32)->unique();
            $table->foreignId('client_id')->constrained()->restrictOnDelete();
            $table->foreignId('client_unit_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('client_contact_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('title', 200);
            $table->string('channel', 8)->default('reguler');
            $table->string('tax_mode', 10);
            $table->string('status', 24)->default('quotation');
            $table->string('client_order_kind', 24)->nullable();
            $table->string('client_order_number', 100)->nullable();
            $table->date('client_order_date')->nullable();
            $table->timestampTz('order_recorded_at')->nullable();
            $table->jsonb('facts')->default('{}');
            $table->jsonb('pack')->nullable();
            $table->timestampTz('completed_at')->nullable();
            $table->text('completion_note')->nullable();
            $table->timestampTz('cancelled_at')->nullable();
            $table->text('cancel_reason')->nullable();
            $table->uuid('client_uuid')->unique();
            $table->unsignedInteger('version')->default(1);
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();
            $table->unique(['id', 'company_id']);
            $table->index(['company_id', 'status']);
            $table->index('client_id');
        });
        DB::unprepared(<<<'SQL'
            alter table projects add constraint projects_channel_check check (channel in ('reguler', 'siplah'));
            alter table projects add constraint projects_tax_mode_check check (tax_mode in ('exclusive', 'inclusive', 'none'));
            alter table projects add constraint projects_status_check
                check (status in ('quotation', 'active', 'completed', 'completed_with_note', 'cancelled'));
            alter table projects add constraint projects_client_order_kind_check check (client_order_kind is null
                or client_order_kind in ('spk', 'surat_pesanan', 'pesanan_siplah', 'po_klien', 'kontrak', 'penawaran_disetujui'));
            -- BR-12/BR-13: every status after Penawaran has a client order (Batal keeps whatever was recorded).
            alter table projects add constraint projects_order_check check (
                (status in ('quotation', 'cancelled') or order_recorded_at is not null)
                and (status <> 'quotation' or order_recorded_at is null)
                and (order_recorded_at is null or (client_order_kind is not null and client_order_date is not null
                    and (client_order_kind = 'penawaran_disetujui' or client_order_number is not null))));
            alter table projects add constraint projects_cancel_check
                check (status <> 'cancelled' or (cancel_reason is not null and cancelled_at is not null));
            alter table projects add constraint projects_completion_check
                check (status <> 'completed_with_note' or completion_note is not null);
            alter table projects add constraint projects_title_check check (btrim(title) <> '');
            create index projects_title_lower on projects (lower(title));
        SQL);

        Schema::create('project_items', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('company_id');
            $table->unsignedBigInteger('project_id');
            $table->unsignedInteger('position');
            $table->foreignId('product_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('kind', 8)->default('goods');
            $table->string('name', 500);
            $table->text('specification')->nullable();
            $table->decimal('quantity', 14, 3);
            $table->string('unit', 32);
            $table->bigInteger('unit_price');
            $table->timestampsTz();
            $table->index('project_id');
        });
        DB::unprepared(<<<'SQL'
            -- docs/03 §1: a child always shares its project's company; a company change of the project carries it along.
            alter table project_items add constraint project_items_project_fk foreign key (project_id, company_id)
                references projects (id, company_id) on delete restrict on update cascade;
            alter table project_items add constraint project_items_kind_check check (kind in ('goods', 'service'));
            alter table project_items add constraint project_items_quantity_check check (quantity > 0);
            alter table project_items add constraint project_items_price_check check (unit_price >= 0);
            alter table project_items add constraint project_items_name_check check (btrim(name) <> '' and btrim(unit) <> '');
            -- BR-14: round half up (PostgreSQL rounds numeric halves away from zero; amounts are never negative).
            alter table project_items add column amount bigint generated always as (round(quantity * unit_price)::bigint) stored;
        SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('project_items');
        Schema::dropIfExists('projects');
    }
};
