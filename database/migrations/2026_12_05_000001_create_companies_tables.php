<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Companies and admin company grants (docs/03-DATABASE.md §3.1, §3.2). The settings UI arrives in S3. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('companies', function (Blueprint $table) {
            $table->id();
            $table->string('legal_name');
            $table->string('code', 6);
            $table->string('legal_form')->nullable();
            $table->text('address')->nullable();
            $table->string('city')->nullable();
            $table->string('phone')->nullable();
            $table->string('email')->nullable();
            $table->string('npwp', 16)->nullable();
            $table->string('nib')->nullable();
            $table->char('logo_sha256', 64)->nullable();
            $table->char('stamp_sha256', 64)->nullable();
            $table->text('payment_terms_text')->nullable();
            $table->smallInteger('due_days')->default(30);
            $table->smallInteger('quotation_validity_days')->default(14);
            $table->string('po_title')->default('Purchase Order');
            $table->boolean('stock_negative_allowed')->default(false);
            $table->boolean('is_active')->default(true);
            $table->integer('version')->default(1);
            $table->foreignId('updated_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampsTz();
            $table->unique('code');
        });
        DB::statement("alter table companies add column image_types text[] not null default '{}'");
        DB::statement("alter table companies add constraint companies_code_check check (code ~ '^[A-Z][A-Z0-9]{1,5}$')");
        DB::statement("alter table companies add constraint companies_npwp_check check (npwp is null or npwp ~ '^[0-9]{15,16}$')");
        DB::statement('alter table companies add constraint companies_due_days_check check (due_days between 0 and 365)');
        DB::statement('alter table companies add constraint companies_validity_check check (quotation_validity_days between 1 and 365)');
        DB::statement("alter table companies add constraint companies_po_title_check check (po_title in ('Purchase Order', 'Surat Pesanan'))");

        Schema::create('company_user', function (Blueprint $table) {
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->timestampTz('created_at')->useCurrent();
            $table->primary(['user_id', 'company_id']);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->foreign('company_filter_id')->references('id')->on('companies')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->dropForeign(['company_filter_id']));
        Schema::dropIfExists('company_user');
        Schema::dropIfExists('companies');
    }
};
