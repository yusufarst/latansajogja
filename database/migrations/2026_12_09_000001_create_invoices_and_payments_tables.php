<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Invoices and payments (docs/03-DATABASE.md §3.7, §5, §6; BR-60–BR-75, S11). Additive only: five new tables, a view, two
 * unique indexes on existing tables and the triggers that keep finals and payments as facts.
 *
 * - `invoices` hold the kind, layout, tax mode and the totals. A draft keeps the figures of its last save (they reserve
 *   its share of the project value for the cap, BR-61); finalizing freezes them and a finalized revision replaces them.
 * - A final invoice is frozen by `invoices_guard`: only its billing dates, its status (final → void, never while an active
 *   payment exists) and, inside a revision (the `app.invoice_revision` setting names the invoice), its totals and lines
 *   change.
 * - A payment is a fact: `active → void` with a reason is the only change, never a delete; its deductions never change
 *   (BR-73). Cash plus deductions is above 0 at commit (BR-70).
 * - `invoice_balances` is the one view that lists, dashboards and completion checks read (docs/03 §5).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('invoices', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('company_id');
            $table->unsignedBigInteger('project_id');
            $table->string('kind', 12);
            $table->string('layout', 8)->default('invoice');
            $table->unsignedInteger('termin_no')->nullable();
            $table->decimal('termin_percent', 5, 2)->nullable();
            $table->bigInteger('termin_amount')->nullable();
            $table->string('status', 8)->default('draft');
            $table->unsignedBigInteger('bank_account_id')->nullable();
            $table->string('tax_mode', 10);
            $table->bigInteger('subtotal')->default(0);
            $table->bigInteger('dpp')->nullable();
            $table->bigInteger('ppn')->default(0);
            $table->bigInteger('total')->default(0);
            $table->date('billed_date')->nullable();
            $table->date('due_date')->nullable();
            $table->uuid('client_uuid')->unique();
            $table->unsignedInteger('version')->default(1);
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();
            $table->unique(['id', 'project_id']);
            $table->index('project_id');
            $table->index(['company_id', 'status', 'due_date']);
        });

        Schema::create('invoice_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('invoice_id')->constrained('invoices')->cascadeOnDelete();
            $table->unsignedInteger('position');
            $table->foreignId('project_item_id')->nullable()->constrained('project_items')->restrictOnDelete();
            $table->text('description');
            $table->decimal('quantity', 14, 3);
            $table->string('unit', 32);
            $table->bigInteger('unit_price');
            $table->index('invoice_id');
            $table->index('project_item_id');
        });

        Schema::create('invoice_deliveries', function (Blueprint $table) {
            $table->foreignId('invoice_id')->constrained('invoices')->cascadeOnDelete();
            $table->foreignId('delivery_id')->constrained('deliveries')->restrictOnDelete();
            $table->primary(['invoice_id', 'delivery_id']);
            $table->index('delivery_id');
        });

        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('company_id');
            $table->unsignedBigInteger('project_id');
            $table->unsignedBigInteger('invoice_id');
            $table->date('received_date');
            $table->bigInteger('cash_amount');
            $table->string('method', 16);
            $table->unsignedBigInteger('bank_account_id')->nullable();
            $table->string('reference', 200)->nullable();
            $table->foreignId('proof_attachment_id')->nullable()->constrained('attachments')->restrictOnDelete();
            $table->boolean('overpayment_confirmed')->default(false);
            $table->string('status', 8)->default('active');
            $table->text('void_reason')->nullable();
            $table->timestampTz('voided_at')->nullable();
            $table->foreignId('voided_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->uuid('client_uuid')->unique();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('created_at')->useCurrent();
            $table->index(['invoice_id', 'status']);
            $table->index('company_id');
        });

        Schema::create('payment_deductions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('payment_id')->constrained('payments')->restrictOnDelete();
            $table->string('type', 20);
            $table->bigInteger('amount');
            $table->string('reference', 100)->nullable();
            $table->text('note')->nullable();
            $table->index('payment_id');
        });

        DB::unprepared(<<<'SQL'
            -- A bank account is referenced together with its company, so an invoice or payment can never show or receive
            -- on an account of another company (T-PAY-01).
            create unique index company_bank_accounts_id_company_unique on company_bank_accounts (id, company_id);

            -- docs/03 §1: an invoice shares its project's company; a company move of the project (allowed while no document
            -- is final) carries its drafts along. The bank account of such a draft is reset by the move, in the same
            -- transaction, so its check waits for the commit.
            alter table invoices add constraint invoices_project_fk foreign key (project_id, company_id)
                references projects (id, company_id) on delete restrict on update cascade;
            alter table invoices add constraint invoices_bank_fk foreign key (bank_account_id, company_id)
                references company_bank_accounts (id, company_id) on delete restrict deferrable initially deferred;
            alter table invoices add constraint invoices_kind_check check (kind in ('full', 'termin', 'per_delivery'));
            alter table invoices add constraint invoices_layout_check check (layout in ('invoice', 'nota'));
            alter table invoices add constraint invoices_status_check check (status in ('draft', 'final', 'void'));
            alter table invoices add constraint invoices_tax_mode_check check (tax_mode in ('exclusive', 'inclusive', 'none'));
            -- A termin has its number and a percentage or an amount, never both; other kinds have none of them.
            alter table invoices add constraint invoices_termin_check check (
                (kind = 'termin' and termin_no is not null and termin_no > 0
                    and ((termin_percent is not null and termin_percent between 0.01 and 100 and termin_amount is null)
                      or (termin_amount is not null and termin_amount > 0 and termin_percent is null)))
                or (kind <> 'termin' and termin_no is null and termin_percent is null and termin_amount is null));
            alter table invoices add constraint invoices_amounts_check
                check (subtotal >= 0 and ppn >= 0 and total >= 0 and (dpp is null or dpp >= 0));
            -- The total is the subtotal plus PPN only when the tax is added on top (BR-22).
            alter table invoices add constraint invoices_totals_check
                check ((tax_mode = 'exclusive' and total = subtotal + ppn) or (tax_mode <> 'exclusive' and total = subtotal));
            alter table invoices add constraint invoices_final_total_check check (status = 'draft' or total > 0);
            -- docs/03 §3.7: a due date needs a billed date and is not before it; only a final invoice is billed.
            alter table invoices add constraint invoices_dates_check check (
                (due_date is null or (billed_date is not null and due_date >= billed_date)) and (billed_date is null or status <> 'draft'));
            -- Termin labels are unique per project among the invoices that count (BR-60).
            create unique index invoices_termin_no_unique on invoices (project_id, termin_no)
                where kind = 'termin' and status <> 'void';

            alter table invoice_lines add constraint invoice_lines_quantity_check check (quantity > 0);
            alter table invoice_lines add constraint invoice_lines_price_check check (unit_price >= 0);
            alter table invoice_lines add constraint invoice_lines_text_check check (btrim(description) <> '' and btrim(unit) <> '');
            -- BR-14: the same generated amount as a project item (round half up).
            alter table invoice_lines add column amount bigint generated always as (round(quantity * unit_price)::bigint) stored;

            alter table payments add constraint payments_project_fk foreign key (project_id, company_id)
                references projects (id, company_id) on delete restrict;
            alter table payments add constraint payments_invoice_fk foreign key (invoice_id, project_id)
                references invoices (id, project_id) on delete restrict;
            alter table payments add constraint payments_bank_fk foreign key (bank_account_id, company_id)
                references company_bank_accounts (id, company_id) on delete restrict;
            alter table payments add constraint payments_cash_check check (cash_amount >= 0);
            alter table payments add constraint payments_method_check
                check (method in ('transfer', 'tunai', 'cek_giro', 'virtual_account', 'lainnya'));
            -- BR-70: a transfer names the company account that received it.
            alter table payments add constraint payments_transfer_check check (method <> 'transfer' or bank_account_id is not null);
            alter table payments add constraint payments_status_check check (status in ('active', 'void'));
            alter table payments add constraint payments_void_check
                check (status <> 'void' or (void_reason is not null and btrim(void_reason) <> '' and voided_at is not null and voided_by is not null));

            alter table payment_deductions add constraint payment_deductions_type_check check (type in (
                'ppn_dipungut', 'pph_22', 'pph_23', 'pph_4_2', 'pph_lain', 'fee_marketplace', 'biaya_bank', 'pembulatan',
                'penghapusan', 'lainnya'));
            alter table payment_deductions add constraint payment_deductions_amount_check check (amount > 0);
        SQL);

        DB::unprepared(<<<'SQL'
            -- BR-62, BR-63, BR-65: a draft becomes final; a final changes only its billing dates, goes to void without an
            -- active payment and, inside a revision, its totals.
            create or replace function invoices_guard() returns trigger language plpgsql as $$
            begin
                if tg_op = 'DELETE' then
                    if old.status <> 'draft' then
                        raise exception 'A % invoice cannot be deleted', old.status using errcode = 'P0001';
                    end if;
                    return old;
                end if;
                if old.status = 'draft' then
                    if new.status not in ('draft', 'final') then
                        raise exception 'A draft invoice is finalized or deleted, never voided' using errcode = 'P0001';
                    end if;
                    return new;
                end if;
                if new.status = 'draft' or (old.status = 'void' and new.status <> 'void') then
                    raise exception 'An invoice cannot go from % to %', old.status, new.status using errcode = 'P0001';
                end if;
                if (new.company_id, new.project_id, new.kind, new.layout, new.termin_no, new.termin_percent, new.termin_amount,
                        new.bank_account_id, new.tax_mode, new.client_uuid, new.created_by)
                    is distinct from
                    (old.company_id, old.project_id, old.kind, old.layout, old.termin_no, old.termin_percent, old.termin_amount,
                        old.bank_account_id, old.tax_mode, old.client_uuid, old.created_by) then
                    raise exception 'The content of a % invoice cannot change', old.status using errcode = 'P0001';
                end if;
                if (new.subtotal, new.dpp, new.ppn, new.total) is distinct from (old.subtotal, old.dpp, old.ppn, old.total)
                    and coalesce(current_setting('app.invoice_revision', true), '') <> old.id::text then
                    raise exception 'The totals of a % invoice change only through a revision', old.status using errcode = 'P0001';
                end if;
                if old.status = 'void' and (new.billed_date, new.due_date) is distinct from (old.billed_date, old.due_date) then
                    raise exception 'A void invoice cannot change' using errcode = 'P0001';
                end if;
                if new.status = 'void' and old.status = 'final'
                    and exists (select 1 from payments where invoice_id = old.id and status = 'active') then
                    raise exception 'An invoice with an active payment cannot be voided' using errcode = 'P0001';
                end if;
                if old.billed_date is not null and new.billed_date is null
                    and exists (select 1 from payments where invoice_id = old.id and status = 'active') then
                    raise exception 'The billed mark stays while an active payment exists' using errcode = 'P0001';
                end if;
                return new;
            end;
            $$;
            create trigger invoices_guard before update or delete on invoices
                for each row execute function invoices_guard();

            -- The lines of a final invoice are frozen; only a revision being finalized replaces them.
            create or replace function invoice_lines_guard() returns trigger language plpgsql as $$
            declare
                parent_id bigint := case when tg_op = 'DELETE' then old.invoice_id else new.invoice_id end;
                parent_status text;
            begin
                select status into parent_status from invoices where id = parent_id;
                -- A cascade from a deleted draft finds no parent any more.
                if parent_status is not null and parent_status <> 'draft'
                    and coalesce(current_setting('app.invoice_revision', true), '') <> parent_id::text then
                    raise exception 'The lines of a % invoice cannot change', parent_status using errcode = 'P0001';
                end if;
                return case when tg_op = 'DELETE' then old else new end;
            end;
            $$;
            create trigger invoice_lines_guard before insert or update or delete on invoice_lines
                for each row execute function invoice_lines_guard();

            -- The delivery scope of a per-delivery invoice: only while it is a draft, inside its project, and a delivery
            -- belongs to one invoice that counts (BR-60).
            create or replace function invoice_deliveries_guard() returns trigger language plpgsql as $$
            declare
                parent_id bigint := case when tg_op = 'DELETE' then old.invoice_id else new.invoice_id end;
                parent_status text;
                parent_project bigint;
                delivery_project bigint;
            begin
                select status, project_id into parent_status, parent_project from invoices where id = parent_id;
                if tg_op = 'DELETE' then
                    if parent_status is not null and parent_status <> 'draft' then
                        raise exception 'The deliveries of a % invoice cannot change', parent_status using errcode = 'P0001';
                    end if;
                    return old;
                end if;
                if tg_op = 'UPDATE' then
                    raise exception 'The scope of an invoice is never updated in place' using errcode = 'P0001';
                end if;
                if parent_status <> 'draft' then
                    raise exception 'The deliveries of a % invoice cannot change', parent_status using errcode = 'P0001';
                end if;
                select project_id into delivery_project from deliveries where id = new.delivery_id;
                if parent_project is distinct from delivery_project then
                    raise exception 'A delivery of an invoice belongs to the project of the invoice' using errcode = '23514';
                end if;
                if exists (select 1 from invoice_deliveries d join invoices i on i.id = d.invoice_id
                           where d.delivery_id = new.delivery_id and d.invoice_id <> new.invoice_id and i.status <> 'void') then
                    raise exception 'A delivery is invoiced once' using errcode = '23505';
                end if;
                return new;
            end;
            $$;
            create trigger invoice_deliveries_guard before insert or update or delete on invoice_deliveries
                for each row execute function invoice_deliveries_guard();

            -- BR-73: a payment is a fact. It is created for a final invoice and only goes active → void with a reason.
            create or replace function payments_guard() returns trigger language plpgsql as $$
            declare
                invoice_status text;
            begin
                if tg_op = 'DELETE' then
                    raise exception 'A payment cannot be deleted' using errcode = 'P0001';
                end if;
                if tg_op = 'INSERT' then
                    select status into invoice_status from invoices where id = new.invoice_id;
                    if invoice_status is distinct from 'final' then
                        raise exception 'A payment belongs to a final invoice' using errcode = 'P0001';
                    end if;
                    if new.status <> 'active' then
                        raise exception 'A payment is recorded as active' using errcode = 'P0001';
                    end if;
                    return new;
                end if;
                if old.status <> 'active' or new.status <> 'void' then
                    raise exception 'A payment only goes from active to void' using errcode = 'P0001';
                end if;
                if new.void_reason is null or btrim(new.void_reason) = '' then
                    raise exception 'Voiding a payment needs a reason' using errcode = 'P0001';
                end if;
                if (new.company_id, new.project_id, new.invoice_id, new.received_date, new.cash_amount, new.method,
                        new.bank_account_id, new.reference, new.proof_attachment_id, new.overpayment_confirmed, new.client_uuid,
                        new.created_by, new.created_at)
                    is distinct from
                    (old.company_id, old.project_id, old.invoice_id, old.received_date, old.cash_amount, old.method,
                        old.bank_account_id, old.reference, old.proof_attachment_id, old.overpayment_confirmed, old.client_uuid,
                        old.created_by, old.created_at) then
                    raise exception 'The content of a payment cannot change' using errcode = 'P0001';
                end if;
                return new;
            end;
            $$;
            create trigger payments_guard before insert or update or delete on payments
                for each row execute function payments_guard();

            -- BR-70: cash plus deductions is above 0; checked at commit, when the deductions are written.
            create or replace function payments_settled_check() returns trigger language plpgsql as $$
            begin
                if new.cash_amount + coalesce((select sum(amount) from payment_deductions where payment_id = new.id), 0) <= 0 then
                    raise exception 'A payment settles more than 0' using errcode = '23514';
                end if;
                return null;
            end;
            $$;
            create constraint trigger payments_settled_check after insert on payments
                deferrable initially deferred for each row execute function payments_settled_check();

            -- Deductions are written with their payment and never change (BR-73). A write-off carries no cash (BR-72).
            create or replace function payment_deductions_guard() returns trigger language plpgsql as $$
            declare
                payment_status text;
                payment_cash bigint;
            begin
                if tg_op <> 'INSERT' then
                    raise exception 'A deduction cannot change' using errcode = 'P0001';
                end if;
                select status, cash_amount into payment_status, payment_cash from payments where id = new.payment_id;
                if payment_status is distinct from 'active' then
                    raise exception 'A deduction belongs to an active payment' using errcode = 'P0001';
                end if;
                if new.type = 'penghapusan' and payment_cash <> 0 then
                    raise exception 'A write-off is recorded without cash' using errcode = '23514';
                end if;
                return new;
            end;
            $$;
            create trigger payment_deductions_guard before insert or update or delete on payment_deductions
                for each row execute function payment_deductions_guard();

            -- One invoice of a kind has at most one open first draft and one current final of each invoice-bound
            -- document type (INV or NOTA, KW, SPP); the same holds for the Lampiran of one Kuitansi (docs/09 §6).
            create unique index documents_one_invoice_draft on documents (source_id, type)
                where source_type in ('invoice', 'kuitansi') and status = 'draft' and revision = 0;
            create unique index documents_one_invoice_final on documents (source_id, type)
                where source_type in ('invoice', 'kuitansi') and status = 'final';

            -- docs/03 §5: the balance of every final invoice, read by lists, the project stage and the completion checks.
            -- Overdue days depend on today's business date, so the application derives them with its own clock.
            create view invoice_balances as
            select b.invoice_id, b.company_id, b.project_id, b.total, b.cash_in, b.deductions, b.write_off,
                   b.cash_in + b.deductions + b.write_off as settled,
                   b.total - (b.cash_in + b.deductions + b.write_off) as remaining,
                   case
                       when b.cash_in + b.deductions + b.write_off = 0 then 'unpaid'
                       when b.cash_in + b.deductions + b.write_off < b.total then 'partial'
                       when b.cash_in + b.deductions + b.write_off = b.total then 'paid'
                       else 'overpaid'
                   end as payment_status,
                   b.billed_date, b.due_date
            from (
                select i.id as invoice_id, i.company_id, i.project_id, i.total, i.billed_date, i.due_date,
                       coalesce((select sum(p.cash_amount) from payments p where p.invoice_id = i.id and p.status = 'active'), 0)::bigint as cash_in,
                       coalesce((select sum(d.amount) from payment_deductions d join payments p on p.id = d.payment_id
                                 where p.invoice_id = i.id and p.status = 'active' and d.type <> 'penghapusan'), 0)::bigint as deductions,
                       coalesce((select sum(d.amount) from payment_deductions d join payments p on p.id = d.payment_id
                                 where p.invoice_id = i.id and p.status = 'active' and d.type = 'penghapusan'), 0)::bigint as write_off
                from invoices i
                where i.status = 'final'
            ) b;
        SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
            drop view if exists invoice_balances;
            drop index if exists documents_one_invoice_final;
            drop index if exists documents_one_invoice_draft;
        SQL);
        Schema::dropIfExists('payment_deductions');
        Schema::dropIfExists('payments');
        Schema::dropIfExists('invoice_deliveries');
        Schema::dropIfExists('invoice_lines');
        Schema::dropIfExists('invoices');
        DB::unprepared(<<<'SQL'
            drop index if exists company_bank_accounts_id_company_unique;
            drop function if exists payment_deductions_guard();
            drop function if exists payments_settled_check();
            drop function if exists payments_guard();
            drop function if exists invoice_deliveries_guard();
            drop function if exists invoice_lines_guard();
            drop function if exists invoices_guard();
        SQL);
    }
};
