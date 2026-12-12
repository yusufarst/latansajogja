<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Supplier payments and other project costs (docs/03-DATABASE.md §3.8, §5, §6; BR-81–BR-83, S17). Additive only: two
 * new tables, one view and the triggers that keep supplier payments as facts.
 *
 * - A supplier payment is a fact: `active → void` with a reason is the only change, never a delete (as `payments`).
 *   It is recorded on a purchase that is not cancelled, and a purchase with an active payment cannot be cancelled.
 * - An other cost is added and deleted (A-PUR-08, A-PUR-09); it shares its project's company and follows a company move.
 * - `purchase_balances` is the one view the lists, the purchase page and the cancel check read (docs/03 §5).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('purchase_payments', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('company_id');
            $table->unsignedBigInteger('purchase_id');
            $table->date('paid_date');
            $table->bigInteger('amount');
            $table->string('method', 16);
            $table->string('reference', 200)->nullable();
            $table->foreignId('proof_attachment_id')->nullable()->constrained('attachments')->restrictOnDelete();
            $table->string('status', 8)->default('active');
            $table->text('void_reason')->nullable();
            $table->timestampTz('voided_at')->nullable();
            $table->foreignId('voided_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->uuid('client_uuid')->unique();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('created_at')->useCurrent();
            $table->index(['purchase_id', 'status']);
            $table->index('company_id');
        });

        Schema::create('project_costs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('company_id');
            $table->unsignedBigInteger('project_id');
            $table->date('cost_date');
            $table->string('category', 20);
            $table->text('description');
            $table->bigInteger('amount');
            $table->foreignId('proof_attachment_id')->nullable()->constrained('attachments')->restrictOnDelete();
            $table->uuid('client_uuid')->unique();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('created_at')->useCurrent();
            $table->index('project_id');
            $table->index('company_id');
        });

        DB::unprepared(<<<'SQL'
            -- docs/03 §1: a supplier payment shares its purchase's company.
            alter table purchase_payments add constraint purchase_payments_purchase_fk foreign key (purchase_id, company_id)
                references purchases (id, company_id) on delete restrict;
            alter table purchase_payments add constraint purchase_payments_amount_check check (amount > 0);
            alter table purchase_payments add constraint purchase_payments_method_check
                check (method in ('transfer', 'tunai', 'cek_giro', 'virtual_account', 'lainnya'));
            alter table purchase_payments add constraint purchase_payments_status_check check (status in ('active', 'void'));
            alter table purchase_payments add constraint purchase_payments_void_check
                check (status <> 'void' or (void_reason is not null and btrim(void_reason) <> '' and voided_at is not null and voided_by is not null));

            -- docs/03 §1: an other cost shares its project's company; a company move of the project carries it.
            alter table project_costs add constraint project_costs_project_fk foreign key (project_id, company_id)
                references projects (id, company_id) on delete restrict on update cascade;
            alter table project_costs add constraint project_costs_category_check
                check (category in ('pengiriman', 'perjalanan', 'biaya_bank', 'jasa_pihak_ketiga', 'lainnya'));
            alter table project_costs add constraint project_costs_amount_check check (amount > 0);
            alter table project_costs add constraint project_costs_description_check
                check (btrim(description) <> '' and char_length(description) <= 500);

            -- BR-81: a supplier payment is recorded active on a purchase that is not cancelled, and only goes from active
            -- to void with a reason; nothing else changes and nothing is deleted (docs/03 §6).
            create or replace function purchase_payments_guard() returns trigger language plpgsql as $$
            declare
                purchase_status text;
            begin
                if tg_op = 'DELETE' then
                    raise exception 'A supplier payment cannot be deleted' using errcode = 'P0001';
                end if;
                if tg_op = 'INSERT' then
                    select status into purchase_status from purchases where id = new.purchase_id;
                    if purchase_status is null or purchase_status = 'cancelled' then
                        raise exception 'A supplier payment belongs to a purchase that is not cancelled' using errcode = 'P0001';
                    end if;
                    if new.status <> 'active' then
                        raise exception 'A supplier payment is recorded as active' using errcode = 'P0001';
                    end if;
                    return new;
                end if;
                if old.status <> 'active' or new.status <> 'void' then
                    raise exception 'A supplier payment only goes from active to void' using errcode = 'P0001';
                end if;
                if (new.company_id, new.purchase_id, new.paid_date, new.amount, new.method, new.reference,
                        new.proof_attachment_id, new.client_uuid, new.created_by, new.created_at)
                    is distinct from
                    (old.company_id, old.purchase_id, old.paid_date, old.amount, old.method, old.reference,
                        old.proof_attachment_id, old.client_uuid, old.created_by, old.created_at) then
                    raise exception 'The content of a supplier payment cannot change' using errcode = 'P0001';
                end if;
                return new;
            end;
            $$;
            create trigger purchase_payments_guard before insert or update or delete on purchase_payments
                for each row execute function purchase_payments_guard();

            -- A-PUR-07: a purchase with an active supplier payment is not cancelled (the application checks it first
            -- under the purchase lock; this keeps it true for any writer).
            create or replace function purchases_cancel_payments_guard() returns trigger language plpgsql as $$
            begin
                if new.status = 'cancelled' and old.status <> 'cancelled'
                    and exists (select 1 from purchase_payments where purchase_id = new.id and status = 'active') then
                    raise exception 'A purchase with an active supplier payment cannot be cancelled' using errcode = 'P0001';
                end if;
                return new;
            end;
            $$;
            create trigger purchases_cancel_payments_guard before update of status on purchases
                for each row execute function purchases_cancel_payments_guard();

            -- docs/03 §5, BR-81: what is paid on each purchase that is not cancelled, and the derived supplier payment status.
            create view purchase_balances as
            select b.purchase_id, b.company_id, b.project_id, b.total, b.paid,
                   b.total - b.paid as remaining,
                   case
                       when b.paid = 0 then 'unpaid'
                       when b.paid < b.total then 'partial'
                       else 'paid'
                   end as payment_status
            from (
                select p.id as purchase_id, p.company_id, p.project_id, p.total,
                       coalesce((select sum(pp.amount) from purchase_payments pp where pp.purchase_id = p.id and pp.status = 'active'), 0)::bigint as paid
                from purchases p
                where p.status <> 'cancelled'
            ) b;
        SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
            drop view if exists purchase_balances;
            drop trigger if exists purchases_cancel_payments_guard on purchases;
            drop function if exists purchases_cancel_payments_guard();
        SQL);
        Schema::dropIfExists('project_costs');
        Schema::dropIfExists('purchase_payments');
        DB::unprepared('drop function if exists purchase_payments_guard();');
    }
};
