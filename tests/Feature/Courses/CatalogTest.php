<?php

use App\Enums\CourseStatus;
use App\Models\Course;
use App\Models\User;

it('lists only published courses with totals', function () {
    $t = userWithRole('teacher');
    publish(makeCourse($t, ['title' => ['fr' => 'Algèbre']]));
    makeCourse($t, ['title' => ['fr' => 'Brouillon']]);

    $this->getJson('/api/v1/catalog/courses', ['Accept-Language' => 'fr'])
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.title', 'Algèbre')
        ->assertJsonPath('data.0.lessons_count', 2)
        ->assertJsonPath('data.0.duration_seconds', 1200)
        ->assertJsonStructure(['meta' => ['next_cursor']]);
});

it('falls back to the course language when a translation is missing', function () {
    publish(makeCourse(userWithRole('teacher'), ['title' => ['fr' => 'Seulement en français']]));

    $this->getJson('/api/v1/catalog/courses', ['Accept-Language' => 'ar'])->assertJsonPath('data.0.title', 'Seulement en français');
});

it('filters by level, language, teacher and search text', function () {
    $a = userWithRole('teacher');
    $b = userWithRole('teacher');
    publish(makeCourse($a, ['title' => ['fr' => 'Physique'], 'level' => 'advanced']));
    publish(makeCourse($b, ['title' => ['ar' => 'رياضيات'], 'language' => 'ar']));

    $this->getJson('/api/v1/catalog/courses?level=advanced')->assertJsonCount(1, 'data')->assertJsonPath('data.0.level', 'advanced');
    $this->getJson('/api/v1/catalog/courses?language=ar')->assertJsonCount(1, 'data');
    $this->getJson("/api/v1/catalog/courses?teacher={$b->id}")->assertJsonCount(1, 'data');
    $this->getJson('/api/v1/catalog/courses?q=phys')->assertJsonCount(1, 'data');
    $this->getJson('/api/v1/catalog/courses?q=%25')->assertJsonCount(0, 'data');
});

it('shows a published course with its syllabus, not a draft', function () {
    $t = userWithRole('teacher');
    $published = publish(makeCourse($t));
    $draft = makeCourse($t);

    $this->getJson("/api/v1/catalog/courses/{$published->slug}")
        ->assertOk()
        ->assertJsonPath('modules.0.lessons.0.is_preview', true)
        ->assertJsonMissingPath('modules.0.lessons.0.body');
    $this->getJson("/api/v1/catalog/courses/{$draft->slug}")->assertNotFound();
});

it('renders the public catalog and course pages for search engines', function () {
    $course = publish(makeCourse(userWithRole('teacher'), ['title' => ['fr' => 'Cours public']]));

    $this->get('/courses?lang=fr')->assertOk()->assertSee('Cours public');
    $this->get("/courses/{$course->slug}")->assertOk()
        ->assertSee('"@type":"Course"', false)
        ->assertSee('og:title', false);
    $this->get('/courses/unknown-course')->assertNotFound();
});

it('makes unique slugs', function () {
    $t = userWithRole('teacher');
    $a = makeCourse($t, ['title' => ['fr' => 'Même titre']]);
    $b = makeCourse($t, ['title' => ['fr' => 'Même titre']]);

    expect($a->slug)->toBe('meme-titre')->and($b->slug)->toBe('meme-titre-2');
});
