<?php

declare(strict_types=1);

namespace App\Services\Export;

use App\Exceptions\ExportAbortedException;
use App\Models\AuditLog;
use App\Models\CrmLead;
use App\Models\User;
use Generator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Ekspor teraudit CSV UTF-8 BOM & XLSX OpenSpout untuk CRM Leads (FR-14).
 * Header selalu baku Bahasa Indonesia; mendukung Mode Anonim (sembunyikan nama/telepon/email).
 */
class CrmLeadExportService
{
    public function __construct(
        private readonly SpreadsheetExportWriter $writer,
    ) {}

    /**
     * @param  Builder<CrmLead>  $filteredQuery
     * @param  array<string, mixed>  $safeFilters
     *
     * @throws ExportAbortedException
     */
    public function export(
        Builder $filteredQuery,
        User $actor,
        string $format = 'xlsx',
        bool $anonymized = false,
        array $safeFilters = [],
    ): BinaryFileResponse|StreamedResponse {
        Gate::forUser($actor)->authorize('export', CrmLead::class);

        $normalizedFormat = $format === 'csv' ? 'csv' : 'xlsx';
        $count = (clone $filteredQuery)->count();

        $this->writer->enforceGuards($actor->id, $count);

        $headers = $this->headers($anonymized);
        $timezone = (string) config('app.timezone', 'Asia/Jakarta');

        $orderedQuery = (clone $filteredQuery)
            ->with(['assignedUser:id,name,email', 'leadTopic:id,name,slug'])
            ->reorder()
            ->orderByDesc('submitted_at')
            ->orderByDesc('id');

        $rowGenerator = function () use ($orderedQuery, $anonymized, $timezone): Generator {
            /** @var CrmLead $lead */
            foreach ($orderedQuery->lazy(500) as $lead) {
                yield $this->mapRow($lead, $anonymized, $timezone);
            }
        };

        AuditLog::record('report.exported', null, [
            'module' => 'crm_leads',
            'format' => $normalizedFormat,
            'row_count' => $count,
            'filters' => $safeFilters,
            'anonymized' => $anonymized,
        ]);

        $prefix = $anonymized ? 'prospek-pasien-anonim' : 'prospek-pasien';
        $filename = $prefix.'-'.now($timezone)->format('Ymd-His').'.'.$normalizedFormat;

        if ($normalizedFormat === 'csv') {
            return $this->writer->streamCsv($filename, $headers, $rowGenerator());
        }

        return $this->writer->downloadXlsx($filename, [
            [
                'name' => 'Prospek Pasien',
                'headers' => $headers,
                'rows' => $rowGenerator(),
            ],
        ]);
    }

    /**
     * @return list<string>
     */
    public function headers(bool $anonymized): array
    {
        $headers = [
            'Kode Prospek',
            'Waktu Masuk',
            'Status Pipeline',
        ];

        if (! $anonymized) {
            $headers[] = 'Nama Prospek';
            $headers[] = 'Nomor Telepon';
            $headers[] = 'Email';
        }

        $headers[] = 'Sumber Konten';
        $headers[] = 'Judul Sumber';
        $headers[] = 'Topik Prospek';
        $headers[] = 'UTM Source';
        $headers[] = 'UTM Campaign';
        $headers[] = 'Kanal';
        $headers[] = 'Pesan Permintaan';
        $headers[] = 'PIC Marketing';
        $headers[] = 'Waktu Dihubungi';
        $headers[] = 'Waktu Terkonversi';
        $headers[] = 'Waktu Ditutup';
        $headers[] = 'Catatan Tindak Lanjut';

        return $headers;
    }

    /**
     * @return list<mixed>
     */
    private function mapRow(CrmLead $lead, bool $anonymized, string $timezone): array
    {
        $fmt = static fn ($dt): string => $dt ? $dt->copy()->timezone($timezone)->format('Y-m-d H:i:s') : '';

        $row = [
            $lead->lead_code,
            $fmt($lead->submitted_at),
            $lead->statusEnum()->bakuLabel(),
        ];

        if (! $anonymized) {
            $row[] = $lead->full_name;
            $row[] = $lead->phone_number;
            $row[] = (string) ($lead->email ?? '');
        }

        $row[] = $lead->sourceTypeEnum()->bakuLabel();
        $row[] = (string) ($lead->source_title_snapshot ?? '');
        $row[] = (string) ($lead->leadTopic?->displayLabel('id') ?? '');
        $row[] = (string) ($lead->utm_source ?? '');
        $row[] = (string) ($lead->utm_campaign ?? '');
        $row[] = (string) ($lead->source_channel ?? '');
        $row[] = $lead->message;
        $row[] = (string) ($lead->assignedUser?->name ?? '');
        $row[] = $fmt($lead->contacted_at);
        $row[] = $fmt($lead->converted_at);
        $row[] = $fmt($lead->closed_at);
        $row[] = (string) ($lead->follow_up_note ?? '');

        return $row;
    }
}
