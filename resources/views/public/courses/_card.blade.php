@php($title = $course->translate('title'))
<li class="group relative flex flex-col overflow-hidden rounded-lg border border-border bg-card transition-shadow hover:shadow-md">
    <div class="aspect-video bg-primary-soft">
        @if ($url = $course->coverUrl())
            <img src="{{ $url }}" alt="" loading="lazy" width="640" height="360" class="size-full object-cover">
        @else
            <div aria-hidden="true" class="grid size-full place-items-center text-3xl font-semibold text-primary">{{ mb_substr($title, 0, 1) }}</div>
        @endif
    </div>
    <div class="flex flex-1 flex-col gap-2 p-4">
        <div class="flex flex-wrap gap-2 text-xs font-medium">
            <span class="rounded-full bg-primary-soft px-2.5 py-1 text-primary">{{ $course->level->getLabel() }}</span>
            <span class="rounded-full bg-muted px-2.5 py-1 text-muted-foreground">{{ config("taalim.locales.{$course->language}.name") }}</span>
        </div>
        <h3 class="line-clamp-2 text-lg font-semibold">
            <a href="{{ route('courses.show', $course->slug) }}" class="after:absolute after:inset-0 focus-visible:outline-none"><bdi>{{ $title }}</bdi></a>
        </h3>
        <p class="text-sm text-muted-foreground">{{ $course->owner->name }}</p>
        <p class="mt-auto text-sm text-muted-foreground">
            {{ trans_choice(':count lesson|:count lessons', $course->lessons_count, ['count' => $course->lessons_count]) }}
            @if ($course->duration_seconds) · {{ \App\Support\Duration::human($course->duration_seconds) }} @endif
        </p>
    </div>
</li>
