<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Purchases and their lines (docs/03-DATABASE.md §3.8; BR-80), and the project link of uploads (§3.6). Supplier
 * payments and other project costs arrive with T-PUR-03; received quantities with receiving (S8).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('purchases', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('project_id')->nullable();
            $table->foreignId('supplier_id')->constrained()->restrictOnDelete();
            $table->string('status', 20)->default('draft');
            $table->string('tax_mode', 10);
            $table->date('order_date');
            $table->date('requested_delivery_date')->nullable();
            $table->text('delivery_address')->nullable();
            $table->string('po_title', 32);
            $table->text('notes')->nullable();
            $table->bigInteger('subtotal')->default(0);
            $table->bigInteger('dpp')->nullable();
            $table->bigInteger('ppn')->default(0);
            $table->bigInteger('total')->default(0);
            $table->text('cancel_reason')->nullable();
            $table->timestampTz('cancelled_at')->nullable();
            $table->foreignId('cancelled_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->uuid('client_uuid')->unique();
            $table->unsignedInteger('version')->default(1);
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();
            $table->unique(['id', 'company_id']);
            $table->index(['company_id', 'status']);
            $table->index('project_id');
            $table->index('supplier_id');
        });
        DB::unprepared(<<<'SQL'
            -- docs/03 §1: a project purchase shares its project's company; a company move of the project carries it.
            alter table purchases add constraint purchases_project_fk foreign key (project_id, company_id)
                references projects (id, company_id) on delete restrict on update cascade;
            alter table purchases add constraint purchases_status_check
                check (status in ('draft', 'ordered', 'partially_received', 'received', 'cancelled'));
            alter table purchases add constraint purchases_tax_mode_check check (tax_mode in ('exclusive', 'inclusive', 'none'));
            alter table purchases add constraint purchases_po_title_check check (po_title in ('Purchase Order', 'Surat Pesanan'));
            alter table purchases add constraint purchases_totals_check
                check (subtotal >= 0 and (dpp is null or dpp >= 0) and ppn >= 0 and total >= 0);
            alter table purchases add constraint purchases_cancel_check check (status <> 'cancelled'
                or (cancel_reason is not null and btrim(cancel_reason) <> '' and cancelled_at is not null));
        SQL);

        Schema::create('purchase_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('purchase_id')->constrained()->restrictOnDelete();
            $table->unsignedInteger('position');
            $table->foreignId('product_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('project_item_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('name', 500);
            $table->text('specification')->nullable();
            $table->decimal('quantity', 14, 3);
            $table->string('unit', 32);
            $table->bigInteger('unit_price');
            $table->boolean('into_stock')->default(false);
            $table->timestampsTz();
            $table->index('purchase_id');
            $table->index('project_item_id');
        });
        DB::unprepared(<<<'SQL'
            alter table purchase_lines add constraint purchase_lines_quantity_check check (quantity > 0);
            alter table purchase_lines add constraint purchase_lines_price_check check (unit_price >= 0);
            alter table purchase_lines add constraint purchase_lines_name_check check (btrim(name) <> '' and btrim(unit) <> '');
            -- BR-80: only a product line can go into stock.
            alter table purchase_lines add constraint purchase_lines_stock_check check (product_id is not null or not into_stock);
            alter table purchase_lines add column amount bigint generated always as (round(quantity * unit_price)::bigint) stored;

            -- A line's project item belongs to the purchase's project (docs/03 §3.8).
            create or replace function purchase_lines_item_scope() returns trigger language plpgsql as $$
            begin
                if new.project_item_id is not null and not exists (
                    select 1 from project_items i join purchases p on p.id = new.purchase_id
                    where i.id = new.project_item_id and i.project_id = p.project_id
                ) then
                    raise exception 'The project item is not in the purchase''s project' using errcode = '23514';
                end if;
                return new;
            end;
            $$;
            create trigger purchase_lines_item_scope before insert or update on purchase_lines
                for each row execute function purchase_lines_item_scope();

            -- A project upload belongs to a project of its company.
            alter table attachments add constraint attachments_project_fk foreign key (project_id, company_id)
                references projects (id, company_id) on delete restrict on update cascade;
        SQL);
    }

    public function down(): void
    {
        DB::statement('alter table attachments drop constraint if exists attachments_project_fk');
        Schema::dropIfExists('purchase_lines');
        DB::statement('drop function if exists purchase_lines_item_scope()');
        Schema::dropIfExists('purchases');
    }
};
