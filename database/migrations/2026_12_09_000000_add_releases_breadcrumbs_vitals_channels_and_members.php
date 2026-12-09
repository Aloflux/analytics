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

        // Release tracking: the version set with data-release on the snippet.
        Schema::table('events', function (Blueprint $table) {
            $table->string('release', 64)->nullable();
            $table->index(['site_id', 'release', 'occurred_at']);
        });

        Schema::table('error_events', function (Blueprint $table) {
            $table->string('release', 64)->nullable();
            // What the visitor did just before the error (clicks, navigations,
            // requests, console messages), recorded by tracker.js.
            $table->json('breadcrumbs')->nullable();
        });

        Schema::table('error_groups', function (Blueprint $table) {
            $table->string('first_release', 64)->nullable();
            $table->string('last_release', 64)->nullable();
            // Set when a resolved issue comes back: the release it came back in.
            $table->string('regressed_release', 64)->nullable();
            $table->timestamp('regressed_at')->nullable();
        });

        // Real-user page speed (Core Web Vitals), one row per metric per page load.
        Schema::create('web_vitals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('site_id')->constrained()->cascadeOnDelete();
            $table->string('pathname', 2048);
            $table->string('metric', 8);   // LCP | INP | CLS | FCP | TTFB
            $table->double('value');       // ms, or unitless for CLS
            $table->string('rating', 20);  // good | needs-improvement | poor
            $table->string('device_type', 16)->nullable();
            $table->string('release', 64)->nullable();
            $table->timestamp('occurred_at');

            $table->index(['site_id', 'metric', 'occurred_at']);
        });

        // Where alerts are sent besides email: Slack, Discord, or any webhook.
        Schema::create('notification_channels', function (Blueprint $table) {
            $table->id();
            $table->foreignId('site_id')->constrained()->cascadeOnDelete();
            $table->string('type', 16);      // slack | discord | webhook
            $table->string('name', 120);
            $table->text('url');             // encrypted
            $table->string('secret', 64)->nullable(); // HMAC key for generic webhooks
            $table->json('events');          // which events are delivered
            $table->boolean('enabled')->default(true);
            $table->timestamp('last_sent_at')->nullable();
            $table->boolean('last_ok')->nullable();
            $table->string('last_error', 500)->nullable();
            $table->timestamps();
        });

        // People other than the owner who can open a site.
        Schema::create('site_members', function (Blueprint $table) {
            $table->id();
            $table->foreignId('site_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('role', 16); // viewer | editor
            $table->foreignId('added_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['site_id', 'user_id']);
            $table->index('user_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('site_members');
        Schema::dropIfExists('notification_channels');
        Schema::dropIfExists('web_vitals');

        Schema::table('error_groups', function (Blueprint $table) {
            $table->dropColumn(['first_release', 'last_release', 'regressed_release', 'regressed_at']);
        });

        Schema::table('error_events', function (Blueprint $table) {
            $table->dropColumn(['release', 'breadcrumbs']);
        });

        Schema::table('events', function (Blueprint $table) {
            $table->dropIndex(['site_id', 'release', 'occurred_at']);
            $table->dropColumn('release');
        });
    }
};
