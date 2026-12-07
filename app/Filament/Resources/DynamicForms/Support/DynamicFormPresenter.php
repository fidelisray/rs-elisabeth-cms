<?php

declare(strict_types=1);

namespace App\Filament\Resources\DynamicForms\Support;

use App\Enums\DynamicFormFieldType;
use App\Enums\DynamicFormMode;
use App\Enums\DynamicFormStatus;
use App\Models\DynamicForm;
use App\Services\DynamicForm\DynamicFormShareService;
use App\Services\DynamicForm\DynamicFormVersionService;
use Illuminate\Support\Carbon;

/**
 * Helper presentasi halaman detail Definisi Formulir Kustom (inisial judul, status ketersediaan,
 * kuota respons, URL publik, dan ringkasan struktur pertanyaan versi aktif/terbaru).
 */
class DynamicFormPresenter
{
    public static function initials(DynamicForm $form): string
    {
        $title = trim(preg_replace('/\s+/', ' ', (string) $form->title) ?? '');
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

    public static function statusColor(DynamicFormStatus|string|null $status): string
    {
        $resolved = $status instanceof DynamicFormStatus ? $status : DynamicFormStatus::tryFrom((string) $status);

        return match ($resolved) {
            DynamicFormStatus::Published => 'success',
            DynamicFormStatus::Closed => 'danger',
            default => 'gray',
        };
    }

    public static function modeColor(DynamicFormMode|string|null $mode): string
    {
        $resolved = $mode instanceof DynamicFormMode ? $mode : DynamicFormMode::tryFrom((string) $mode);

        return $resolved === DynamicFormMode::Feedback ? 'primary' : 'info';
    }

    public static function relativePath(DynamicForm $form): string
    {
        return app(DynamicFormShareService::class)->relativeWebPath($form);
    }

    public static function copyableUrl(DynamicForm $form): string
    {
        $service = app(DynamicFormShareService::class);

        return $service->publicUrl($form) ?? $service->relativeWebPath($form);
    }

    /**
     * @return array{
     *     is_accepting: bool,
     *     label: string,
     *     color: string,
     *     submitted_count: int,
     *     max_responses: ?int,
     *     remaining_quota: ?int,
     *     quota_percent: ?int,
     *     starts_at_label: string,
     *     ends_at_label: string
     * }
     */
    public static function availabilityMeta(DynamicForm $form): array
    {
        $preloadedCount = $form->getAttribute('submissions_count');
        $availability = $form->evaluateAvailability(is_numeric($preloadedCount) ? (int) $preloadedCount : null);

        $isAccepting = (bool) $availability['is_accepting_responses'];
        $reason = $availability['closed_reason'];

        [$label, $color] = match (true) {
            $isAccepting => [__('Menerima Respons'), 'success'],
            $reason === 'not_published' => [__('Belum Dipublikasikan'), 'gray'],
            $reason === 'not_started' => [__('Belum Dimulai'), 'warning'],
            $reason === 'ended' => [__('Periode Berakhir'), 'danger'],
            $reason === 'quota_full' => [__('Kuota Penuh'), 'danger'],
            default => [__('Ditutup'), 'danger'],
        };

        $submittedCount = (int) $availability['submitted_count'];
        $maxResponses = $form->max_responses;
        $quotaPercent = ($maxResponses !== null && $maxResponses > 0)
            ? (int) round(min(100, ($submittedCount / $maxResponses) * 100))
            : null;

        return [
            'is_accepting' => $isAccepting,
            'label' => $label,
            'color' => $color,
            'submitted_count' => $submittedCount,
            'max_responses' => $maxResponses,
            'remaining_quota' => $availability['remaining_quota'],
            'quota_percent' => $quotaPercent,
            'starts_at_label' => self::formatDateTime($form->starts_at) ?? __('Langsung aktif'),
            'ends_at_label' => self::formatDateTime($form->ends_at) ?? __('Tidak dibatasi'),
        ];
    }

    /**
     * @return array{
     *     version_number: ?int,
     *     is_draft_preview: bool,
     *     sections_count: int,
     *     total_input_fields: int,
     *     sections: list<array{
     *         number: int,
     *         title: string,
     *         input_count: int,
     *         fields: list<array{
     *             number: int,
     *             label: string,
     *             type_label: string,
     *             is_required: bool,
     *             is_input: bool
     *         }>
     *     }>
     * }
     */
    public static function structureOverview(DynamicForm $form): array
    {
        $publishedVersion = $form->publishedVersion;
        $version = $publishedVersion ?? $form->latestVersion();
        $isDraftPreview = $publishedVersion === null && $version !== null;

        if ($version === null) {
            return [
                'version_number' => null,
                'is_draft_preview' => false,
                'sections_count' => 0,
                'total_input_fields' => 0,
                'sections' => [],
            ];
        }

        $snapshot = is_array($version->schema_snapshot) && ! empty($version->schema_snapshot['sections'])
            ? $version->schema_snapshot
            : app(DynamicFormVersionService::class)->buildSchemaSnapshot($version);

        $sections = [];
        $totalInputFields = 0;
        $sectionNumber = 1;

        foreach ((array) ($snapshot['sections'] ?? []) as $section) {
            $fields = [];
            $fieldNumber = 1;
            $inputCount = 0;

            foreach ((array) ($section['fields'] ?? []) as $field) {
                $type = DynamicFormFieldType::tryFrom((string) ($field['type'] ?? ''));
                $isInput = $type ? $type->isInput() : true;
                if ($isInput) {
                    $inputCount++;
                    $totalInputFields++;
                }

                $fields[] = [
                    'number' => $fieldNumber,
                    'label' => (string) ($field['label'] ?? $field['field_key'] ?? '-'),
                    'type_label' => $type ? $type->label() : (string) ($field['type'] ?? '-'),
                    'is_required' => (bool) ($field['is_required'] ?? false),
                    'is_input' => $isInput,
                ];

                $fieldNumber++;
            }

            $sections[] = [
                'number' => $sectionNumber,
                'title' => (string) ($section['title'] ?? __('Bagian')),
                'input_count' => $inputCount,
                'fields' => $fields,
            ];

            $sectionNumber++;
        }

        return [
            'version_number' => $version->version_number,
            'is_draft_preview' => $isDraftPreview,
            'sections_count' => count($sections),
            'total_input_fields' => $totalInputFields,
            'sections' => $sections,
        ];
    }
}
