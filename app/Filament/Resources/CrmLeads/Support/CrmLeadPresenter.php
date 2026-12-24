<?php

declare(strict_types=1);

namespace App\Filament\Resources\CrmLeads\Support;

use App\Enums\CrmLeadStatus;
use App\Models\CrmLead;
use App\Models\LeadActivity;
use Illuminate\Support\Carbon;

/**
 * Helper presentasi halaman detail Prospek Pasien (inisial avatar, tahap stepper 5-status,
 * judul kronologis aktivitas, dan pengelompokan kolom atribusi terisi vs kosong).
 */
class CrmLeadPresenter
{
    public static function initials(CrmLead $lead): string
    {
        $clean = trim(preg_replace('/\s+/', ' ', (string) $lead->full_name) ?? '');
        if ($clean === '') {
            return 'LP';
        }

        $parts = array_values(array_filter(explode(' ', $clean), static fn (string $part): bool => $part !== ''));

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

        $locale = app()->getLocale() === 'en' ? 'en' : 'id';

        return $timestamp->copy()->locale($locale)->translatedFormat($format);
    }

    /**
     * @return list<array{
     *     key: string,
     *     label: string,
     *     state: 'completed'|'active'|'upcoming',
     *     timestamp_label: string,
     *     has_timestamp: bool
     * }>
     */
    public static function stepperStages(CrmLead $lead): array
    {
        $current = $lead->statusEnum();
        $activeOrder = $current->stageOrder();

        $definitions = [
            [
                'status' => CrmLeadStatus::New,
                'timestamp' => $lead->submitted_at ?? $lead->created_at,
                'pending' => '-',
                'skipped' => '-',
            ],
            [
                'status' => CrmLeadStatus::Contacted,
                'timestamp' => $lead->contacted_at,
                'pending' => __('Belum dihubungi'),
                'skipped' => __('Dilewati'),
            ],
            [
                'status' => CrmLeadStatus::Qualified,
                'timestamp' => $lead->qualified_at,
                'pending' => __('Belum dikualifikasi'),
                'skipped' => __('Dilewati'),
            ],
            [
                'status' => CrmLeadStatus::Converted,
                'timestamp' => $lead->converted_at,
                'pending' => __('Belum terkonversi'),
                'skipped' => __('Tidak terkonversi'),
            ],
            [
                'status' => CrmLeadStatus::Closed,
                'timestamp' => $lead->closed_at,
                'pending' => __('Belum ditutup'),
                'skipped' => __('Belum ditutup'),
            ],
        ];

        $stages = [];

        foreach ($definitions as $def) {
            /** @var CrmLeadStatus $status */
            $status = $def['status'];
            $order = $status->stageOrder();
            $state = match (true) {
                $order === $activeOrder => 'active',
                $order < $activeOrder => 'completed',
                default => 'upcoming',
            };

            $formattedTime = self::formatDateTime($def['timestamp'], 'd M, H:i');
            $hasTimestamp = $formattedTime !== null;

            $timestampLabel = $hasTimestamp
                ? $formattedTime
                : ($state === 'completed' ? $def['skipped'] : $def['pending']);

            $stages[] = [
                'key' => $status->value,
                'label' => $status->pipelineStageLabel(),
                'state' => $state,
                'timestamp_label' => $timestampLabel,
                'has_timestamp' => $hasTimestamp,
            ];
        }

        return $stages;
    }

    public static function activityTitle(LeadActivity $activity): string
    {
        return match ($activity->type) {
            LeadActivity::TYPE_RECEIVED => __('Prospek masuk dari situs web'),
            LeadActivity::TYPE_STATUS_CHANGED => match ($activity->to_status) {
                CrmLeadStatus::Contacted->value => __('Dihubungi'),
                CrmLeadStatus::Qualified->value => __('Kualifikasi'),
                CrmLeadStatus::Converted->value => __('Dikonversi'),
                CrmLeadStatus::Closed->value => __('Ditutup'),
                CrmLeadStatus::New->value => __('Dikembalikan ke Masuk'),
                default => __('Status pipeline diperbarui'),
            },
            LeadActivity::TYPE_NOTE_UPDATED => __('Catatan tindak lanjut diperbarui'),
            LeadActivity::TYPE_PIC_ASSIGNED => __('PIC Marketing diperbarui'),
            default => __('Aktivitas pipeline'),
        };
    }

    /**
     * @return array{
     *     filled: list<array{label: string, value: string}>,
     *     empty: list<array{label: string, value: string}>
     * }
     */
    public static function attributionFields(CrmLead $lead): array
    {
        $candidates = [
            [
                'label' => __('Judul Konten Sumber'),
                'value' => filled($lead->source_title_snapshot) ? trim((string) $lead->source_title_snapshot) : null,
            ],
            [
                'label' => __('Topik Prospek'),
                'value' => $lead->leadTopic?->displayLabel(),
            ],
            [
                'label' => __('Sumber Kampanye'),
                'value' => filled($lead->utm_source) ? trim((string) $lead->utm_source) : null,
            ],
            [
                'label' => __('Nama Kampanye'),
                'value' => filled($lead->utm_campaign) ? trim((string) $lead->utm_campaign) : null,
            ],
        ];

        $filled = [];
        $empty = [];

        foreach ($candidates as $item) {
            if ($item['value'] !== null && $item['value'] !== '') {
                $filled[] = [
                    'label' => $item['label'],
                    'value' => $item['value'],
                ];
            } else {
                $empty[] = [
                    'label' => $item['label'],
                    'value' => '-',
                ];
            }
        }

        return [
            'filled' => $filled,
            'empty' => $empty,
        ];
    }
}
