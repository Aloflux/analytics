<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sites', function (Blueprint $table) {
            $table->boolean('include_subdomains')->default(false)->after('domain');
        });

        Schema::table('events', function (Blueprint $table) {
            $table->string('hostname')->nullable()->after('site_id');
        });

        // Every hit recorded so far came from the site's own domain.
        DB::table('events')->whereNull('hostname')->update([
            'hostname' => DB::raw('(select domain from sites where sites.id = events.site_id)'),
        ]);
    }

    public function down(): void
    {
        Schema::table('events', function (Blueprint $table) {
            $table->dropColumn('hostname');
        });

        Schema::table('sites', function (Blueprint $table) {
            $table->dropColumn('include_subdomains');
        });
    }
};
