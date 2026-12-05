<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Deliveries, their lines, returns and return lines (docs/03-DATABASE.md §3.5; BR-50–BR-54, D-24), and the two foreign
 * keys of `stock_movements` that S8 left open (`delivery_line_id`, `delivery_return_line_id`). Additive only: new
 * tables and constraints, nothing existing is altered besides the two foreign keys.
 *
 * Cross-row rules (no over-delivery, no over-return, stock) are enforced by the actions under the project row lock
 * (docs/02 §9); the triggers below stop application mistakes: lines stay inside their project, a sent delivery keeps
 * its content, a return belongs to a received goods delivery and is never edited.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('deliveries', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('company_id');
            $table->unsignedBigInteger('project_id');
            $table->string('kind', 10);
            $table->string('status', 10);
            $table->date('send_date');
            $table->text('address')->nullable();
            $table->string('recipient_name', 200)->nullable();
            $table->date('received_date')->nullable();
            $table->string('received_by', 200)->nullable();
            $table->foreignId('receipt_attachment_id')->nullable()->constrained('attachments')->restrictOnDelete();
            $table->text('notes')->nullable();
            $table->text('cancel_reason')->nullable();
            $table->timestampTz('cancelled_at')->nullable();
            $table->foreignId('cancelled_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->uuid('client_uuid')->unique();
            $table->unsignedInteger('version')->default(1);
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();
            $table->index(['project_id', 'status']);
            $table->index('company_id');
        });
        DB::unprepared(<<<'SQL'
            -- docs/03 §1: a delivery shares its project's company; a company move of the project (allowed while no
            -- document is final) carries it along.
            alter table deliveries add constraint deliveries_project_fk foreign key (project_id, company_id)
                references projects (id, company_id) on delete restrict on update cascade;
            alter table deliveries add constraint deliveries_kind_check check (kind in ('goods', 'service'));
            alter table deliveries add constraint deliveries_status_check check (status in ('draft', 'sent', 'received', 'cancelled'));
            alter table deliveries add constraint deliveries_service_check check (kind = 'goods' or status in ('received', 'cancelled'));
            alter table deliveries add constraint deliveries_received_date_check check (received_date is null or received_date >= send_date);
            alter table deliveries add constraint deliveries_received_check check (status <> 'received'
                or (received_date is not null and received_by is not null and btrim(received_by) <> ''));
            alter table deliveries add constraint deliveries_open_check check (status not in ('draft', 'sent')
                or (received_date is null and received_by is null and receipt_attachment_id is null));
            alter table deliveries add constraint deliveries_cancel_check check (status <> 'cancelled'
                or (cancel_reason is not null and btrim(cancel_reason) <> '' and cancelled_at is not null));

            -- BR-52: only a draft changes freely or is deleted; afterwards the header content is frozen and the status
            -- moves along the state machine of docs/05 §4.3. `company_id` is left out so a company move of the project
            -- (a cascade) can carry a service handover.
            create or replace function deliveries_guard() returns trigger language plpgsql as $$
            begin
                if tg_op = 'DELETE' then
                    if old.status <> 'draft' then
                        raise exception 'A delivery that was sent is never deleted' using errcode = '23514';
                    end if;
                    return old;
                end if;
                if old.status = 'draft' then
                    if new.status not in ('draft', 'sent') then
                        raise exception 'A draft delivery only becomes sent' using errcode = '23514';
                    end if;
                    return new;
                end if;
                if old.status = 'cancelled' and new.status <> 'cancelled' then
                    raise exception 'A cancelled delivery stays cancelled' using errcode = '23514';
                end if;
                if (new.project_id, new.kind, new.send_date, new.address, new.recipient_name, new.notes, new.client_uuid, new.created_by)
                    is distinct from
                   (old.project_id, old.kind, old.send_date, old.address, old.recipient_name, old.notes, old.client_uuid, old.created_by) then
                    raise exception 'The content of a delivery that was sent cannot change' using errcode = '23514';
                end if;
                -- BR-52: a goods delivery is cancelled before it is received; a received one goes back to sent first.
                if new.status <> old.status and not (
                       (old.status = 'sent' and new.status in ('received', 'cancelled'))
                    or (old.status = 'received' and new.status = 'sent')
                    or (old.status = 'received' and new.status = 'cancelled' and old.kind = 'service')) then
                    raise exception 'A delivery cannot go from % to %', old.status, new.status using errcode = '23514';
                end if;
                if old.status = 'cancelled' and (new.cancel_reason, new.cancelled_at, new.cancelled_by, new.received_date, new.received_by)
                    is distinct from (old.cancel_reason, old.cancelled_at, old.cancelled_by, old.received_date, old.received_by) then
                    raise exception 'A cancelled delivery cannot change' using errcode = '23514';
                end if;
                return new;
            end;
            $$;
            create trigger deliveries_guard before update or delete on deliveries
                for each row execute function deliveries_guard();
        SQL);

        Schema::create('delivery_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('delivery_id')->constrained()->restrictOnDelete();
            $table->unsignedInteger('position')->default(0);
            $table->foreignId('project_item_id')->constrained()->restrictOnDelete();
            $table->decimal('quantity', 14, 3);
            $table->string('source', 10);
            $table->text('serial_numbers')->nullable();
            $table->timestampsTz();
            $table->unique(['delivery_id', 'project_item_id']);
            $table->index('project_item_id');
        });
        DB::unprepared(<<<'SQL'
            alter table delivery_lines add constraint delivery_lines_quantity_check check (quantity > 0);
            alter table delivery_lines add constraint delivery_lines_source_check check (source in ('stock', 'direct'));

            -- BR-53: a line stays inside its project, matches the kind of its delivery, and is drawn from stock only for
            -- an item whose product tracks stock.
            create or replace function delivery_lines_scope() returns trigger language plpgsql as $$
            declare
                d deliveries%rowtype;
                i project_items%rowtype;
            begin
                select * into d from deliveries where id = new.delivery_id;
                select * into i from project_items where id = new.project_item_id;
                if i.project_id <> d.project_id then
                    raise exception 'The item is not in the delivery''s project' using errcode = '23514';
                end if;
                if i.kind <> d.kind then
                    raise exception 'The item kind does not match the delivery' using errcode = '23514';
                end if;
                if new.source = 'stock' and (d.kind <> 'goods' or not exists (
                    select 1 from products p where p.id = i.product_id and p.track_stock)) then
                    raise exception 'Only an item of a stock-tracked product comes from stock' using errcode = '23514';
                end if;
                return new;
            end;
            $$;
            create trigger delivery_lines_scope before insert or update on delivery_lines
                for each row execute function delivery_lines_scope();

            -- BR-52: lines change only while the delivery is a draft. A service handover is recorded already received,
            -- so its lines are added after its row, and never change afterwards.
            create or replace function delivery_lines_freeze() returns trigger language plpgsql as $$
            declare
                d deliveries%rowtype;
            begin
                select * into d from deliveries where id = coalesce(old.delivery_id, new.delivery_id);
                if d.status = 'draft' or (tg_op = 'INSERT' and d.kind = 'service') then
                    return coalesce(new, old);
                end if;
                raise exception 'The lines of a delivery that was sent never change' using errcode = '23514';
            end;
            $$;
            create trigger delivery_lines_freeze before insert or update or delete on delivery_lines
                for each row execute function delivery_lines_freeze();
        SQL);

        Schema::create('delivery_returns', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('company_id');
            $table->unsignedBigInteger('project_id');
            $table->foreignId('delivery_id')->constrained()->restrictOnDelete();
            $table->string('number', 40)->unique();
            $table->string('period_key', 8);
            $table->unsignedInteger('sequence');
            $table->date('return_date');
            $table->string('reason', 12);
            $table->text('note')->nullable();
            $table->string('status', 10)->default('posted');
            $table->text('cancel_reason')->nullable();
            $table->timestampTz('cancelled_at')->nullable();
            $table->foreignId('cancelled_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->uuid('client_uuid')->unique();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('created_at')->useCurrent();
            $table->index('delivery_id');
            $table->index(['company_id', 'status']);
        });
        DB::unprepared(<<<'SQL'
            alter table delivery_returns add constraint delivery_returns_project_fk foreign key (project_id, company_id)
                references projects (id, company_id) on delete restrict on update cascade;
            alter table delivery_returns add constraint delivery_returns_reason_check
                check (reason in ('damaged', 'wrong_item', 'excess', 'other'));
            alter table delivery_returns add constraint delivery_returns_note_check
                check (reason <> 'other' or (note is not null and btrim(note) <> ''));
            alter table delivery_returns add constraint delivery_returns_status_check check (status in ('posted', 'cancelled'));
            alter table delivery_returns add constraint delivery_returns_cancel_check check (status <> 'cancelled'
                or (cancel_reason is not null and btrim(cancel_reason) <> '' and cancelled_at is not null));
            alter table delivery_returns add constraint delivery_returns_sequence_unique unique (company_id, period_key, sequence);

            -- BR-54: a return belongs to a received goods delivery of the same project, dated on or after the receipt.
            create or replace function delivery_returns_scope() returns trigger language plpgsql as $$
            declare
                d deliveries%rowtype;
            begin
                select * into d from deliveries where id = new.delivery_id;
                if d.kind <> 'goods' or d.status <> 'received' or d.project_id <> new.project_id then
                    raise exception 'A return belongs to a received goods delivery of its project' using errcode = '23514';
                end if;
                if new.return_date < d.received_date then
                    raise exception 'A return is not dated before the receipt' using errcode = '23514';
                end if;
                return new;
            end;
            $$;
            create trigger delivery_returns_scope before insert on delivery_returns
                for each row execute function delivery_returns_scope();

            -- BR-54: a posted return only goes to cancelled, with its reason; it is never deleted.
            create or replace function delivery_returns_freeze() returns trigger language plpgsql as $$
            begin
                if tg_op = 'DELETE' then
                    raise exception 'A return is never deleted' using errcode = '23514';
                end if;
                if old.status <> 'posted' or new.status <> 'cancelled'
                    or (new.company_id, new.project_id, new.delivery_id, new.number, new.period_key, new.sequence,
                        new.return_date, new.reason, new.note, new.client_uuid, new.created_by)
                    is distinct from
                       (old.company_id, old.project_id, old.delivery_id, old.number, old.period_key, old.sequence,
                        old.return_date, old.reason, old.note, old.client_uuid, old.created_by) then
                    raise exception 'A posted return only changes to cancelled' using errcode = '23514';
                end if;
                return new;
            end;
            $$;
            create trigger delivery_returns_freeze before update or delete on delivery_returns
                for each row execute function delivery_returns_freeze();
        SQL);

        Schema::create('delivery_return_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('delivery_return_id')->constrained()->restrictOnDelete();
            $table->foreignId('delivery_line_id')->constrained()->restrictOnDelete();
            $table->decimal('quantity', 14, 3);
            $table->unique(['delivery_return_id', 'delivery_line_id']);
            $table->index('delivery_line_id');
        });
        DB::unprepared(<<<'SQL'
            alter table delivery_return_lines add constraint delivery_return_lines_quantity_check check (quantity > 0);

            -- BR-54: the line belongs to the return's delivery; the quantity cap is checked under the project lock.
            create or replace function delivery_return_lines_scope() returns trigger language plpgsql as $$
            begin
                if not exists (
                    select 1 from delivery_lines l join delivery_returns r on r.delivery_id = l.delivery_id
                    where l.id = new.delivery_line_id and r.id = new.delivery_return_id
                ) then
                    raise exception 'The line is not on the returned delivery' using errcode = '23514';
                end if;
                return new;
            end;
            $$;
            create trigger delivery_return_lines_scope before insert on delivery_return_lines
                for each row execute function delivery_return_lines_scope();

            create or replace function delivery_return_lines_freeze() returns trigger language plpgsql as $$
            begin
                raise exception 'The lines of a return never change' using errcode = '23514';
            end;
            $$;
            create trigger delivery_return_lines_freeze before update or delete on delivery_return_lines
                for each row execute function delivery_return_lines_freeze();

            -- S8 left these two foreign keys open until the tables exist.
            alter table stock_movements add constraint stock_movements_delivery_line_fk foreign key (delivery_line_id)
                references delivery_lines (id) on delete restrict;
            alter table stock_movements add constraint stock_movements_delivery_return_line_fk foreign key (delivery_return_line_id)
                references delivery_return_lines (id) on delete restrict;
            create index stock_movements_delivery_line_index on stock_movements (delivery_line_id) where delivery_line_id is not null;
            create index stock_movements_return_line_index on stock_movements (delivery_return_line_id) where delivery_return_line_id is not null;

            -- One Surat Jalan lineage per delivery (docs/09 §1); revisions share the lineage.
            create unique index documents_one_sj_per_delivery on documents (source_id)
                where type = 'SJ' and revision = 0;
        SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
            drop index if exists documents_one_sj_per_delivery;
            alter table stock_movements drop constraint if exists stock_movements_delivery_return_line_fk;
            alter table stock_movements drop constraint if exists stock_movements_delivery_line_fk;
            drop index if exists stock_movements_delivery_line_index;
            drop index if exists stock_movements_return_line_index;
        SQL);
        Schema::dropIfExists('delivery_return_lines');
        DB::statement('drop function if exists delivery_return_lines_freeze()');
        DB::statement('drop function if exists delivery_return_lines_scope()');
        Schema::dropIfExists('delivery_returns');
        DB::statement('drop function if exists delivery_returns_freeze()');
        DB::statement('drop function if exists delivery_returns_scope()');
        Schema::dropIfExists('delivery_lines');
        DB::statement('drop function if exists delivery_lines_freeze()');
        DB::statement('drop function if exists delivery_lines_scope()');
        Schema::dropIfExists('deliveries');
        DB::statement('drop function if exists deliveries_guard()');
    }
};
