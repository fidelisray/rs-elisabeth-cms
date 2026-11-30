@extends('pdf.layouts.executive-report')

@section('content')
    <table class="rse-kpi-table">
        <tr>
            <td class="rse-kpi-card">
                <p class="rse-kpi-label">Total Keluhan</p>
                <p class="rse-kpi-value">{{ number_format((int) $kpi['total']) }}</p>
                <p class="rse-kpi-note">{{ $kpi['baru'] }} baru | {{ $kpi['diproses'] }} diproses</p>
            </td>
            <td class="rse-kpi-card rse-kpi-card--teal">
                <p class="rse-kpi-label">Kasus Selesai</p>
                <p class="rse-kpi-value">{{ number_format((int) $kpi['selesai']) }}</p>
                <p class="rse-kpi-note">{{ $kpi['resolved_percent'] }}% dari total periode</p>
            </td>
            <td class="rse-kpi-card rse-kpi-card--teal">
                <p class="rse-kpi-label">Kepatuhan SLA</p>
                <p class="rse-kpi-value">
                    {{ $kpi['sla_compliance_percent'] !== null ? $kpi['sla_compliance_percent'].'%' : '-' }}
                </p>
                <p class="rse-kpi-note">
                    @if ($kpi['resolved_with_sla'] > 0)
                        Basis {{ $kpi['resolved_with_sla'] }} kasus selesai ber-SLA
                    @else
                        Belum ada kasus selesai ber-SLA
                    @endif
                </p>
            </td>
            <td class="rse-kpi-card rse-kpi-card--rose">
                <p class="rse-kpi-label">Lewat SLA &amp; Kritis</p>
                <p class="rse-kpi-value">{{ number_format((int) $kpi['total_breached_or_late']) }}</p>
                <p class="rse-kpi-note">{{ $kpi['active_breached'] }} aktif lewat SLA | {{ $kpi['critical_open'] }} kritis aktif</p>
            </td>
        </tr>
    </table>

    @if ($kpi['avg_resolution_hours'] !== null)
        <div class="rse-note-box">
            Rata-rata waktu penyelesaian kasus selesai pada periode ini: <strong>{{ $kpi['avg_resolution_hours'] }} jam</strong>.
            Dokumen ini hanya memuat ringkasan agregat dan tidak menyertakan identitas pasien maupun catatan internal.
        </div>
    @endif

    <div class="rse-section">
        <h2 class="rse-section-title">1. Distribusi Status Penyelesaian &amp; Kepatuhan SLA</h2>
        <div class="rse-chart-box">
            <img src="{{ $slaChartSvg }}" alt="Grafik Distribusi Kepatuhan SLA">
        </div>
    </div>

    <div class="rse-section">
        <h2 class="rse-section-title">2. Distribusi Kasus Berdasarkan Prioritas</h2>
        <div class="rse-chart-box">
            <img src="{{ $priorityChartSvg }}" alt="Grafik Distribusi Prioritas Keluhan">
        </div>
    </div>

    <div class="rse-section">
        <h2 class="rse-section-title">3. Distribusi Kasus Berdasarkan Unit Tujuan (PIC)</h2>
        <div class="rse-chart-box">
            <img src="{{ $unitChartSvg }}" alt="Grafik Distribusi Unit Tujuan PIC">
        </div>
    </div>

    <div class="rse-section--breakable">
        <h2 class="rse-section-title">4. Distribusi Kategori Keluhan Pasien</h2>
        @if ($categoryRows === [])
            <p class="rse-muted">Belum ada kategori keluhan tercatat pada periode ini.</p>
        @else
            <table class="rse-data-table">
                <thead>
                    <tr>
                        <th style="width: 60%;">Kategori Keluhan</th>
                        <th class="rse-num" style="width: 20%;">Jumlah Kasus</th>
                        <th class="rse-num" style="width: 20%;">Persentase (%)</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($categoryRows as $row)
                        <tr>
                            <td>{{ $row['label'] }}</td>
                            <td class="rse-num">{{ number_format((int) $row['count']) }}</td>
                            <td class="rse-num">{{ number_format((float) $row['percent'], 1) }}%</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            <p class="rse-muted" style="margin-top: 4px;">
                Catatan: Satu keluhan dapat mencakup lebih dari satu kategori sehingga total persentase kategori dapat melebihi 100%.
            </p>
        @endif
    </div>
@endsection
