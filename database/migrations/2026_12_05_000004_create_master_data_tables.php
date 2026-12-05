<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Shared master data (docs/03-DATABASE.md §3.3): clients with units and contacts, suppliers, products and barcodes. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('clients', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('kind', 16)->default('instansi');
            $table->text('address')->nullable();
            $table->string('city', 100)->nullable();
            $table->string('npwp', 16)->nullable();
            $table->string('phone', 32)->nullable();
            $table->string('email')->nullable();
            $table->text('notes')->nullable();
            $table->jsonb('default_pack')->nullable();
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('version')->default(1);
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();
        });
        DB::unprepared(<<<'SQL'
            alter table clients add constraint clients_kind_check
                check (kind in ('instansi', 'sekolah', 'universitas', 'perusahaan', 'perorangan', 'lainnya'));
            alter table clients add constraint clients_npwp_check check (npwp is null or npwp ~ '^[0-9]{15,16}$');
            create index clients_name_lower on clients (lower(name));
        SQL);

        Schema::create('client_units', function (Blueprint $table) {
            $table->id();
            $table->foreignId('client_id')->constrained()->restrictOnDelete();
            $table->string('name');
            $table->text('address')->nullable();
            $table->string('city', 100)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestampsTz();
        });

        Schema::create('client_contacts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('client_id')->constrained()->restrictOnDelete();
            $table->foreignId('client_unit_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('name');
            $table->string('position')->nullable();
            $table->string('nip', 18)->nullable();
            $table->string('phone', 32)->nullable();
            $table->string('email')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestampsTz();
        });
        DB::unprepared(<<<'SQL'
            alter table client_contacts add column roles text[] not null default '{}';
            alter table client_contacts add constraint client_contacts_nip_check check (nip is null or nip ~ '^[0-9]{18}$');
            alter table client_contacts add constraint client_contacts_roles_check
                check (roles <@ array['pic', 'ppk', 'bendahara', 'penerima', 'pemeriksa']::text[]);
        SQL);

        Schema::create('suppliers', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->text('address')->nullable();
            $table->string('city', 100)->nullable();
            $table->string('npwp', 16)->nullable();
            $table->string('phone', 32)->nullable();
            $table->string('email')->nullable();
            $table->string('contact_name')->nullable();
            $table->text('notes')->nullable();
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('version')->default(1);
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();
        });
        DB::unprepared(<<<'SQL'
            alter table suppliers add constraint suppliers_npwp_check check (npwp is null or npwp ~ '^[0-9]{15,16}$');
            create index suppliers_name_lower on suppliers (lower(name));
        SQL);

        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->string('kind', 8)->default('goods');
            $table->string('code', 64);
            $table->string('name');
            $table->string('unit', 32);
            $table->bigInteger('default_price')->default(0);
            $table->text('specification')->nullable();
            $table->char('photo_sha256', 64)->nullable();
            $table->boolean('track_stock')->default(false);
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('version')->default(1);
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();
        });
        DB::unprepared(<<<'SQL'
            alter table products add constraint products_kind_check check (kind in ('goods', 'service'));
            alter table products add constraint products_code_check check (code ~ '^[[:print:]]{1,64}$' and code = btrim(code));
            alter table products add constraint products_price_check check (default_price >= 0);
            alter table products add constraint products_track_stock_check check (kind = 'goods' or not track_stock);
            alter table products add constraint products_photo_check check (photo_sha256 is null or photo_sha256 ~ '^[0-9a-f]{64}$');
            create unique index products_code_lower_unique on products (lower(code));
            create index products_name_lower on products (lower(name));
        SQL);

        Schema::create('product_barcodes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained()->restrictOnDelete();
            $table->string('barcode', 64)->unique();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('created_at')->useCurrent();
        });
        DB::unprepared(<<<'SQL'
            alter table product_barcodes add constraint product_barcodes_barcode_check
                check (barcode ~ '^[[:print:]]{1,64}$' and barcode = btrim(barcode));

            -- BR-107: a barcode never equals another product's code, and a code never equals another product's barcode.
            create or replace function product_codes_disjoint() returns trigger language plpgsql as $$
            begin
                if tg_table_name = 'product_barcodes' then
                    if exists (select 1 from products where lower(code) = lower(new.barcode) and id <> new.product_id) then
                        raise exception 'The barcode % is another product''s code', new.barcode using errcode = '23505';
                    end if;
                else
                    if exists (select 1 from product_barcodes where lower(barcode) = lower(new.code) and product_id <> new.id) then
                        raise exception 'The product code % is another product''s barcode', new.code using errcode = '23505';
                    end if;
                end if;
                return new;
            end;
            $$;
            create trigger product_barcodes_disjoint before insert or update on product_barcodes
                for each row execute function product_codes_disjoint();
            create trigger products_code_disjoint before insert or update of code on products
                for each row execute function product_codes_disjoint();
        SQL);
    }

    public function down(): void
    {
        DB::unprepared('drop trigger if exists products_code_disjoint on products');
        Schema::dropIfExists('product_barcodes');
        DB::unprepared('drop function if exists product_codes_disjoint()');
        Schema::dropIfExists('products');
        Schema::dropIfExists('suppliers');
        Schema::dropIfExists('client_contacts');
        Schema::dropIfExists('client_units');
        Schema::dropIfExists('clients');
    }
};
