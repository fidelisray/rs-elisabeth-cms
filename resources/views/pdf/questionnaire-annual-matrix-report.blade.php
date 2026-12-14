@extends('pdf.layouts.executive-report')

@section('content')
    @php
        $summary = $matrix['summary'];
        $months = $matrix['months'];
        $units = $matrix['units'];
        $demographics = $matrix['demographics'];
    @endphp

    <table class="rse-kpi-table">
        <tr>
            <td class="rse-kpi-card">
                <p class="rse-kpi-label">Total Responden Tercatat</p>
                <p class="rse-kpi-value">{{ number_format((int) $summary['total_respondents']) }}</p>
                <p class="rse-kpi-note">Live sistem: {{ number_format((int) $summary['total_live_responses']) }} responden</p>
            </td>
            <td class="rse-kpi-card rse-kpi-card--teal">
                <p class="rse-kpi-label">Skor Positif Tahunan</p>
                <p class="rse-kpi-value">
                    {{ $summary['overall_positive_percent'] !== null ? number_format((float) $summary['overall_positive_percent'], 1, ',', '').'%' : '-' }}
                </p>
                <p class="rse-kpi-note">Agregasi tertimbang seluruh unit terlihat</p>
            </td>
            <td class="rse-kpi-card rse-kpi-card--teal">
                <p class="rse-kpi-label">Rata-rata Likert (Live)</p>
                <p class="rse-kpi-value">
                    {{ ! empty($summary['overall_average_label']) ? $summary['overall_average_label'].' / 4,00' : '-' }}
                </p>
                <p class="rse-kpi-note">Skala 1 s.d. 4 dari respons digital</p>
            </td>
            <td class="rse-kpi-card">
                <p class="rse-kpi-label">Distribusi Kanal (Live)</p>
                <p class="rse-kpi-value" style="font-size: 11pt;">
                    QR: {{ number_format((int) $summary['by_source']['qr_barcode']) }} | Web: {{ number_format((int) $summary['by_source']['web_public']) }}
                </p>
                <p class="rse-kpi-note">
                    @if (! empty($summary['has_baseline_data']))
                        Menyertakan baseline historis pada bulan [B]
                    @else
                        Seluruh angka berasal dari respons live
                    @endif
                </p>
            </td>
        </tr>
    </table>

    @foreach ($units as $unit)
        <div class="rse-matrix-unit {{ $loop->first ? '' : 'rse-matrix-unit--break' }}">
            <table class="rse-matrix-pdf-table">
                <thead>
                    <tr class="rse-matrix-unit-header">
                        <th colspan="14">
                            {{ $unit['report_header'] }} ({{ $unit['question_count'] }} Pernyataan)
                        </th>
                    </tr>
                    <tr class="rse-matrix-col-header">
                        <th class="rse-matrix-stmt-col">PERNYATAAN</th>
                        @for ($m = 1; $m <= 12; $m++)
                            <th style="width: 4.9%;">
                                {{ $months[$m] }}@if (($unit['month_origins'][$m] ?? 'empty') === 'baseline')<br><span class="rse-matrix-tag">[B]</span>@endif
                            </th>
                        @endfor
                        <th style="width: 6.2%;">RATA-RATA</th>
                    </tr>
                </thead>
                <tbody>
                    <tr class="rse-matrix-n-row">
                        <td>Jumlah Responden (n)</td>
                        @for ($m = 1; $m <= 12; $m++)
                            @php
                                $nVal = $unit['month_respondent_counts'][$m] ?? null;
                            @endphp
                            <td>{{ $nVal !== null ? number_format((int) $nVal) : '-' }}</td>
                        @endfor
                        <td>{{ $unit['total_respondents'] > 0 ? number_format((int) $unit['total_respondents']) : '-' }}</td>
                    </tr>

                    @foreach ($unit['dimensions'] as $dimension)
                        <tr class="rse-matrix-dim-row">
                            <td colspan="14">{{ $dimension['label'] }}</td>
                        </tr>
                        @foreach ($dimension['items'] as $item)
                            <tr>
                                <td>{{ $item['number'] }}. {{ $item['statement'] }}</td>
                                @for ($m = 1; $m <= 12; $m++)
                                    @php
                                        $pct = $item['months'][$m] ?? null;
                                    @endphp
                                    @if ($pct !== null)
                                        <td class="rse-matrix-val">{{ number_format((float) $pct, 1, ',', '') }}%</td>
                                    @else
                                        <td class="rse-matrix-empty">-</td>
                                    @endif
                                @endfor
                                @if ($item['annual_percent'] !== null)
                                    <td class="rse-matrix-val" style="font-weight: bold;">{{ number_format((float) $item['annual_percent'], 1, ',', '') }}%</td>
                                @else
                                    <td class="rse-matrix-empty">-</td>
                                @endif
                            </tr>
                        @endforeach
                    @endforeach

                    <tr class="rse-matrix-avg-row">
                        <td>Rata-rata</td>
                        @for ($m = 1; $m <= 12; $m++)
                            @php
                                $mAvg = $unit['monthly_averages'][$m] ?? null;
                            @endphp
                            @if ($mAvg !== null)
                                <td class="rse-matrix-val">{{ number_format((float) $mAvg, 1, ',', '') }}%</td>
                            @else
                                <td class="rse-matrix-empty">-</td>
                            @endif
                        @endfor
                        @if ($unit['annual_average'] !== null)
                            <td class="rse-matrix-val">{{ number_format((float) $unit['annual_average'], 1, ',', '') }}%</td>
                        @else
                            <td class="rse-matrix-empty">-</td>
                        @endif
                    </tr>
                </tbody>
            </table>

            @if (! empty($unit['has_baseline_data']))
                <p class="rse-matrix-footnote">
                    Catatan [B]: Bulan bertanda [B] menampilkan angka baseline historis hasil impor Departemen Marketing. Jika pada bulan yang sama tersedia respons live, sistem memprioritaskan data live secara otomatis (tanpa penghitungan ganda).
                </p>
            @endif
        </div>
    @endforeach

    <div class="rse-matrix-unit rse-matrix-unit--break">
        <h2 class="rse-section-title">Ringkasan Demografi Responden &amp; Skor Likert (1 s.d. 4) Tahunan (Data Live)</h2>
        @if ((int) $summary['total_live_responses'] === 0)
            <div class="rse-empty-unit-box">
                Belum ada respons digital (live) pada tahun {{ $matrix['year'] }} untuk menampilkan rincian demografi dan distribusi skala Likert 1 s.d. 4.
            </div>
        @else
            <table style="width: 100%; border-collapse: separate; border-spacing: 6px 0; margin: 0 -6px 12px -6px;">
                <tr>
                    <td style="width: 25%; vertical-align: top;">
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
                                        <td class="rse-num">{{ $row['count'] }} ({{ number_format((float) $row['percent'], 1, ',', '') }}%)</td>
                                    </tr>
                                @empty
                                    <tr><td colspan="2" class="rse-muted">Belum ada data</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </td>
                    <td style="width: 25%; vertical-align: top;">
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
                                        <td class="rse-num">{{ $row['count'] }} ({{ number_format((float) $row['percent'], 1, ',', '') }}%)</td>
                                    </tr>
                                @empty
                                    <tr><td colspan="2" class="rse-muted">Belum ada data</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </td>
                    <td style="width: 25%; vertical-align: top;">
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
                                        <td class="rse-num">{{ $row['count'] }} ({{ number_format((float) $row['percent'], 1, ',', '') }}%)</td>
                                    </tr>
                                @empty
                                    <tr><td colspan="2" class="rse-muted">Belum ada data</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </td>
                    <td style="width: 25%; vertical-align: top;">
                        <table class="rse-data-table">
                            <thead>
                                <tr>
                                    <th>Kanal Pengisian</th>
                                    <th class="rse-num">n (%)</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse ($demographics['source'] as $row)
                                    <tr>
                                        <td>{{ $row['label'] }}</td>
                                        <td class="rse-num">{{ $row['count'] }} ({{ number_format((float) $row['percent'], 1, ',', '') }}%)</td>
                                    </tr>
                                @empty
                                    <tr><td colspan="2" class="rse-muted">Belum ada data</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </td>
                </tr>
            </table>

            <table class="rse-data-table">
                <thead>
                    <tr>
                        <th>Unit Layanan</th>
                        <th class="rse-num">Responden Live (n)</th>
                        <th class="rse-num">Skor 1</th>
                        <th class="rse-num">Skor 2</th>
                        <th class="rse-num">Skor 3</th>
                        <th class="rse-num">Skor 4</th>
                        <th class="rse-num">Rata-rata Likert</th>
                        <th class="rse-num">Positif Live</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($units as $unit)
                        @php
                            $likert = $unit['likert_summary'];
                        @endphp
                        <tr>
                            <td><strong>{{ $unit['label'] }}</strong></td>
                            <td class="rse-num">{{ number_format((int) $unit['live_respondents']) }}</td>
                            @for ($s = 1; $s <= 4; $s++)
                                <td class="rse-num">
                                    {{ $likert['counts'][$s]['count'] }}
                                    <span class="rse-score-pct">({{ $likert['counts'][$s]['percent'] }}%)</span>
                                </td>
                            @endfor
                            <td class="rse-num"><strong>{{ $likert['average_label'] }}</strong></td>
                            <td class="rse-num">
                                {{ $likert['positive_percent'] !== null ? $likert['positive_percent'].'%' : '-' }}
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </div>
@endsection
