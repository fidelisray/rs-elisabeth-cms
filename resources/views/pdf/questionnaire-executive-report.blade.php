@extends('pdf.layouts.executive-report')

@section('content')
    <table class="rse-kpi-table">
        <tr>
            <td class="rse-kpi-card">
                <p class="rse-kpi-label">Total Responden</p>
                <p class="rse-kpi-value">{{ number_format((int) $kpi['total_responses']) }}</p>
                <p class="rse-kpi-note">Seluruh respons valid periode ini</p>
            </td>
            <td class="rse-kpi-card rse-kpi-card--teal">
                <p class="rse-kpi-label">Skor Positif Keseluruhan</p>
                <p class="rse-kpi-value">
                    {{ $kpi['overall_percent'] !== null ? $kpi['overall_percent'].'%' : '-' }}
                </p>
                <p class="rse-kpi-note">
                    @if ($kpi['target_percent'] !== null)
                        Target Mutu RS: {{ $kpi['target_percent'] }}%
                    @else
                        Dua skala jawaban tertinggi
                    @endif
                </p>
                @if (! empty($kpi['overall_average_label']))
                    <p class="rse-kpi-note">Rata-rata Likert: {{ $kpi['overall_average_label'] }} / 4,00</p>
                @endif
            </td>
            <td class="rse-kpi-card rse-kpi-card--teal">
                <p class="rse-kpi-label">Unit Skor Tertinggi</p>
                <p class="rse-kpi-value" style="font-size: 12pt;">
                    {{ $kpi['best_unit'] ? $kpi['best_unit']['label'] : '-' }}
                </p>
                <p class="rse-kpi-note">
                    @if ($kpi['best_unit'])
                        {{ $kpi['best_unit']['percent'] }}% (n={{ $kpi['best_unit']['count'] }})
                    @else
                        Belum ada data unit
                    @endif
                </p>
            </td>
            <td class="rse-kpi-card rse-kpi-card--amber">
                <p class="rse-kpi-label">Unit Perlu Perhatian</p>
                <p class="rse-kpi-value" style="font-size: 12pt;">
                    {{ $kpi['lowest_unit'] ? $kpi['lowest_unit']['label'] : '-' }}
                </p>
                <p class="rse-kpi-note">
                    @if ($kpi['lowest_unit'])
                        {{ $kpi['lowest_unit']['percent'] }}% (n={{ $kpi['lowest_unit']['count'] }})
                    @else
                        Belum ada data unit
                    @endif
                </p>
            </td>
        </tr>
    </table>

    <div class="rse-section">
        <h2 class="rse-section-title">1. Perbandingan Skor Positif &amp; Volume Responden per Unit Layanan</h2>
        <div class="rse-chart-box">
            <img src="{{ $unitChartSvg }}" alt="Grafik Perbandingan Skor Kepuasan per Unit">
        </div>
    </div>

    <div class="rse-section">
        <h2 class="rse-section-title">2. Tren Kepuasan Pasien ({{ $trendGranularityLabel }})</h2>
        <div class="rse-chart-box">
            <img src="{{ $trendChartSvg }}" alt="Grafik Tren Kepuasan Pasien">
        </div>
    </div>

    <div class="rse-section">
        <h2 class="rse-section-title">3. Profil Demografi Responden</h2>
        <table style="width: 100%; border-collapse: separate; border-spacing: 6px 0; margin: 0 -6px;">
            <tr>
                <td style="width: 33.3%; vertical-align: top;">
                    <table class="rse-data-table">
                        <thead>
                            <tr>
                                <th>Cara Bayar</th>
                                <th class="rse-num">n (%)</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($demographics['payment'] as $row)
                                <tr>
                                    <td>{{ $row['label'] }}</td>
                                    <td class="rse-num">{{ $row['count'] }} ({{ number_format((float) $row['percent'], 0) }}%)</td>
                                </tr>
                            @empty
                                <tr><td colspan="2" class="rse-muted">Belum ada data</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </td>
                <td style="width: 33.3%; vertical-align: top;">
                    <table class="rse-data-table">
                        <thead>
                            <tr>
                                <th>Kelompok Usia</th>
                                <th class="rse-num">n (%)</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($demographics['age'] as $row)
                                <tr>
                                    <td>{{ $row['label'] }}</td>
                                    <td class="rse-num">{{ $row['count'] }} ({{ number_format((float) $row['percent'], 0) }}%)</td>
                                </tr>
                            @empty
                                <tr><td colspan="2" class="rse-muted">Belum ada data</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </td>
                <td style="width: 33.3%; vertical-align: top;">
                    <table class="rse-data-table">
                        <thead>
                            <tr>
                                <th>Jenis Kelamin</th>
                                <th class="rse-num">n (%)</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($demographics['gender'] as $row)
                                <tr>
                                    <td>{{ $row['label'] }}</td>
                                    <td class="rse-num">{{ $row['count'] }} ({{ number_format((float) $row['percent'], 0) }}%)</td>
                                </tr>
                            @empty
                                <tr><td colspan="2" class="rse-muted">Belum ada data</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </td>
            </tr>
        </table>
    </div>

    <div class="rse-section--breakable">
        <h2 class="rse-section-title">4. Ringkasan Aspek Tertinggi &amp; Perlu Perhatian per Unit Layanan</h2>
        @forelse ($unitAspects as $unitItem)
            <div style="margin-bottom: 10px; page-break-inside: avoid;">
                <p style="font-size: 9pt; font-weight: bold; color: #0f172a; margin: 0 0 5px 0;">
                    {{ $unitItem['unit_label'] }} (Skor Positif: {{ $unitItem['percent'] }}%,
                    @if (! empty($unitItem['average_label']))
                        Rata-rata Likert: {{ $unitItem['average_label'] }} / 4,00,
                    @endif
                    n={{ $unitItem['count'] }})
                </p>
                <table style="width: 100%; border-collapse: separate; border-spacing: 6px 0; margin: 0 -6px;">
                    <tr>
                        <td style="width: 50%; vertical-align: top;">
                            <table class="rse-data-table">
                                <thead>
                                    <tr>
                                        <th>3 Aspek Tertinggi</th>
                                        <th class="rse-num">Positif</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach ($unitItem['breakdown']['highest'] as $aspect)
                                        <tr>
                                            <td>{{ $aspect['label'] }}</td>
                                            <td class="rse-num rse-badge-ok">{{ $aspect['percent'] }}%</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </td>
                        <td style="width: 50%; vertical-align: top;">
                            <table class="rse-data-table">
                                <thead>
                                    <tr>
                                        <th>3 Aspek Perlu Perhatian</th>
                                        <th class="rse-num">Positif</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach ($unitItem['breakdown']['lowest'] as $aspect)
                                        <tr>
                                            <td>{{ $aspect['label'] }}</td>
                                            <td class="rse-num rse-badge-warn">{{ $aspect['percent'] }}%</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </td>
                    </tr>
                </table>
            </div>
        @empty
            <p class="rse-muted">Belum ada rincian aspek pertanyaan untuk periode ini.</p>
        @endforelse
    </div>

    @foreach ($unitQuestionDetails ?? [] as $unitDetail)
        <div class="rse-unit-sheet">
            <h2 class="rse-section-title">
                @if ($loop->first)
                    5. Rincian Seluruh Butir Pertanyaan per Unit Layanan
                @else
                    5. Rincian Seluruh Butir Pertanyaan per Unit Layanan (Lanjutan)
                @endif
            </h2>

            <div class="rse-unit-banner">
                <p class="rse-unit-banner-title">{{ $unitDetail['label'] }} ({{ $unitDetail['question_count'] }} Butir Pertanyaan)</p>
                <p class="rse-unit-banner-meta">
                    Jumlah Responden: n={{ number_format((int) $unitDetail['count']) }}
                    | Skor Positif: {{ $unitDetail['percent'] !== null ? $unitDetail['percent'].'%' : '-' }}
                    | Rata-rata Likert: {{ ! empty($unitDetail['average_label']) ? $unitDetail['average_label'].' / 4,00' : '-' }}
                </p>
            </div>

            @if (! empty($unitDetail['is_empty']))
                <div class="rse-empty-unit-box">
                    <strong>Status Data Unit:</strong> Belum ada responden pada unit {{ $unitDetail['label'] }} untuk periode laporan ini (n = 0). Seluruh {{ $unitDetail['question_count'] }} butir pertanyaan belum memiliki distribusi skor.
                </div>
            @else
                <table class="rse-detail-table">
                    <thead>
                        <tr>
                            <th style="width: 4%; text-align: center;">No</th>
                            <th style="width: 44%;">Aspek / Pernyataan</th>
                            <th class="rse-score-cell" style="width: 9%;">Skor 1</th>
                            <th class="rse-score-cell" style="width: 9%;">Skor 2</th>
                            <th class="rse-score-cell" style="width: 9%;">Skor 3</th>
                            <th class="rse-score-cell" style="width: 9%;">Skor 4</th>
                            <th class="rse-score-cell" style="width: 8%;">Rata-rata</th>
                            <th class="rse-score-cell" style="width: 8%;">Positif</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($unitDetail['dimensions'] as $dimension)
                            <tr class="rse-dim-row">
                                <td colspan="8">{{ $dimension['label'] }}</td>
                            </tr>
                            @foreach ($dimension['questions'] as $qRow)
                                @php
                                    $toneClass = match ($qRow['tone']) {
                                        'ok' => 'rse-badge-ok',
                                        'warn' => 'rse-badge-warn',
                                        'danger' => 'rse-badge-danger',
                                        'neutral' => 'rse-badge-neutral',
                                        default => 'rse-muted',
                                    };
                                @endphp
                                <tr>
                                    <td style="text-align: center;">{{ $qRow['number'] }}</td>
                                    <td>{{ $qRow['label'] }}</td>
                                    @for ($s = 1; $s <= 4; $s++)
                                        <td class="rse-score-cell">
                                            {{ $qRow['counts'][$s]['count'] }}
                                            <span class="rse-score-pct">({{ $qRow['counts'][$s]['percent'] }}%)</span>
                                        </td>
                                    @endfor
                                    <td class="rse-score-cell {{ $toneClass }}">{{ $qRow['average_label'] }}</td>
                                    <td class="rse-score-cell {{ $toneClass }}">
                                        {{ $qRow['positive_percent'] !== null ? $qRow['positive_percent'].'%' : '-' }}
                                    </td>
                                </tr>
                            @endforeach
                        @endforeach
                        @php
                            $summary = $unitDetail['summary_row'];
                            $summaryTone = match ($summary['tone']) {
                                'ok' => 'rse-badge-ok',
                                'warn' => 'rse-badge-warn',
                                'danger' => 'rse-badge-danger',
                                'neutral' => 'rse-badge-neutral',
                                default => 'rse-muted',
                            };
                        @endphp
                        <tr class="rse-detail-summary-row">
                            <td colspan="2">Total / Rata-rata Unit ({{ number_format((int) $summary['total_answers']) }} jawaban ternilai)</td>
                            @for ($s = 1; $s <= 4; $s++)
                                <td class="rse-score-cell">
                                    {{ $summary['counts'][$s]['count'] }}
                                    <span class="rse-score-pct">({{ $summary['counts'][$s]['percent'] }}%)</span>
                                </td>
                            @endfor
                            <td class="rse-score-cell {{ $summaryTone }}">{{ $summary['average_label'] }}</td>
                            <td class="rse-score-cell {{ $summaryTone }}">
                                {{ $summary['positive_percent'] !== null ? $summary['positive_percent'].'%' : '-' }}
                            </td>
                        </tr>
                    </tbody>
                </table>

                <div class="rse-scale-legend">
                    <strong>Keterangan Skala Penilaian (1 s.d. 4):</strong>
                    Skor 1 = Tidak Puas / Sangat Kurang / Sangat Tidak Mudah;
                    Skor 2 = Kurang Puas / Kurang / Tidak Mudah;
                    Skor 3 = Puas / Baik / Mudah (Positif);
                    Skor 4 = Sangat Puas / Sangat Baik / Sangat Mudah (Positif).
                    Positif (%) adalah proporsi gabungan Skor 3 dan Skor 4 terhadap seluruh jawaban valid.
                </div>
            @endif
        </div>
    @endforeach
@endsection
