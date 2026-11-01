<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Safe to run on a live, busy database:
 *
 *  - Not wrapped in one transaction. Inside a transaction, Postgres would
 *    hold the ADD COLUMN's exclusive lock on `events` until the whole
 *    backfill finished, blocking every pageview insert and dashboard read.
 *  - lock_timeout: if a long query is holding `events`, the ALTER gives up
 *    after a few seconds (just re-run migrate) instead of queueing and
 *    stalling all traffic behind it.
 *  - Adding a nullable column without a default is a metadata-only change
 *    in Postgres 11+ (no table rewrite).
 *  - The backfill runs in small id-range batches, each committed on its
 *    own, so row locks are short. It only touches rows still NULL, so an
 *    interrupted run can simply be re-run and resumes where it stopped.
 */
return new class extends Migration
{
    public $withinTransaction = false;

    private const BATCH_SIZE = 5000;

    public function up(): void
    {
        $this->withLockTimeout(function () {
            if (! Schema::hasColumn('sites', 'include_subdomains') && ! Schema::hasColumn('sites', 'subdomain_mode')) {
                Schema::table('sites', function (Blueprint $table) {
                    $table->boolean('include_subdomains')->default(false)->after('domain');
                });
            }

            if (! Schema::hasColumn('events', 'hostname')) {
                Schema::table('events', function (Blueprint $table) {
                    $table->string('hostname')->nullable()->after('site_id');
                });
            }
        });

        $this->backfillHostnames();
    }

    public function down(): void
    {
        $this->withLockTimeout(function () {
            if (Schema::hasColumn('events', 'hostname')) {
                Schema::table('events', function (Blueprint $table) {
                    $table->dropColumn('hostname');
                });
            }

            if (Schema::hasColumn('sites', 'include_subdomains')) {
                Schema::table('sites', function (Blueprint $table) {
                    $table->dropColumn('include_subdomains');
                });
            }
        });
    }

    /** Every hit recorded so far came from the site's own domain. */
    private function backfillHostnames(): void
    {
        $maxId = (int) DB::table('events')->max('id');

        for ($start = 1; $start <= $maxId; $start += self::BATCH_SIZE) {
            DB::table('events')
                ->whereBetween('id', [$start, $start + self::BATCH_SIZE - 1])
                ->whereNull('hostname')
                ->update([
                    'hostname' => DB::raw('(select domain from sites where sites.id = events.site_id)'),
                ]);
        }
    }

    private function withLockTimeout(callable $callback): void
    {
        $pgsql = DB::getDriverName() === 'pgsql';

        if ($pgsql) {
            DB::statement("set lock_timeout = '5s'");
        }

        try {
            $callback();
        } finally {
            if ($pgsql) {
                DB::statement('reset lock_timeout');
            }
        }
    }
};
