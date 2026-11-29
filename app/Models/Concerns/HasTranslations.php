<?php

namespace App\Models\Concerns;

/**
 * JSON columns holding {ar, fr, en}. translate('title') returns the current
 * language, then the course language, then the first non-empty value.
 */
trait HasTranslations
{
    public function translate(string $attribute, ?string $locale = null): ?string
    {
        $values = (array) ($this->getAttribute($attribute) ?? []);
        $locale ??= app()->getLocale();

        foreach (array_filter([$locale, $this->fallbackLocale(), config('app.fallback_locale')]) as $l) {
            if (filled($values[$l] ?? null)) {
                return $values[$l];
            }
        }

        return collect($values)->first(fn ($v) => filled($v));
    }

    protected function fallbackLocale(): ?string
    {
        return null;
    }
}
