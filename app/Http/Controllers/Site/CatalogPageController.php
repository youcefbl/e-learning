<?php

namespace App\Http\Controllers\Site;

use App\Enums\CourseLevel;
use App\Http\Controllers\Controller;
use App\Models\Course;
use App\Models\Plan;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Server-rendered catalog and course pages, for search engines and link previews. */
class CatalogPageController extends Controller
{
    public function index(Request $request): View
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'level' => ['nullable', 'string'],
            'language' => ['nullable', 'string'],
            'teacher' => ['nullable', 'integer'],
        ]);

        $courses = Course::query()
            ->published()
            ->with(['owner', 'cover'])
            ->when($filters['q'] ?? null, function ($q, $term) {
                $like = '%'.str_replace(['%', '_'], ['\%', '\_'], $term).'%';
                $q->where(fn ($q) => $q->whereRaw('title::text ILIKE ?', [$like])->orWhereRaw('summary::text ILIKE ?', [$like]));
            })
            ->when(CourseLevel::tryFrom($filters['level'] ?? ''), fn ($q, $v) => $q->where('level', $v))
            ->when(array_key_exists($filters['language'] ?? '', config('taalim.locales')) ? $filters['language'] : null, fn ($q, $v) => $q->where('language', $v))
            ->when($filters['teacher'] ?? null, fn ($q, $v) => $q->where('owner_id', $v))
            ->orderByDesc('published_at')
            ->paginate(12)
            ->withQueryString();

        $teachers = User::query()->whereIn('id', Course::query()->published()->select('owner_id'))->orderBy('name')->get(['id', 'name']);

        return view('public.courses.index', compact('courses', 'filters', 'teachers'));
    }

    public function show(string $slug): View
    {
        $course = Course::query()->published()->where('slug', $slug)
            ->with(['owner', 'cover', 'teachers', 'modules.lessons'])
            ->firstOrFail();

        return view('public.courses.show', compact('course'));
    }

    /** Plans, prices in DZD, what each includes, and how to pay at the office. */
    public function plans(): View
    {
        $plans = Plan::query()->where('is_active', true)->orderBy('sort')->orderBy('price')
            ->with(['courses' => fn ($q) => $q->published()->select('courses.id', 'slug', 'title', 'language')])->get();

        return view('public.plans', [
            'plans' => $plans,
            'instructions' => setting('subscriptions.payment_instructions'),
            'courseCount' => Course::query()->published()->count(),
        ]);
    }
}
