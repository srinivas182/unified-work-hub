<?php

declare(strict_types=1);

use App\Support\Tenancy\Rls;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Sprint 45C (ADR-0129): OneDrive and Google Drive. A person's own
 * connection (only they can use it: own_only policy, like calendars); links
 * to Drive files on jobs (metadata only, never contents); a company's
 * "save invoices to this folder" setting and what was saved.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('drive_connections', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('group_id');
            $table->uuid('user_id');
            $table->string('provider', 12); // google, microsoft
            $table->string('address', 254);
            $table->text('credentials')->nullable(); // encrypted
            $table->string('status', 20)->default('active'); // active, needs_reconnect
            $table->string('last_error', 300)->nullable();
            $table->timestamps();
            $table->unique(['group_id', 'user_id']);
        });
        Rls::enable('drive_connections');
        $me = Rls::id('user_id'); // read once per query (ADR-0111)
        DB::statement("CREATE POLICY own_only ON drive_connections AS RESTRICTIVE USING (user_id = {$me}) WITH CHECK (user_id = {$me})");

        Schema::create('drive_links', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('group_id');
            $table->uuid('company_id');
            $table->uuid('job_id');
            $table->string('provider', 12);
            $table->string('file_id', 200);
            $table->string('name', 250);
            $table->string('mime', 120)->nullable();
            $table->unsignedBigInteger('size')->nullable();
            $table->string('web_url', 1000);
            $table->uuid('added_by');
            $table->timestamps();
            $table->unique(['job_id', 'provider', 'file_id']);
            $table->index(['group_id', 'company_id', 'job_id']);
        });
        Rls::enable('drive_links', companyScoped: true);

        Schema::create('drive_copy_settings', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('group_id');
            $table->uuid('company_id')->unique();
            $table->uuid('user_id'); // whose connection saves the copies
            $table->string('provider', 12);
            $table->string('folder_id', 200);
            $table->string('folder_name', 250);
            $table->boolean('invoices')->default(true);
            $table->boolean('month_folders')->default(true); // 2027-02 inside the folder
            $table->timestamps();
        });
        Rls::enable('drive_copy_settings', companyScoped: true);

        Schema::create('drive_copies', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('group_id');
            $table->uuid('company_id');
            $table->uuid('invoice_id');
            $table->string('name', 250);
            $table->string('status', 10)->default('pending'); // pending, saved, failed
            $table->string('web_url', 1000)->nullable();
            $table->string('last_error', 200)->nullable();
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->timestamps();
            $table->unique(['company_id', 'invoice_id']);
        });
        Rls::enable('drive_copies', companyScoped: true);
    }

    public function down(): void
    {
        Schema::dropIfExists('drive_copies');
        Schema::dropIfExists('drive_copy_settings');
        Schema::dropIfExists('drive_links');
        Schema::dropIfExists('drive_connections');
    }
};
