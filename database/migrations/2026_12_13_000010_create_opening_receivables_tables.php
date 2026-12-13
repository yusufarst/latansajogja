<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Opening receivables (*Piutang awal*, docs/03-DATABASE.md §3.7, §5, §6; BR-76–BR-79, JOGJA-GAP-010). Additive only: two new
 * tables, one view, one unique index on `projects (id, client_id)`, the guards that keep both tables as facts, and the
 * replaced `companies_code_lock()` that now also counts an opening receivable (its number carries the company code).
 *
 * - An opening receivable is the outstanding balance of a sale made before this app: the amount that was still owed on its
 *   effective date, a legacy reference when there is one, and an internal number `PA-{company}-{year}-{seq}`. It is never an
 *   invoice, a document or a sale, so it has no LJ number and no tax figures (BR-76).
 * - A collection is money (or a deduction) received on it later. Both are facts: `active → void` with a reason is the only
 *   change, never a delete (as `payments`). A record with an active collection cannot be voided.
 * - `opening_receivable_balances` is the one view the list, Beranda and the invoice list's *Piutang* block read.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('opening_receivables', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->foreignId('client_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('project_id')->nullable();
            $table->string('number', 40)->unique();
            $table->string('legacy_reference', 100)->nullable();
            $table->date('effective_date');
            $table->bigInteger('amount');
            $table->date('due_date')->nullable();
            $table->text('notes')->nullable();
            $table->string('status', 8)->default('active');
            $table->text('void_reason')->nullable();
            $table->timestampTz('voided_at')->nullable();
            $table->foreignId('voided_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->uuid('client_uuid')->unique();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('created_at')->useCurrent();
            $table->unique(['id', 'company_id']);
            $table->index(['company_id', 'status', 'due_date']);
            $table->index('client_id');
            $table->index('project_id');
        });

        Schema::create('opening_receivable_collections', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('company_id');
            $table->unsignedBigInteger('opening_receivable_id');
            $table->date('received_date');
            $table->bigInteger('cash_amount');
            $table->string('deduction_type', 20)->nullable();
            $table->bigInteger('deduction_amount')->default(0);
            $table->string('method', 16);
            $table->unsignedBigInteger('bank_account_id')->nullable();
            $table->string('reference', 200)->nullable();
            $table->boolean('overpayment_confirmed')->default(false);
            $table->string('status', 8)->default('active');
            $table->text('void_reason')->nullable();
            $table->timestampTz('voided_at')->nullable();
            $table->foreignId('voided_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->uuid('client_uuid')->unique();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('created_at')->useCurrent();
            $table->index(['opening_receivable_id', 'status']);
            $table->index(['company_id', 'received_date']);
        });

        DB::unprepared(<<<'SQL'
            -- docs/03 §1: a project is named only together with its company and its client, so an opening receivable can never
            -- point at a project of another company or another client. The project's company and client are frozen by the
            -- application while one points at it (ProjectController::companyLocked / clientLocked); this key is the backstop.
            create unique index projects_id_client_unique on projects (id, client_id);

            alter table opening_receivables add constraint opening_receivables_project_company_fk foreign key (project_id, company_id)
                references projects (id, company_id) on delete restrict;
            alter table opening_receivables add constraint opening_receivables_project_client_fk foreign key (project_id, client_id)
                references projects (id, client_id) on delete restrict;
            alter table opening_receivables add constraint opening_receivables_amount_check check (amount > 0);
            alter table opening_receivables add constraint opening_receivables_dates_check check (due_date is null or due_date >= effective_date);
            alter table opening_receivables add constraint opening_receivables_number_check check (btrim(number) <> '');
            alter table opening_receivables add constraint opening_receivables_legacy_check
                check (legacy_reference is null or (btrim(legacy_reference) <> '' and char_length(legacy_reference) <= 100));
            alter table opening_receivables add constraint opening_receivables_status_check check (status in ('active', 'void'));
            alter table opening_receivables add constraint opening_receivables_void_check
                check (status <> 'void' or (void_reason is not null and btrim(void_reason) <> '' and voided_at is not null and voided_by is not null));
            -- BR-79: the same legacy reference of one client of one company is recorded once while the record stands, however
            -- it is spelled in case or spacing; a voided record frees it.
            create unique index opening_receivables_legacy_unique on opening_receivables (company_id, client_id, lower(btrim(legacy_reference)))
                where status = 'active' and legacy_reference is not null;

            -- The collection shares its record's company, and a transfer names an account of that company (as `payments`).
            alter table opening_receivable_collections add constraint opening_receivable_collections_record_fk
                foreign key (opening_receivable_id, company_id) references opening_receivables (id, company_id) on delete restrict;
            alter table opening_receivable_collections add constraint opening_receivable_collections_bank_fk
                foreign key (bank_account_id, company_id) references company_bank_accounts (id, company_id) on delete restrict;
            alter table opening_receivable_collections add constraint opening_receivable_collections_amounts_check
                check (cash_amount >= 0 and deduction_amount >= 0 and cash_amount + deduction_amount > 0);
            -- A deduction has its type and an amount above 0, or neither.
            alter table opening_receivable_collections add constraint opening_receivable_collections_deduction_check
                check ((deduction_type is null and deduction_amount = 0) or (deduction_type is not null and deduction_amount > 0));
            alter table opening_receivable_collections add constraint opening_receivable_collections_deduction_type_check
                check (deduction_type is null or deduction_type in (
                    'ppn_dipungut', 'pph_22', 'pph_23', 'pph_4_2', 'pph_lain', 'fee_marketplace', 'biaya_bank', 'pembulatan',
                    'penghapusan', 'lainnya'));
            -- BR-72: a write-off carries no cash.
            alter table opening_receivable_collections add constraint opening_receivable_collections_writeoff_check
                check (deduction_type is distinct from 'penghapusan' or cash_amount = 0);
            alter table opening_receivable_collections add constraint opening_receivable_collections_method_check
                check (method in ('transfer', 'tunai', 'cek_giro', 'virtual_account', 'lainnya'));
            alter table opening_receivable_collections add constraint opening_receivable_collections_transfer_check
                check (method <> 'transfer' or bank_account_id is not null);
            alter table opening_receivable_collections add constraint opening_receivable_collections_status_check check (status in ('active', 'void'));
            alter table opening_receivable_collections add constraint opening_receivable_collections_void_check
                check (status <> 'void' or (void_reason is not null and btrim(void_reason) <> '' and voided_at is not null and voided_by is not null));
        SQL);

        DB::unprepared(<<<'SQL'
            -- BR-77: an opening receivable is a fact. It is recorded active, never deleted, and only goes active → void with
            -- a reason, and only while it has no active collection; nothing it states changes.
            create or replace function opening_receivables_guard() returns trigger language plpgsql as $$
            begin
                if tg_op = 'DELETE' then
                    raise exception 'An opening receivable cannot be deleted' using errcode = 'P0001';
                end if;
                if tg_op = 'INSERT' then
                    if new.status <> 'active' then
                        raise exception 'An opening receivable is recorded as active' using errcode = 'P0001';
                    end if;
                    return new;
                end if;
                if old.status <> 'active' or new.status <> 'void' then
                    raise exception 'An opening receivable only goes from active to void' using errcode = 'P0001';
                end if;
                if new.void_reason is null or btrim(new.void_reason) = '' then
                    raise exception 'Voiding an opening receivable needs a reason' using errcode = 'P0001';
                end if;
                if (new.company_id, new.client_id, new.project_id, new.number, new.legacy_reference, new.effective_date, new.amount,
                        new.due_date, new.notes, new.client_uuid, new.created_by, new.created_at)
                    is distinct from
                    (old.company_id, old.client_id, old.project_id, old.number, old.legacy_reference, old.effective_date, old.amount,
                        old.due_date, old.notes, old.client_uuid, old.created_by, old.created_at) then
                    raise exception 'The content of an opening receivable cannot change' using errcode = 'P0001';
                end if;
                if exists (select 1 from opening_receivable_collections where opening_receivable_id = old.id and status = 'active') then
                    raise exception 'An opening receivable with an active collection cannot be voided' using errcode = 'P0001';
                end if;
                return new;
            end;
            $$;
            create trigger opening_receivables_guard before insert or update or delete on opening_receivables
                for each row execute function opening_receivables_guard();
            create trigger opening_receivables_no_truncate before truncate on opening_receivables
                for each statement execute function reject_append_only_change();

            -- BR-78: a collection is a fact too. It is recorded active on an active opening receivable, not before the
            -- receivable's effective date, and only goes active → void with a reason; nothing else changes.
            create or replace function opening_receivable_collections_guard() returns trigger language plpgsql as $$
            declare
                parent_status text;
                parent_effective date;
            begin
                if tg_op = 'DELETE' then
                    raise exception 'A collection cannot be deleted' using errcode = 'P0001';
                end if;
                if tg_op = 'INSERT' then
                    select status, effective_date into parent_status, parent_effective from opening_receivables where id = new.opening_receivable_id;
                    if parent_status is distinct from 'active' then
                        raise exception 'A collection belongs to an active opening receivable' using errcode = 'P0001';
                    end if;
                    if new.status <> 'active' then
                        raise exception 'A collection is recorded as active' using errcode = 'P0001';
                    end if;
                    if new.received_date < parent_effective then
                        raise exception 'A collection is not received before the effective date of its opening receivable' using errcode = '23514';
                    end if;
                    return new;
                end if;
                if old.status <> 'active' or new.status <> 'void' then
                    raise exception 'A collection only goes from active to void' using errcode = 'P0001';
                end if;
                if new.void_reason is null or btrim(new.void_reason) = '' then
                    raise exception 'Voiding a collection needs a reason' using errcode = 'P0001';
                end if;
                if (new.company_id, new.opening_receivable_id, new.received_date, new.cash_amount, new.deduction_type, new.deduction_amount,
                        new.method, new.bank_account_id, new.reference, new.overpayment_confirmed, new.client_uuid, new.created_by, new.created_at)
                    is distinct from
                    (old.company_id, old.opening_receivable_id, old.received_date, old.cash_amount, old.deduction_type, old.deduction_amount,
                        old.method, old.bank_account_id, old.reference, old.overpayment_confirmed, old.client_uuid, old.created_by, old.created_at) then
                    raise exception 'The content of a collection cannot change' using errcode = 'P0001';
                end if;
                return new;
            end;
            $$;
            create trigger opening_receivable_collections_guard before insert or update or delete on opening_receivable_collections
                for each row execute function opening_receivable_collections_guard();
            create trigger opening_receivable_collections_no_truncate before truncate on opening_receivable_collections
                for each statement execute function reject_append_only_change();

            -- BR-34: the company code is permanent once a number carries it. An opening receivable's number (PA-{code}-…) is
            -- one more such record; the other conditions are those of 2026_12_12_000001, unchanged.
            create or replace function companies_code_lock() returns trigger language plpgsql as $$
            declare
                used boolean := false;
            begin
                if new.code is distinct from old.code then
                    if to_regclass('public.projects') is not null then
                        execute 'select exists (select 1 from projects where company_id = $1)' into used using old.id;
                    end if;
                    if not used and to_regclass('public.documents') is not null then
                        execute 'select exists (select 1 from documents where company_id = $1 and status <> ''draft'')'
                            into used using old.id;
                    end if;
                    if not used and to_regclass('public.stock_records') is not null then
                        execute 'select exists (select 1 from stock_records where company_id = $1 and status <> ''draft'')'
                            into used using old.id;
                    end if;
                    if not used and to_regclass('public.delivery_returns') is not null then
                        execute 'select exists (select 1 from delivery_returns where company_id = $1)' into used using old.id;
                    end if;
                    if not used and to_regclass('public.opening_receivables') is not null then
                        execute 'select exists (select 1 from opening_receivables where company_id = $1)' into used using old.id;
                    end if;
                    if used then
                        raise exception 'The company code is permanent after the first project, final document, stock record or opening receivable'
                            using errcode = 'P0001';
                    end if;
                end if;
                return new;
            end;
            $$;

            -- docs/03 §5: the balance of every active opening receivable, read by its list, by Beranda's Piutang, ageing and
            -- Terlambat and by the invoice list's Piutang block. Overdue days depend on today's business date, so the
            -- application derives them with its own clock, as for `invoice_balances`.
            create view opening_receivable_balances as
            select b.opening_receivable_id, b.company_id, b.client_id, b.project_id, b.amount, b.cash_in, b.deductions, b.write_off,
                   b.cash_in + b.deductions + b.write_off as settled,
                   b.amount - (b.cash_in + b.deductions + b.write_off) as remaining,
                   case
                       when b.cash_in + b.deductions + b.write_off = 0 then 'unpaid'
                       when b.cash_in + b.deductions + b.write_off < b.amount then 'partial'
                       when b.cash_in + b.deductions + b.write_off = b.amount then 'paid'
                       else 'overpaid'
                   end as payment_status,
                   b.effective_date, b.due_date
            from (
                select o.id as opening_receivable_id, o.company_id, o.client_id, o.project_id, o.amount, o.effective_date, o.due_date,
                       coalesce((select sum(c.cash_amount) from opening_receivable_collections c
                                 where c.opening_receivable_id = o.id and c.status = 'active'), 0)::bigint as cash_in,
                       coalesce((select sum(c.deduction_amount) from opening_receivable_collections c
                                 where c.opening_receivable_id = o.id and c.status = 'active' and c.deduction_type is distinct from 'penghapusan'), 0)::bigint as deductions,
                       coalesce((select sum(c.deduction_amount) from opening_receivable_collections c
                                 where c.opening_receivable_id = o.id and c.status = 'active' and c.deduction_type = 'penghapusan'), 0)::bigint as write_off
                from opening_receivables o
                where o.status = 'active'
            ) b;
        SQL);
    }

    public function down(): void
    {
        DB::unprepared('drop view if exists opening_receivable_balances;');
        Schema::dropIfExists('opening_receivable_collections');
        Schema::dropIfExists('opening_receivables');
        DB::unprepared(<<<'SQL'
            drop index if exists projects_id_client_unique;
            drop function if exists opening_receivable_collections_guard();
            drop function if exists opening_receivables_guard();
            create or replace function companies_code_lock() returns trigger language plpgsql as $$
            declare
                used boolean := false;
            begin
                if new.code is distinct from old.code then
                    if to_regclass('public.projects') is not null then
                        execute 'select exists (select 1 from projects where company_id = $1)' into used using old.id;
                    end if;
                    if not used and to_regclass('public.documents') is not null then
                        execute 'select exists (select 1 from documents where company_id = $1 and status <> ''draft'')'
                            into used using old.id;
                    end if;
                    if not used and to_regclass('public.stock_records') is not null then
                        execute 'select exists (select 1 from stock_records where company_id = $1 and status <> ''draft'')'
                            into used using old.id;
                    end if;
                    if not used and to_regclass('public.delivery_returns') is not null then
                        execute 'select exists (select 1 from delivery_returns where company_id = $1)' into used using old.id;
                    end if;
                    if used then
                        raise exception 'The company code is permanent after the first project, final document or stock record'
                            using errcode = 'P0001';
                    end if;
                end if;
                return new;
            end;
            $$;
        SQL);
    }
};
