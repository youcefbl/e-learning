<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Zoom / Google accounts that host meetings. Credentials are encrypted with APP_KEY.
        Schema::create('hosting_accounts', function (Blueprint $table) {
            $table->id();
            $table->string('provider', 10);               // zoom | google | fake
            $table->string('label', 100);
            $table->foreignId('owner_user_id')->nullable()->constrained('users')->nullOnDelete(); // null = organisation account
            $table->text('credentials');                  // encrypted JSON
            $table->string('host', 190)->nullable();      // Zoom user (email/id) or Google organiser email
            $table->unsignedInteger('capacity')->default(100);
            $table->string('status', 12)->default('unchecked'); // unchecked | connected | error
            $table->text('last_error')->nullable();
            $table->timestamp('last_checked_at')->nullable();
            $table->boolean('is_default')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('live_classes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('course_id')->constrained()->cascadeOnDelete();
            $table->foreignId('class_group_id')->constrained()->cascadeOnDelete();
            $table->foreignId('teacher_id')->constrained('users');
            $table->foreignId('hosting_account_id')->nullable()->constrained()->nullOnDelete();
            $table->string('provider', 10);
            $table->string('title', 160);
            $table->text('description')->nullable();
            $table->timestamp('starts_at');                // UTC
            $table->unsignedSmallInteger('duration_minutes');
            $table->string('status', 14)->default('pending_link'); // pending_link | scheduled | cancelled | failed
            $table->string('provider_meeting_id', 190)->nullable();
            $table->text('join_url')->nullable();
            $table->text('host_url')->nullable();          // encrypted
            $table->string('passcode', 40)->nullable();
            $table->string('sync_state', 10)->default('pending'); // pending | synced | failed
            $table->text('last_error')->nullable();
            $table->unsignedTinyInteger('sync_attempts')->default(0);
            $table->text('cancel_reason')->nullable();
            $table->timestamp('attendance_synced_at')->nullable();
            $table->timestamps();

            $table->index(['class_group_id', 'starts_at']);
            $table->index(['teacher_id', 'starts_at']);
            $table->index(['hosting_account_id', 'starts_at']);
            $table->index(['status', 'starts_at']);
        });

        Schema::create('live_attendance', function (Blueprint $table) {
            $table->id();
            $table->foreignId('live_class_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('name', 190)->nullable();       // as reported by the provider (unmatched guests)
            $table->string('email', 190)->nullable();
            $table->timestamp('joined_at')->nullable();
            $table->timestamp('left_at')->nullable();
            $table->unsignedInteger('duration_seconds')->default(0);
            $table->string('source', 12);                  // join_click | provider
            $table->timestamps();

            $table->index(['live_class_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('live_attendance');
        Schema::dropIfExists('live_classes');
        Schema::dropIfExists('hosting_accounts');
    }
};
