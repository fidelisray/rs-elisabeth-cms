<?php

declare(strict_types=1);

namespace App\Filament\Resources\Feedbacks\Support;

use App\Filament\Resources\Feedbacks\FeedbackResource;
use App\Models\Feedback;
use App\Models\FeedbackFollowup;
use Illuminate\Support\Carbon;

/**
 * Helper presentasi halaman detail Kritik & Saran (inisial pelapor, stepper 3 tahap,
 * format waktu terlokalisasi, dan judul kronologis riwayat tindak lanjut).
 */
class FeedbackPresenter
{
    public static function initials(Feedback $feedback): string
    {
        $clean = trim(preg_replace('/\s+/', ' ', (string) $feedback->reporter_name) ?? '');
        if ($clean === '') {
            return 'KS';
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

        $timezone = (string) config('app.timezone', 'Asia/Jakarta');
        $locale = app()->getLocale() === 'en' ? 'en' : 'id';

        return $timestamp->copy()->timezone($timezone)->locale($locale)->translatedFormat($format);
    }

    public static function formattedRelation(Feedback $feedback): string
    {
        $relation = trim((string) $feedback->relation_to_patient);
        $other = trim((string) $feedback->relation_other);

        if ($relation === '') {
            return $other !== '' ? $other : '-';
        }

        if ($other !== '') {
            return $relation.' ('.$other.')';
        }

        return $relation;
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
    public static function stepperStages(Feedback $feedback): array
    {
        $statusOrderMap = [
            'baru' => 0,
            'diproses' => 1,
            'selesai' => 2,
        ];

        $currentStatus = (string) $feedback->status;
        $activeOrder = $statusOrderMap[$currentStatus] ?? 0;

        $followups = $feedback->relationLoaded('followups')
            ? $feedback->followups
            : $feedback->followups()->get();

        $firstInProgress = $followups
            ->filter(static fn (FeedbackFollowup $entry): bool => $entry->status_to === 'diproses')
            ->sortBy('created_at')
            ->first();

        $latestResolved = $followups
            ->filter(static fn (FeedbackFollowup $entry): bool => $entry->status_to === 'selesai')
            ->sortByDesc('created_at')
            ->first();

        $definitions = [
            [
                'key' => 'baru',
                'label' => FeedbackResource::statusLabel('baru'),
                'order' => 0,
                'timestamp' => $feedback->submitted_at ?? $feedback->created_at,
                'pending' => '-',
                'skipped' => '-',
            ],
            [
                'key' => 'diproses',
                'label' => FeedbackResource::statusLabel('diproses'),
                'order' => 1,
                'timestamp' => $firstInProgress?->created_at,
                'pending' => __('Belum diproses'),
                'skipped' => __('Dilewati'),
            ],
            [
                'key' => 'selesai',
                'label' => FeedbackResource::statusLabel('selesai'),
                'order' => 2,
                'timestamp' => $feedback->resolved_at ?? $latestResolved?->created_at,
                'pending' => __('Belum selesai'),
                'skipped' => __('Belum selesai'),
            ],
        ];

        $stages = [];

        foreach ($definitions as $def) {
            $order = $def['order'];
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
                'key' => $def['key'],
                'label' => $def['label'],
                'state' => $state,
                'timestamp_label' => $timestampLabel,
                'has_timestamp' => $hasTimestamp,
            ];
        }

        return $stages;
    }

    public static function followupTitle(FeedbackFollowup $entry): string
    {
        if ($entry->status_from !== $entry->status_to) {
            return match ($entry->status_to) {
                'diproses' => __('Mulai diproses'),
                'selesai' => __('Keluhan diselesaikan'),
                'baru' => __('Dikembalikan ke Baru'),
                default => __('Status keluhan diperbarui'),
            };
        }

        if ($entry->priority_from !== $entry->priority_to) {
            return __('Prioritas diperbarui');
        }

        if ($entry->assigned_unit_from !== $entry->assigned_unit_to) {
            return __('Unit tujuan diperbarui');
        }

        if ($entry->sla_due_at_from?->format('Y-m-d H:i') !== $entry->sla_due_at_to?->format('Y-m-d H:i')) {
            return __('Target SLA diperbarui');
        }

        return __('Catatan tindak lanjut ditambahkan');
    }
}
