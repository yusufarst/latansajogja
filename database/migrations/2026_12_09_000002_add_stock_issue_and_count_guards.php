<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * S12 guards for manual issues (BR-105) and counts (BR-106), added to the S8 stock tables. Additive only: new
 * constraints and triggers, no column or table is changed or dropped.
 *
 * - A counted line stores the system quantity of the moment it was counted, and only then (BR-106).
 * - A movement has the sign of its kind: receipts, returns and the cancellations of issues and deliveries add stock;
 *   deliveries, issues and the cancellations of receipts and returns remove it; a count adjusts either way (BR-100).
 * - A *Keluarkan barang* record for a project is recorded only for a running project of the record's company (BR-105);
 *   its movements, and those that cancel it, carry exactly that project, which is what makes them project cost (BR-83).
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            alter table stock_record_lines add constraint stock_record_lines_count_pair_check
                check ((counted_quantity is null) = (system_quantity is null));

            alter table stock_movements add constraint stock_movements_sign_check check (
                case
                    when kind in ('receipt', 'delivery_cancel', 'issue_cancel', 'return') then quantity > 0
                    when kind in ('receipt_cancel', 'delivery', 'issue', 'return_cancel') then quantity < 0
                    else true
                end);

            create or replace function stock_records_issue_project_open() returns trigger language plpgsql as $$
            begin
                if new.type = 'issue' and new.reason = 'project' and not exists (
                    select 1 from projects where id = new.project_id and company_id = new.company_id and status = 'active'
                ) then
                    raise exception 'A stock issue for a project needs a running project of the same company' using errcode = '23514';
                end if;
                return new;
            end;
            $$;
            create trigger stock_records_issue_project_open before insert on stock_records
                for each row execute function stock_records_issue_project_open();

            create or replace function stock_movements_issue_project() returns trigger language plpgsql as $$
            declare
                record_project bigint;
            begin
                if new.kind in ('issue', 'issue_cancel') then
                    select r.project_id into record_project from stock_record_lines l
                        join stock_records r on r.id = l.stock_record_id where l.id = new.stock_record_line_id;
                    if new.project_id is distinct from record_project then
                        raise exception 'An issue movement carries the project of its record' using errcode = '23514';
                    end if;
                end if;
                return new;
            end;
            $$;
            create trigger stock_movements_issue_project before insert on stock_movements
                for each row execute function stock_movements_issue_project();
        SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
            drop trigger if exists stock_movements_issue_project on stock_movements;
            drop function if exists stock_movements_issue_project();
            drop trigger if exists stock_records_issue_project_open on stock_records;
            drop function if exists stock_records_issue_project_open();
            alter table stock_movements drop constraint if exists stock_movements_sign_check;
            alter table stock_record_lines drop constraint if exists stock_record_lines_count_pair_check;
        SQL);
    }
};
