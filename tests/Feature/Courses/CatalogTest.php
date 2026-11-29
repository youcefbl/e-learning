<?php

use App\Services\Settings\Settings;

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

it('shows the plans, their price in DZD, what they include and how to pay', function () {
    $course = publish(makeCourse(userWithRole('teacher'), ['title' => ['fr' => 'Maths 4AM', 'ar' => 'رياضيات']]));
    $selected = plan(['name' => ['fr' => 'Trimestre maths', 'ar' => 'فصل'], 'price' => 6500, 'duration_months' => 3, 'scope' => 'selected']);
    $selected->courses()->attach($course->id);
    plan(['name' => ['fr' => 'Mensuel tout', 'ar' => 'شهري'], 'price' => 2500]);
    plan(['name' => ['fr' => 'Ancienne', 'ar' => 'قديم'], 'is_active' => false]);
    app(Settings::class)->set(['subscriptions.payment_instructions' => "Secrétariat, 12 rue Didouche\nDu dimanche au jeudi, 9h–16h"]);

    $this->get('/plans?lang=fr')->assertOk()
        ->assertSee('Trimestre maths')->assertSee('6 500 DA')->assertSee('Maths 4AM')
        ->assertSee('Mensuel tout')->assertDontSee('Ancienne')
        ->assertSee('12 rue Didouche');
    $this->actingAs(userWithRole('student'), 'sanctum')->getJson('/api/v1/plans')->assertJsonPath('payment_instructions', "Secrétariat, 12 rue Didouche\nDu dimanche au jeudi, 9h–16h");
});
