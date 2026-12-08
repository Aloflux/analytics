<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Fail fast rather than queue behind a long query and block every
        // request touching `sites`.
        if (DB::getDriverName() === 'pgsql') {
            DB::statement("set local lock_timeout = '5s'");
        }

        Schema::table('sites', function (Blueprint $table) {
            $table->boolean('error_tracking_enabled')->default(true);
            $table->boolean('uptime_enabled')->default(true);
            $table->string('uptime_url', 2048)->nullable();
            $table->boolean('uptime_alerts_enabled')->default(true);
            $table->string('uptime_status', 16)->nullable(); // up | down | null (never checked)
            $table->timestamp('uptime_checked_at')->nullable();
            $table->timestamp('uptime_status_changed_at')->nullable();
        });

        // One row per distinct error ("issue"), grouped by fingerprint.
        Schema::create('error_groups', function (Blueprint $table) {
            $table->id();
            $table->foreignId('site_id')->constrained()->cascadeOnDelete();
            $table->string('fingerprint', 64);
            $table->string('type', 120);
            $table->string('message', 1000);
            $table->string('source', 2048)->nullable();
            $table->string('status', 16)->default('unresolved'); // unresolved | resolved | ignored
            $table->unsignedInteger('occurrences')->default(0);
            $table->timestamp('first_seen_at');
            $table->timestamp('last_seen_at');
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();

            $table->unique(['site_id', 'fingerprint']);
            $table->index(['site_id', 'status', 'last_seen_at']);
        });

        // Every individual occurrence, for charts, breakdowns and stack traces.
        Schema::create('error_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('error_group_id')->constrained()->cascadeOnDelete();
            $table->foreignId('site_id')->constrained()->cascadeOnDelete();
            $table->string('hostname')->nullable();
            $table->string('pathname', 2048);
            $table->text('stack')->nullable();
            $table->unsignedInteger('line')->nullable();
            $table->unsignedInteger('column')->nullable();
            $table->boolean('handled')->default(false);
            $table->string('browser', 64)->nullable();
            $table->string('os', 64)->nullable();
            $table->string('device_type', 16)->nullable();
            $table->string('visitor_hash', 64);
            $table->string('session_id', 64)->nullable();
            $table->timestamp('occurred_at');

            $table->index(['site_id', 'occurred_at']);
            $table->index(['error_group_id', 'occurred_at']);
        });

        Schema::create('uptime_checks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('site_id')->constrained()->cascadeOnDelete();
            $table->boolean('is_up');
            $table->unsignedSmallInteger('status_code')->nullable();
            $table->unsignedInteger('response_ms')->nullable();
            $table->string('error', 500)->nullable();
            $table->timestamp('checked_at');

            $table->index(['site_id', 'checked_at']);
        });

        Schema::create('uptime_incidents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('site_id')->constrained()->cascadeOnDelete();
            $table->string('cause', 500);
            $table->unsignedSmallInteger('status_code')->nullable();
            $table->timestamp('started_at');
            $table->timestamp('resolved_at')->nullable();

            $table->index(['site_id', 'started_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('uptime_incidents');
        Schema::dropIfExists('uptime_checks');
        Schema::dropIfExists('error_events');
        Schema::dropIfExists('error_groups');

        Schema::table('sites', function (Blueprint $table) {
            $table->dropColumn([
                'error_tracking_enabled', 'uptime_enabled', 'uptime_url', 'uptime_alerts_enabled',
                'uptime_status', 'uptime_checked_at', 'uptime_status_changed_at',
            ]);
        });
    }
};
