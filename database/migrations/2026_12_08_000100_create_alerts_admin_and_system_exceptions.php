<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement("set local lock_timeout = '5s'");
        }

        Schema::table('users', function (Blueprint $table) {
            $table->boolean('is_super_admin')->default(false);
        });

        // Threshold alert rules evaluated every minute (Grafana-style).
        Schema::create('alert_rules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('site_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('metric', 32);     // visitors | pageviews | errors | response_time | failed_checks
            $table->string('operator', 8);    // above | below
            $table->double('threshold');
            $table->unsignedInteger('window_minutes');
            $table->boolean('enabled')->default(true);
            $table->string('state', 16)->default('ok'); // ok | firing | no_data
            $table->double('last_value')->nullable();
            $table->timestamp('last_evaluated_at')->nullable();
            $table->timestamp('last_triggered_at')->nullable();
            $table->timestamps();

            $table->index(['enabled', 'site_id']);
        });

        // Exceptions thrown by this application itself, grouped like issues.
        Schema::create('system_exceptions', function (Blueprint $table) {
            $table->id();
            $table->string('fingerprint', 64)->unique();
            $table->string('class');
            $table->string('message', 1000);
            $table->string('file', 1000)->nullable();
            $table->unsignedInteger('line')->nullable();
            $table->text('trace')->nullable();
            $table->string('last_url', 2048)->nullable();
            $table->string('last_method', 10)->nullable();
            $table->foreignId('last_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedInteger('occurrences')->default(0);
            $table->string('status', 16)->default('unresolved');
            $table->timestamp('first_seen_at');
            $table->timestamp('last_seen_at');
            $table->timestamps();

            $table->index(['status', 'last_seen_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('system_exceptions');
        Schema::dropIfExists('alert_rules');

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('is_super_admin');
        });
    }
};
