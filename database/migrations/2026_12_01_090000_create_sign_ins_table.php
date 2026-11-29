<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Every sign-in (website session or app token), kept after it ends: the device limit counts
 * devices over 30 days, and the office needs the history when an account is shared.
 * Replaces the `devices` table (app tokens only); push tokens move here.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sign_ins', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 10); // web | app
            $table->foreignId('personal_access_token_id')->nullable()->constrained()->nullOnDelete();
            // sha256 of the random id the app keeps on the device; a random value when none was sent.
            $table->string('device_key', 64);
            $table->string('name', 100)->nullable();
            $table->string('platform', 10)->default('web');
            $table->string('app_version', 20)->nullable();
            $table->string('push_token')->nullable();
            $table->string('locale', 5)->nullable();
            $table->string('ip', 45)->nullable();
            $table->string('user_agent', 255)->nullable();
            $table->boolean('remember')->default(false);
            $table->timestamp('last_seen_at')->nullable();
            $table->timestamp('ended_at')->nullable();
            $table->string('end_reason', 30)->nullable();
            $table->timestamps();

            $table->index(['user_id', 'ended_at']);
            $table->index(['user_id', 'device_key']);
            $table->index(['kind', 'ended_at', 'last_seen_at']);
        });

        Schema::table('users', function (Blueprint $table) {
            // Set by the office ("Reset device limit"): devices first used before it are not counted.
            $table->timestamp('devices_reset_at')->nullable();
        });

        Schema::dropIfExists('devices');
    }

    public function down(): void
    {
        Schema::create('devices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('personal_access_token_id')->nullable()->constrained()->nullOnDelete();
            $table->string('name', 100);
            $table->string('platform', 10);
            $table->string('app_version', 20)->nullable();
            $table->string('push_token')->nullable();
            $table->string('locale', 5)->nullable();
            $table->timestamp('last_used_at')->nullable();
            $table->timestamps();
        });
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('devices_reset_at'));
        Schema::dropIfExists('sign_ins');
    }
};
