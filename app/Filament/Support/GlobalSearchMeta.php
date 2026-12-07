<?php

declare(strict_types=1);

namespace App\Filament\Support;

use App\Models\Article;
use App\Models\News;
use App\Models\Promotion;
use App\Models\SiteTheme;
use Filament\Resources\Resource;
use Illuminate\Database\Eloquent\Model;

/**
 * Shared metadata, status formatting, and role-safe URL helpers for Filament Global Search (Ctrl K).
 */
final class GlobalSearchMeta
{
    public const RESULTS_LIMIT = 5;

    /**
     * @param  list<string>  $requiredFields
     * @param  list<string>  $optionalFields
     * @return array<string, string>
     */
    public static function contentDetails(
        Model $record,
        string $statusLabel,
        array $requiredFields,
        array $optionalFields = [],
    ): array {
        return [
            __('Status') => $statusLabel,
            __('Bahasa') => self::languageCompletenessLabel($record, $requiredFields, $optionalFields),
        ];
    }

    /**
     * @param  list<string>  $requiredFields
     * @param  list<string>  $optionalFields
     */
    public static function languageCompletenessLabel(
        Model $record,
        array $requiredFields,
        array $optionalFields = [],
    ): string {
        $status = BilingualTableColumns::evaluateContentTranslations($record, $requiredFields, $optionalFields);

        return match ($status['state']) {
            'complete' => __('ID · EN'),
            'partial' => __('ID · EN (Parsial)'),
            default => __('ID / EN Kurang'),
        };
    }

    public static function schedulableStatusLabel(News|Article $record): string
    {
        return match ($record->publicationState()) {
            'scheduled' => __('Terjadwal'),
            'published' => __('Dipublikasikan'),
            default => __('Draf'),
        };
    }

    public static function publicationFlagLabel(bool $isPublished): string
    {
        return $isPublished ? __('Dipublikasikan') : __('Draf');
    }

    public static function activeFlagLabel(bool $isActive): string
    {
        return $isActive ? __('Aktif') : __('Nonaktif');
    }

    public static function promotionStatusLabel(Promotion $record): string
    {
        if (! (bool) $record->is_active) {
            return __('Nonaktif');
        }

        $today = Promotion::today();

        if ($record->start_date !== null && $record->start_date->toDateString() > $today) {
            return __('Akan Datang');
        }

        if ($record->end_date !== null && $record->end_date->toDateString() < $today) {
            return __('Berakhir');
        }

        return __('Aktif');
    }

    public static function siteThemeStatusLabel(SiteTheme $record): string
    {
        return match ($record->publicationState()) {
            'published' => __('Aktif'),
            'scheduled' => __('Terjadwal'),
            'ended' => __('Berakhir'),
            default => __('Draf'),
        };
    }

    /**
     * Resolves a policy-safe destination URL for a Global Search hit so read-only roles never hit 403.
     *
     * @param  class-string<resource>  $resourceClass
     */
    public static function safeResourceUrl(string $resourceClass, Model $record): string
    {
        if ($resourceClass::hasPage('view') && $resourceClass::canView($record)) {
            return $resourceClass::getUrl('view', ['record' => $record]);
        }

        if ($resourceClass::hasPage('edit') && $resourceClass::canEdit($record)) {
            return $resourceClass::getUrl('edit', ['record' => $record]);
        }

        return $resourceClass::getUrl('index');
    }
}
