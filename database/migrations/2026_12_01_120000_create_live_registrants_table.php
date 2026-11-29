<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Security plan S4: each student's own meeting link (Zoom registrant), so a link passed on
 * WhatsApp names the student it was given to and works on one device at a time.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('live_registrants', function (Blueprint $table) {
            $table->id();
            $table->foreignId('live_class_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            // The meeting the link belongs to: a meeting created again needs new links.
            $table->string('provider_meeting_id');
            $table->string('provider_registrant_id')->nullable();
            $table->text('join_url'); // encrypted
            $table->timestamps();

            $table->unique(['live_class_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('live_registrants');
    }
};
