<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Replaces the on/off include_subdomains flag with a mode:
 *   none     – only the exact domain
 *   all      – every *.domain
 *   selected – only the hosts listed in included_subdomains
 */
return new class extends Migration
{
    public function up(): void
    {
        // Runs inside this migration's transaction: fail fast rather than
        // queue behind a long query and block every request touching `sites`.
        if (DB::getDriverName() === 'pgsql') {
            DB::statement("set local lock_timeout = '5s'");
        }

        Schema::table('sites', function (Blueprint $table) {
            $table->string('subdomain_mode', 16)->default('none')->after('domain');
            $table->json('included_subdomains')->nullable()->after('subdomain_mode');
        });

        DB::table('sites')->where('include_subdomains', true)->update(['subdomain_mode' => 'all']);

        Schema::table('sites', function (Blueprint $table) {
            $table->dropColumn('include_subdomains');
        });
    }

    public function down(): void
    {
        Schema::table('sites', function (Blueprint $table) {
            $table->boolean('include_subdomains')->default(false)->after('domain');
        });

        DB::table('sites')->where('subdomain_mode', '!=', 'none')->update(['include_subdomains' => true]);

        Schema::table('sites', function (Blueprint $table) {
            $table->dropColumn(['subdomain_mode', 'included_subdomains']);
        });
    }
};
