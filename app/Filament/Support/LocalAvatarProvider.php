<?php

namespace App\Filament\Support;

use Filament\AvatarProviders\Contracts\AvatarProvider;
use Filament\Facades\Filament;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;

/**
 * Initials drawn as an inline SVG. Replaces Filament's default, which loads
 * ui-avatars.com and sends the staff member's name to a third party.
 */
class LocalAvatarProvider implements AvatarProvider
{
    public function get(Model|Authenticatable $record): string
    {
        $initials = collect(preg_split('/\s+/u', trim((string) Filament::getNameForDefaultAvatar($record))))
            ->map(fn (string $part) => mb_strtoupper(mb_substr(preg_replace('/^[^\p{L}\p{N}]+/u', '', $part), 0, 1)))
            ->filter()->take(2)->implode('');

        $svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 64 64"><rect width="64" height="64" fill="#0d6e6e"/>'
            .'<text x="50%" y="50%" dy=".35em" text-anchor="middle" font-family="IBM Plex Sans Arabic, sans-serif" font-size="26" font-weight="700" fill="#ffffff">'
            .htmlspecialchars($initials ?: '?', ENT_XML1).'</text></svg>';

        return 'data:image/svg+xml;base64,'.base64_encode($svg);
    }
}
