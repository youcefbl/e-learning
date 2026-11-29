<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Each change to a class (reschedule, cancel) bumps its revision, so a meeting sync that
 * started before the change can tell its result is stale.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('live_classes', function (Blueprint $table) {
            $table->unsignedInteger('revision')->default(0)->after('sync_attempts');
        });
    }

    public function down(): void
    {
        Schema::table('live_classes', function (Blueprint $table) {
            $table->dropColumn('revision');
        });
    }
};
