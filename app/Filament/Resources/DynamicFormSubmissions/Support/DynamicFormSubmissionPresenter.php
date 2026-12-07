<?php

declare(strict_types=1);

namespace App\Filament\Resources\DynamicFormSubmissions\Support;

use App\Enums\DynamicFormFieldType;
use App\Models\DynamicFormSubmission;
use Illuminate\Support\Carbon;

/**
 * Helper presentasi halaman detail Respons Formulir Kustom (inisial formulir,
 * ringkasan kelengkapan jawaban, dan metadata visual rating/skala linier).
 */
class DynamicFormSubmissionPresenter
{
    public static function initials(DynamicFormSubmission $submission): string
    {
        $title = trim(preg_replace('/\s+/', ' ', (string) ($submission->form?->title ?? '')) ?? '');
        if ($title === '') {
            return 'FK';
        }

        $parts = array_values(array_filter(explode(' ', $title), static fn (string $part): bool => $part !== ''));

        if (count($parts) >= 2) {
            $first = mb_substr($parts[0], 0, 1, 'UTF-8');
            $second = mb_substr($parts[1], 0, 1, 'UTF-8');

            return mb_strtoupper($first.$second, 'UTF-8');
        }

        return mb_strtoupper(mb_substr($parts[0], 0, 2, 'UTF-8'), 'UTF-8');
    }

    public static function formatDateTime(?Carbon $timestamp, string $format = 'd M Y, H:i'): ?string
    {
        if ($timestamp === null) {
            return null;
        }

        $timezone = (string) config('app.timezone', 'Asia/Jakarta');
        $locale = app()->getLocale() === 'en' ? 'en' : 'id';

        return $timestamp->copy()->timezone($timezone)->locale($locale)->translatedFormat($format);
    }

    /**
     * @param  array<string, mixed>  $field
     * @return array{
     *     value_label: string,
     *     min: int,
     *     max: int,
     *     percent: int,
     *     min_label: ?string,
     *     max_label: ?string
     * }|null
     */
    public static function ratingMeta(array $field, DynamicFormFieldType $type, mixed $rawValue): ?array
    {
        if (! in_array($type, [DynamicFormFieldType::Rating, DynamicFormFieldType::LinearScale], true)) {
            return null;
        }

        if (! is_numeric($rawValue)) {
            return null;
        }

        $options = (array) ($field['options'] ?? []);
        $numeric = (float) $rawValue;

        if ($type === DynamicFormFieldType::Rating) {
            $min = 1;
            $max = max(1, (int) ($options['max_stars'] ?? $options['max'] ?? 5));
        } else {
            $min = (int) ($options['min'] ?? 1);
            $max = max($min + 1, (int) ($options['max'] ?? 5));
        }

        $range = max(1, $max - $min);
        $percent = $type === DynamicFormFieldType::Rating
            ? (int) round(max(0, min(100, ($numeric / max(1, $max)) * 100)))
            : (int) round(max(0, min(100, (($numeric - $min) / $range) * 100)));

        $valueLabel = fmod($numeric, 1.0) === 0.0
            ? (string) ((int) $numeric)
            : number_format($numeric, 1, app()->getLocale() === 'en' ? '.' : ',', '');

        $minLabel = filled($options['min_label'] ?? null) ? trim((string) $options['min_label']) : null;
        $maxLabel = filled($options['max_label'] ?? null) ? trim((string) $options['max_label']) : null;

        return [
            'value_label' => $valueLabel,
            'min' => $min,
            'max' => $max,
            'percent' => $percent,
            'min_label' => $minLabel,
            'max_label' => $maxLabel,
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $renderedSections
     * @param  list<array<string, mixed>>  $orphanItems
     * @return array{
     *     total_fields: int,
     *     answered_fields: int,
     *     completion_percent: int,
     *     sections_count: int,
     *     attachments_count: int
     * }
     */
    public static function completionSummary(array $renderedSections, array $orphanItems): array
    {
        $totalFields = 0;
        $answeredFields = 0;
        $attachmentsCount = 0;

        foreach ($renderedSections as $section) {
            foreach ((array) ($section['items'] ?? []) as $item) {
                $totalFields++;
                if (! empty($item['is_answered'])) {
                    $answeredFields++;
                }
                if (! empty($item['files']) && is_array($item['files'])) {
                    $attachmentsCount += count($item['files']);
                }
            }
        }

        if ($orphanItems !== []) {
            $totalFields += count($orphanItems);
            $answeredFields += count($orphanItems);
        }

        $completionPercent = $totalFields > 0
            ? (int) round(($answeredFields / $totalFields) * 100)
            : 0;

        return [
            'total_fields' => $totalFields,
            'answered_fields' => $answeredFields,
            'completion_percent' => $completionPercent,
            'sections_count' => count($renderedSections),
            'attachments_count' => $attachmentsCount,
        ];
    }
}
