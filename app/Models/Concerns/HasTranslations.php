<?php

namespace App\Models\Concerns;

/**
 * JSON columns holding {ar, fr, en}. translate('title') returns the current language, then the
 * course language, then French, English and Arabic in that order (content is mostly written in
 * French or Arabic; a reader of a Latin-script language gets French rather than Arabic), then any.
 * Interface strings follow app.fallback_locale instead; this order is for school content only.
 */
trait HasTranslations
{
    public function translate(string $attribute, ?string $locale = null): ?string
    {
        $values = (array) ($this->getAttribute($attribute) ?? []);
        $locale ??= app()->getLocale();

        foreach (array_unique(array_filter([$locale, $this->fallbackLocale(), 'fr', 'en', 'ar'])) as $l) {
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
