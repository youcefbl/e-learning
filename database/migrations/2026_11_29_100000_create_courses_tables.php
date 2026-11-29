<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Files in object storage (videos, PDFs, images, resources). Uploaded straight to S3
        // with a signed URL, then confirmed; the row records where and what.
        Schema::create('media', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('owner_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('disk', 20);
            $table->string('path');
            $table->string('original_name');
            $table->string('mime', 120);
            $table->unsignedBigInteger('size')->default(0);
            $table->string('kind', 10); // video | pdf | image | file
            $table->string('status', 10)->default('pending'); // pending | ready | failed
            $table->jsonb('meta')->nullable(); // duration, width, height
            $table->timestamps();

            $table->index(['owner_id', 'status']);
        });

        Schema::create('courses', function (Blueprint $table) {
            $table->id();
            $table->string('slug', 120)->unique();
            $table->jsonb('title');            // {ar, fr, en}
            $table->jsonb('summary')->nullable();
            $table->jsonb('description')->nullable();
            $table->jsonb('outcomes')->nullable(); // {ar: [..], fr: [..]}
            $table->string('level', 20)->default('beginner');
            $table->string('language', 5)->default('ar');
            $table->string('status', 20)->default('draft'); // draft | review | published | archived
            $table->foreignId('owner_id')->constrained('users');
            $table->foreignId('cover_media_id')->nullable()->constrained('media')->nullOnDelete();
            $table->unsignedInteger('duration_seconds')->default(0); // sum of lessons, cached
            $table->unsignedSmallInteger('lessons_count')->default(0);
            $table->text('review_note')->nullable();
            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('published_at')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['status', 'published_at']);
            $table->index(['level', 'language']);
        });

        Schema::create('course_teacher', function (Blueprint $table) {
            $table->foreignId('course_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->primary(['course_id', 'user_id']);
        });

        Schema::create('modules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('course_id')->constrained()->cascadeOnDelete();
            $table->string('title');
            $table->unsignedSmallInteger('sort')->default(0);
            $table->timestamps();

            $table->index(['course_id', 'sort']);
        });

        Schema::create('lessons', function (Blueprint $table) {
            $table->id();
            $table->foreignId('course_id')->constrained()->cascadeOnDelete();
            $table->foreignId('module_id')->constrained()->cascadeOnDelete();
            $table->string('title');
            $table->string('type', 10)->default('text'); // text | video | pdf | mixed
            $table->longText('body')->nullable();          // sanitised HTML
            $table->foreignId('video_media_id')->nullable()->constrained('media')->nullOnDelete();
            $table->foreignId('pdf_media_id')->nullable()->constrained('media')->nullOnDelete();
            $table->text('transcript')->nullable();         // accessibility for video lessons
            $table->unsignedInteger('duration_seconds')->default(0);
            $table->boolean('is_preview')->default(false);  // visible without enrollment
            $table->unsignedSmallInteger('sort')->default(0);
            $table->timestamps();

            $table->index(['module_id', 'sort']);
            $table->index(['course_id', 'sort']);
        });

        Schema::create('lesson_resources', function (Blueprint $table) {
            $table->id();
            $table->foreignId('lesson_id')->constrained()->cascadeOnDelete();
            $table->foreignId('media_id')->constrained('media')->cascadeOnDelete();
            $table->string('title');
            $table->unsignedSmallInteger('sort')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['lesson_resources', 'lessons', 'modules', 'course_teacher', 'courses', 'media'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
