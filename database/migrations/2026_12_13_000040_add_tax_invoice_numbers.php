<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * JOGJA-GAP-007 *Nomor faktur pajak* per invoice (docs/03-DATABASE.md §3.5, A-INV-07). Additive only: a nullable
 * `invoices.tax_invoice_number` holds the NSFP of the Faktur Pajak the user made for a final invoice with PPN (digits only,
 * 16 or 17), unique per company among invoices that are not void, never on a draft; `invoices_guard` is replaced with the
 * same body plus one rule, so a void invoice keeps its number. No row changes, so the previous image keeps working.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            alter table invoices add column tax_invoice_number varchar(17) null;
            alter table invoices add constraint invoices_tax_invoice_number_check
                check (tax_invoice_number is null or (tax_invoice_number ~ '^[0-9]{16,17}$' and status <> 'draft'));
            create unique index invoices_tax_invoice_number_unique on invoices (company_id, tax_invoice_number)
                where tax_invoice_number is not null and status <> 'void';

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
                if old.status = 'void' and new.tax_invoice_number is distinct from old.tax_invoice_number then
                    raise exception 'A void invoice cannot change' using errcode = 'P0001';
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
            SQL);
    }

    public function down(): void
    {
        if (DB::table('invoices')->whereNotNull('tax_invoice_number')->exists()) {
            throw new RuntimeException('Tax invoice numbers are recorded; this migration is not rolled back.');
        }
        DB::unprepared(<<<'SQL'
            -- The guard of 2026_12_09_000001, before this migration.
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
            drop index invoices_tax_invoice_number_unique;
            alter table invoices drop constraint invoices_tax_invoice_number_check;
            alter table invoices drop column tax_invoice_number;
            SQL);
    }
};
