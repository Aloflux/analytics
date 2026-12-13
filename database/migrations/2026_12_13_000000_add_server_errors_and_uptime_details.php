<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Catching 500s wherever they happen:
 * - extra pages per site for the uptime monitor, which URL a check was
 *   about, and an excerpt of the response when a check fails;
 * - server-side exceptions reported by the monitored app itself (with a
 *   per-site key), stored as issues next to the JavaScript errors.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sites', function (Blueprint $table) {
            $table->json('uptime_paths')->nullable()->after('uptime_url');
            // Encrypted; authenticates POST /api/collect/server-error.
            $table->text('server_key')->nullable();
        });

        Schema::table('uptime_checks', function (Blueprint $table) {
            $table->string('url', 2048)->nullable()->after('error');
            $table->text('response_excerpt')->nullable()->after('url');
        });

        Schema::table('uptime_incidents', function (Blueprint $table) {
            $table->text('response_excerpt')->nullable()->after('status_code');
        });

        Schema::table('error_groups', function (Blueprint $table) {
            $table->string('origin', 16)->default('browser')->after('site_id'); // browser | server
        });

        Schema::table('error_events', function (Blueprint $table) {
            $table->string('request_method', 10)->nullable();
            $table->string('environment', 64)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('error_events', function (Blueprint $table) {
            $table->dropColumn(['request_method', 'environment']);
        });

        Schema::table('error_groups', function (Blueprint $table) {
            $table->dropColumn('origin');
        });

        Schema::table('uptime_incidents', function (Blueprint $table) {
            $table->dropColumn('response_excerpt');
        });

        Schema::table('uptime_checks', function (Blueprint $table) {
            $table->dropColumn(['url', 'response_excerpt']);
        });

        Schema::table('sites', function (Blueprint $table) {
            $table->dropColumn(['uptime_paths', 'server_key']);
        });
    }
};
