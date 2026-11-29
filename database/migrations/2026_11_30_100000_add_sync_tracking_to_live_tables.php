<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * - live_classes.provider_create_started_at: set before the first "create meeting" call and kept
 *   across retries (also manual ones), so a later attempt first looks for the meeting an
 *   earlier, unanswered call may have created.
 * - live_attendance.matched_manually: a teacher's own matching survives a new import.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('live_classes', function (Blueprint $table) {
            $table->timestamp('provider_create_started_at')->nullable()->after('revision');
        });
        Schema::table('live_attendance', function (Blueprint $table) {
            $table->boolean('matched_manually')->default(false)->after('source');
        });
    }

    public function down(): void
    {
        Schema::table('live_classes', fn (Blueprint $table) => $table->dropColumn('provider_create_started_at'));
        Schema::table('live_attendance', fn (Blueprint $table) => $table->dropColumn('matched_manually'));
    }
};
