<?php

declare(strict_types=1);

namespace App\Filament\Support;

use Closure;
use Illuminate\Support\HtmlString;

/**
 * Helper reusable untuk tombol ikon info aksesibel (hover dengan jeda tutup 3 detik,
 * sentuh 44px, keyboard, dan screen reader) tanpa roundtrip server.
 */
final class FieldInfoHint
{
    private static int $sequence = 0;

    /**
     * @param  Closure(): string|string  $text
     * @param  Closure(): string|string  $label
     * @return Closure(): HtmlString
     */
    public static function make(Closure|string $text, Closure|string $label): Closure
    {
        return static function () use ($text, $label): HtmlString {
            $resolvedText = $text instanceof Closure ? $text() : $text;
            $resolvedLabel = $label instanceof Closure ? $label() : $label;
            $ssrId = 'rse-field-hint-'.substr(md5($resolvedLabel.'|'.$resolvedText), 0, 8).'-'.(++self::$sequence);

            return new HtmlString(trim(view('filament.components.field-info-hint', [
                'text' => $resolvedText,
                'label' => $resolvedLabel,
                'ssrId' => $ssrId,
            ])->render()));
        };
    }
}
