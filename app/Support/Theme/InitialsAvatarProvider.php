<?php

declare(strict_types=1);

namespace App\Support\Theme;

use Filament\AvatarProviders\Contracts\AvatarProvider;
use Filament\Facades\Filament;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;

/**
 * Generates an inline SVG monogram avatar locally so the panel never relies on third-party
 * avatar requests in offline hospital networks or automated test runs.
 */
final class InitialsAvatarProvider implements AvatarProvider
{
    public function get(Model|Authenticatable $record): string
    {
        $name = trim(Filament::getNameForDefaultAvatar($record));
        $segments = array_values(array_filter(
            preg_split('/\s+/u', $name) ?: [],
            static fn (string $part): bool => $part !== '',
        ));

        $initials = '';
        foreach (array_slice($segments, 0, 2) as $segment) {
            $clean = (string) preg_replace('/^[^\p{L}\p{N}]+/u', '', $segment);
            if ($clean !== '') {
                $initials .= mb_strtoupper(mb_substr($clean, 0, 1));
            }
        }

        if ($initials === '') {
            $initials = 'RS';
        }

        $safeInitials = htmlspecialchars($initials, ENT_XML1 | ENT_QUOTES, 'UTF-8');

        $svg = <<<SVG
<svg xmlns="http://www.w3.org/2000/svg" width="64" height="64" viewBox="0 0 64 64" role="img" aria-label="{$safeInitials}">
  <rect width="64" height="64" rx="32" fill="#1E2A3F"/>
  <rect x="1.5" y="1.5" width="61" height="61" rx="30.5" fill="none" stroke="#26344D" stroke-width="3"/>
  <text x="50%" y="52%" dominant-baseline="middle" text-anchor="middle" fill="#E8EEF7" font-family="'Plus Jakarta Sans', ui-sans-serif, system-ui, sans-serif" font-size="24" font-weight="700" letter-spacing="0.02em">{$safeInitials}</text>
</svg>
SVG;

        return 'data:image/svg+xml;base64,'.base64_encode($svg);
    }
}
