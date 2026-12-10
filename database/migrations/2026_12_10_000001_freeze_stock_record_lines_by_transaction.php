<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * LJ-007: the lines of a posted stock record are frozen for every transaction except the one that posted it. Additive
 * only: one nullable column, one trigger and a replaced trigger function; no existing column or row changes.
 *
 * The S8 guard compared `posted_at` with `now()` to the second (the column is `timestamp(0)`), so a separate
 * transaction that began within the posting second could still change a posted line. Posting now stamps the record
 * with the id of the transaction that did it (`txid_current()`, the top-level id, so savepoints of nested application
 * transactions keep the same value), and the lines trigger lets a change through only when it runs in that very
 * transaction. `posted_at` stays a second condition: transaction ids are unique only inside one cluster, so after a
 * restore into another cluster a reused id never matches a posting second of the past.
 *
 * The stamp is made by the database, not by application code, so the previous application image keeps working
 * (expand-only, docs/03-DATABASE.md §8): it posts and writes its lines in one transaction, as before.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            alter table stock_records add column posted_txid bigint;

            -- The transaction that posts a record (inserted as posted, or draft → posted) is stamped; the stamp is never rewritten.
            create or replace function stock_records_stamp_posting() returns trigger language plpgsql as $$
            begin
                if new.status = 'posted' and (tg_op = 'INSERT' or old.status is distinct from 'posted') then
                    new.posted_txid := txid_current();
                elsif tg_op = 'UPDATE' then
                    new.posted_txid := old.posted_txid;
                else
                    new.posted_txid := null;
                end if;
                return new;
            end;
            $$;
            create trigger stock_records_stamp_posting before insert or update on stock_records
                for each row execute function stock_records_stamp_posting();

            -- BR-101: a posted record's lines never change, except inside the transaction that posted the record.
            create or replace function stock_record_lines_freeze() returns trigger language plpgsql as $$
            declare
                rec stock_records%rowtype;
            begin
                select * into rec from stock_records where id = coalesce(new.stock_record_id, old.stock_record_id);
                if rec.status = 'draft'
                    or (tg_op <> 'DELETE' and rec.status = 'posted' and rec.posted_txid = txid_current()
                        and rec.posted_at = now()::timestamptz(0)) then
                    return coalesce(new, old);
                end if;
                raise exception 'The lines of a posted stock record never change' using errcode = '23514';
            end;
            $$;
        SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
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
            drop trigger if exists stock_records_stamp_posting on stock_records;
            drop function if exists stock_records_stamp_posting();
            alter table stock_records drop column if exists posted_txid;
        SQL);
    }
};
