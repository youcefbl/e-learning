<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Security plan S3: who opened what (evidence when content leaks), automatic flags for the
 * office, and the per-student stamped copies of PDFs.
 */
return new class extends Migration
{
    public function up(): void
    {
        // One row per lesson, video, PDF or file a student opened (the same item at most once an hour).
        Schema::create('content_access', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('sign_in_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('course_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('lesson_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('media_id')->nullable()->constrained('media')->nullOnDelete();
            $table->string('kind', 20); // lesson | video | pdf | download | limit
            $table->string('ip', 45)->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['user_id', 'created_at']);
            $table->index(['kind', 'created_at']);
        });

        // Accounts to check: a rule noticed something unusual. The office reviews each one.
        Schema::create('security_flags', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('rule', 30);
            $table->json('details')->nullable();
            $table->string('status', 12)->default('open'); // open | dismissed | resolved
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->string('note', 500)->nullable();
            $table->timestamps();

            $table->index(['status', 'created_at']);
            $table->index(['user_id', 'rule', 'status']);
        });

        // A PDF stamped for one student, kept so the next open is instant.
        Schema::create('stamped_files', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('media_id')->constrained('media')->cascadeOnDelete();
            $table->string('disk', 30);
            $table->string('path');
            $table->unsignedBigInteger('size')->default(0);
            $table->timestamps();

            $table->unique(['user_id', 'media_id']);
        });

        // Office staff review "Accounts to check" (the seeder only gives new permissions to new roles).
        $permission = Permission::findOrCreate('security.review', 'web');
        Role::query()->where('name', 'staff')->where('guard_name', 'web')->first()?->givePermissionTo($permission);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        Schema::table('users', function (Blueprint $table) {
            // Short code printed in watermarks and PDF stamps; the office looks it up (S5).
            $table->string('ref_code', 10)->nullable()->unique();
            // Set when the office (or an automatic flag) stops this account from opening content.
            $table->timestamp('content_frozen_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn(['ref_code', 'content_frozen_at']));
        Schema::dropIfExists('stamped_files');
        Schema::dropIfExists('security_flags');
        Schema::dropIfExists('content_access');
    }
};
