<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Runs inside this migration's transaction: fail fast rather than
        // queue behind a long query and block every request touching `sites`.
        if (DB::getDriverName() === 'pgsql') {
            DB::statement("set local lock_timeout = '5s'");
        }

        Schema::create('custom_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('site_id')->constrained()->cascadeOnDelete();
            $table->string('hostname')->nullable();
            $table->string('name', 120);
            $table->string('pathname', 2048);
            $table->json('props')->nullable();
            $table->string('visitor_hash', 64);
            $table->string('session_id', 64)->nullable();
            $table->timestamp('occurred_at');

            $table->index(['site_id', 'occurred_at']);
            $table->index(['site_id', 'name', 'occurred_at']);
        });

        Schema::create('goals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('site_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('type', 16); // event | page
            $table->string('match');   // event name, or a path that may contain *
            $table->timestamps();

            $table->unique(['site_id', 'type', 'match']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('goals');
        Schema::dropIfExists('custom_events');
    }
};
