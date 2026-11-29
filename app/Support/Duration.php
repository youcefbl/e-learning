<?php

namespace App\Support;

class Duration
{
    /** "2 h 15 min", "45 min" in the current language. */
    public static function human(int $seconds): string
    {
        $minutes = (int) round($seconds / 60);
        $h = intdiv($minutes, 60);
        $m = $minutes % 60;

        return trim(($h ? __(':h h', ['h' => $h]).' ' : '').($m || ! $h ? __(':m min', ['m' => $m]) : ''));
    }
}
