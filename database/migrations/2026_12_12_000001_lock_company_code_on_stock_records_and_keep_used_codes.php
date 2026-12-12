<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * BR-34 hardening (JOGJA-DEF-005). Additive only: one new append-only table and replaced trigger functions; no column or
 * table is changed or dropped.
 *
 * - The company code is permanent once the company has a project, a final document, a posted or cancelled stock record
 *   (TB, BK, SO) or a return (RT): each of these carries the code in its number.
 * - `company_codes_used` remembers every code a company has held, so a code that appeared in another company's numbers
 *   is never offered or accepted again for a different company. The company may take its own earlier code back.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            create table company_codes_used (
                code varchar(6) primary key,
                company_id bigint not null references companies (id) on delete restrict,
                created_at timestamptz not null default now()
            );
            create index company_codes_used_company_id_index on company_codes_used (company_id);
            create trigger company_codes_used_append_only before update or delete on company_codes_used
                for each row execute function reject_append_only_change();
            create trigger company_codes_used_no_truncate before truncate on company_codes_used
                for each statement execute function reject_append_only_change();

            insert into company_codes_used (code, company_id) select code, id from companies order by id;

            create or replace function companies_code_history() returns trigger language plpgsql as $$
            declare
                holder bigint;
            begin
                if tg_op = 'UPDATE' and new.code is not distinct from old.code then
                    return null;
                end if;
                select company_id into holder from company_codes_used where code = new.code;
                if holder is not null and holder <> new.id then
                    raise exception 'The company code was used by another company' using errcode = 'P0001';
                end if;
                if holder is null then
                    insert into company_codes_used (code, company_id) values (new.code, new.id);
                end if;
                return null;
            end;
            $$;
            create trigger companies_code_history after insert or update of code on companies
                for each row execute function companies_code_history();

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

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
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
                    if used then
                        raise exception 'The company code is permanent after the first project or final document'
                            using errcode = 'P0001';
                    end if;
                end if;
                return new;
            end;
            $$;
            drop trigger if exists companies_code_history on companies;
            drop function if exists companies_code_history();
            drop table if exists company_codes_used;
        SQL);
    }
};
