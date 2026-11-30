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
                    {{ $unitItem['unit_label'] }} (Skor Positif: {{ $unitItem['percent'] }}%, n={{ $unitItem['count'] }})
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
@endsection
