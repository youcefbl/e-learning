<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('settings', function (Blueprint $table) {
            $table->id();
            $table->string('key', 100)->unique();
            $table->jsonb('value')->nullable();
            $table->timestamps();
        });

        Schema::table('users', function (Blueprint $table) {
            $table->string('locale', 5)->default('ar')->after('password');
            $table->string('timezone', 64)->default('Africa/Algiers')->after('locale');
            $table->string('avatar_path')->nullable()->after('timezone');
            $table->string('phone', 30)->nullable()->after('avatar_path');
            $table->boolean('is_active')->default(true)->after('phone');
            $table->timestamp('last_login_at')->nullable();
            $table->timestamp('last_seen_at')->nullable();
            $table->softDeletes();
        });

        // Devices that signed in with a token (mobile apps), for push notifications later.
        Schema::create('devices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('personal_access_token_id')->nullable()->constrained()->nullOnDelete();
            $table->string('name', 100);
            $table->string('platform', 10); // ios | android | web
            $table->string('app_version', 20)->nullable();
            $table->string('push_token', 255)->nullable();
            $table->string('locale', 5)->nullable();
            $table->timestamp('last_used_at')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'platform']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('devices');
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn(['locale', 'timezone', 'avatar_path', 'phone', 'is_active', 'last_login_at', 'last_seen_at', 'deleted_at']));
        Schema::dropIfExists('settings');
    }
};
