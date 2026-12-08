<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Stock (docs/03-DATABASE.md §3.9; BR-100–BR-106): TB, BK and SO records with their lines, one balance per company
 * and product, and the append-only movement ledger. Only `App\Domain\Stock\StockLedger` writes balances and
 * movements. Delivery and return lines arrive with S9, so their movement columns get their foreign keys there.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stock_records', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->string('type', 10);
            $table->string('status', 10);
            $table->string('number', 40)->nullable()->unique();
            $table->string('period_key', 8)->nullable();
            $table->unsignedInteger('sequence')->nullable();
            $table->date('record_date');
            $table->string('source', 10)->nullable();
            $table->unsignedBigInteger('purchase_id')->nullable();
            $table->foreignId('supplier_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('supplier_reference', 100)->nullable();
            $table->string('reason', 10)->nullable();
            $table->unsignedBigInteger('project_id')->nullable();
            $table->string('scope', 10)->nullable();
            $table->text('note')->nullable();
            $table->timestampTz('posted_at')->nullable();
            $table->foreignId('posted_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->text('cancel_reason')->nullable();
            $table->timestampTz('cancelled_at')->nullable();
            $table->foreignId('cancelled_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->uuid('client_uuid')->unique();
            $table->unsignedInteger('version')->default(1);
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();
            $table->index(['company_id', 'type', 'status', 'record_date']);
            $table->index('purchase_id');
            $table->index('project_id');
        });
        DB::unprepared(<<<'SQL'
            alter table stock_records add constraint stock_records_purchase_fk foreign key (purchase_id, company_id)
                references purchases (id, company_id) on delete restrict on update cascade;
            alter table stock_records add constraint stock_records_project_fk foreign key (project_id, company_id)
                references projects (id, company_id) on delete restrict on update cascade;
            alter table stock_records add constraint stock_records_type_check check (type in ('receipt', 'issue', 'count'));
            alter table stock_records add constraint stock_records_status_check check (status in ('draft', 'posted', 'cancelled')
                and (status <> 'draft' or type = 'count'));
            alter table stock_records add constraint stock_records_number_check check (status = 'draft'
                or (number is not null and period_key is not null and sequence > 0 and posted_at is not null));
            alter table stock_records add constraint stock_records_cancel_check check (status <> 'cancelled'
                or (type <> 'count' and cancel_reason is not null and btrim(cancel_reason) <> '' and cancelled_at is not null));
            alter table stock_records add constraint stock_records_receipt_check check (type <> 'receipt' or (
                source in ('purchase', 'opening', 'no_po') and (source = 'purchase') = (purchase_id is not null)));
            alter table stock_records add constraint stock_records_issue_check check (type <> 'issue' or (
                reason in ('project', 'own_use', 'damaged', 'lost', 'sample', 'other')
                and (reason = 'project') = (project_id is not null)
                and (reason <> 'other' or (note is not null and btrim(note) <> ''))));
            alter table stock_records add constraint stock_records_count_check check (type <> 'count' or scope in ('all', 'selected'));
            alter table stock_records add constraint stock_records_sequence_unique unique (company_id, type, period_key, sequence);
        SQL);

        Schema::create('stock_record_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('stock_record_id')->constrained()->restrictOnDelete();
            $table->unsignedInteger('position')->default(0);
            $table->foreignId('product_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('purchase_line_id')->nullable()->constrained()->restrictOnDelete();
            $table->decimal('quantity', 14, 3)->nullable();
            $table->bigInteger('unit_cost')->nullable();
            $table->decimal('counted_quantity', 14, 3)->nullable();
            $table->decimal('system_quantity', 14, 3)->nullable();
            $table->timestampTz('counted_at')->nullable();
            $table->foreignId('counted_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->boolean('cost_incomplete')->default(false);
            $table->timestampsTz();
            $table->index('stock_record_id');
            $table->index('purchase_line_id');
            $table->index('product_id');
        });
        DB::unprepared(<<<'SQL'
            alter table stock_record_lines add constraint stock_record_lines_quantity_check check (quantity is null or quantity > 0);
            alter table stock_record_lines add constraint stock_record_lines_cost_check check (unit_cost is null or unit_cost >= 0);
            alter table stock_record_lines add constraint stock_record_lines_counted_check check (counted_quantity is null or counted_quantity >= 0);
            alter table stock_record_lines add constraint stock_record_lines_product_check check (product_id is not null or purchase_line_id is not null);
            create unique index stock_record_lines_count_unique on stock_record_lines (stock_record_id, product_id) where counted_quantity is not null;

            -- A line's purchase line belongs to the record's purchase (docs/03 §3.9).
            create or replace function stock_record_lines_purchase_scope() returns trigger language plpgsql as $$
            begin
                if new.purchase_line_id is not null and not exists (
                    select 1 from purchase_lines l join stock_records r on r.id = new.stock_record_id
                    where l.id = new.purchase_line_id and l.purchase_id = r.purchase_id
                ) then
                    raise exception 'The purchase line is not on the record''s purchase' using errcode = '23514';
                end if;
                return new;
            end;
            $$;
            create trigger stock_record_lines_purchase_scope before insert or update on stock_record_lines
                for each row execute function stock_record_lines_purchase_scope();

            -- BR-101: a posted record keeps its content; it only goes posted -> cancelled with a reason, and it is
            -- never deleted. Lines join a non-draft record only in the transaction that posted it.
            create or replace function stock_records_freeze() returns trigger language plpgsql as $$
            begin
                if tg_op = 'DELETE' then
                    if old.status <> 'draft' then
                        raise exception 'A posted stock record is never deleted' using errcode = '23514';
                    end if;
                    return old;
                end if;
                if old.status = 'draft' then
                    return new;
                end if;
                if old.status = 'cancelled' or new.status <> 'cancelled'
                    or (new.company_id, new.type, new.number, new.period_key, new.sequence, new.record_date, new.source,
                        new.purchase_id, new.supplier_id, new.supplier_reference, new.reason, new.project_id, new.scope,
                        new.note, new.posted_at, new.posted_by, new.client_uuid, new.created_by)
                    is distinct from
                       (old.company_id, old.type, old.number, old.period_key, old.sequence, old.record_date, old.source,
                        old.purchase_id, old.supplier_id, old.supplier_reference, old.reason, old.project_id, old.scope,
                        old.note, old.posted_at, old.posted_by, old.client_uuid, old.created_by) then
                    raise exception 'A posted stock record only changes to cancelled' using errcode = '23514';
                end if;
                return new;
            end;
            $$;
            create trigger stock_records_freeze before update or delete on stock_records
                for each row execute function stock_records_freeze();

            create or replace function stock_record_lines_freeze() returns trigger language plpgsql as $$
            declare
                rec stock_records%rowtype;
            begin
                select * into rec from stock_records where id = coalesce(new.stock_record_id, old.stock_record_id);
                if rec.status = 'draft' or (tg_op <> 'DELETE' and rec.status = 'posted' and rec.posted_at = now()::timestamptz(0)) then
                    return coalesce(new, old);
                end if;
                raise exception 'The lines of a posted stock record never change' using errcode = '23514';
            end;
            $$;
            create trigger stock_record_lines_freeze before insert or update or delete on stock_record_lines
                for each row execute function stock_record_lines_freeze();
        SQL);

        Schema::create('stock_balances', function (Blueprint $table) {
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->foreignId('product_id')->constrained()->restrictOnDelete();
            $table->decimal('quantity', 14, 3)->default(0);
            $table->bigInteger('value')->default(0);
            $table->bigInteger('last_cost')->nullable();
            $table->boolean('cost_incomplete')->default(false);
            $table->timestampTz('updated_at')->useCurrent();
            $table->primary(['company_id', 'product_id']);
            $table->index('product_id');
        });
        DB::statement('alter table stock_balances add constraint stock_balances_last_cost_check check (last_cost is null or last_cost >= 0)');

        Schema::create('stock_movements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->foreignId('product_id')->constrained()->restrictOnDelete();
            $table->timestampTz('occurred_at')->useCurrent();
            $table->date('business_date');
            $table->string('kind', 20);
            $table->decimal('quantity', 14, 3);
            $table->bigInteger('value');
            $table->foreignId('stock_record_line_id')->nullable()->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('delivery_line_id')->nullable();
            $table->unsignedBigInteger('delivery_return_line_id')->nullable();
            $table->unsignedBigInteger('project_id')->nullable();
            $table->foreignId('reverses_movement_id')->nullable()->constrained('stock_movements')->restrictOnDelete();
            $table->boolean('cost_incomplete')->default(false);
            $table->foreignId('created_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->index(['company_id', 'product_id', 'occurred_at']);
            $table->index('stock_record_line_id');
        });
        DB::unprepared(<<<'SQL'
            alter table stock_movements add constraint stock_movements_project_fk foreign key (project_id, company_id)
                references projects (id, company_id) on delete restrict on update cascade;
            alter table stock_movements add constraint stock_movements_balance_fk foreign key (company_id, product_id)
                references stock_balances (company_id, product_id) on delete restrict;
            alter table stock_movements add constraint stock_movements_kind_check check (kind in ('receipt', 'receipt_cancel',
                'delivery', 'delivery_cancel', 'issue', 'issue_cancel', 'count', 'return', 'return_cancel'));
            alter table stock_movements add constraint stock_movements_quantity_check check (quantity <> 0);
            alter table stock_movements add constraint stock_movements_source_check
                check (num_nonnulls(stock_record_line_id, delivery_line_id, delivery_return_line_id) = 1);
            create index stock_movements_project_index on stock_movements (project_id) where project_id is not null;

            -- BR-100: the ledger is append-only.
            create or replace function stock_movements_append_only() returns trigger language plpgsql as $$
            begin
                raise exception 'Stock movements are append-only' using errcode = '23514';
            end;
            $$;
            create trigger stock_movements_append_only before update or delete on stock_movements
                for each row execute function stock_movements_append_only();
            create trigger stock_movements_no_truncate before truncate on stock_movements
                for each statement execute function stock_movements_append_only();
        SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_movements');
        DB::statement('drop function if exists stock_movements_append_only()');
        Schema::dropIfExists('stock_balances');
        Schema::dropIfExists('stock_record_lines');
        DB::statement('drop function if exists stock_record_lines_freeze()');
        DB::statement('drop function if exists stock_record_lines_purchase_scope()');
        Schema::dropIfExists('stock_records');
        DB::statement('drop function if exists stock_records_freeze()');
    }
};
