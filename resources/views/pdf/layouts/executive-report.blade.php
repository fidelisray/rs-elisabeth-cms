<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>{{ $documentTitle }}</title>
    <style>
        @page {
            margin: 16mm 14mm 18mm 14mm;
        }

        body {
            font-family: "DejaVu Sans", sans-serif;
            font-size: 9pt;
            line-height: 1.45;
            color: #0f172a;
            margin: 0;
            padding: 0;
        }

        .rse-header {
            width: 100%;
            border-collapse: collapse;
            border-bottom: 2px solid #095988;
            padding-bottom: 8px;
            margin-bottom: 12px;
        }

        .rse-header td {
            vertical-align: middle;
            padding-bottom: 8px;
        }

        .rse-logo-cell {
            width: 56px;
            padding-right: 10px;
        }

        .rse-logo {
            width: 48px;
            height: 48px;
            display: block;
        }

        .rse-hospital-name {
            font-size: 9pt;
            font-weight: bold;
            color: #095988;
            letter-spacing: 0.3px;
            margin: 0 0 2px 0;
            text-transform: uppercase;
        }

        .rse-doc-title {
            font-size: 13pt;
            font-weight: bold;
            color: #0f172a;
            margin: 0 0 2px 0;
        }

        .rse-doc-subtitle {
            font-size: 8.5pt;
            color: #475569;
            margin: 0;
        }

        .rse-meta-table {
            width: 100%;
            border-collapse: collapse;
            background-color: #f8fafc;
            border: 1px solid #cbd5e1;
            margin-bottom: 14px;
        }

        .rse-meta-table td {
            padding: 5px 8px;
            font-size: 8pt;
            border-bottom: 1px solid #e2e8f0;
            vertical-align: top;
        }

        .rse-meta-table tr:last-child td {
            border-bottom: none;
        }

        .rse-meta-label {
            width: 112px;
            font-weight: bold;
            color: #334155;
        }

        .rse-meta-value {
            color: #0f172a;
        }

        .rse-kpi-table {
            width: 100%;
            border-collapse: separate;
            border-spacing: 6px 0;
            margin: 0 -6px 14px -6px;
        }

        .rse-kpi-card {
            width: 25%;
            background-color: #ffffff;
            border: 1px solid #cbd5e1;
            border-top: 3px solid #095988;
            padding: 8px 9px;
            vertical-align: top;
        }

        .rse-kpi-card--teal {
            border-top-color: #0f766e;
        }

        .rse-kpi-card--amber {
            border-top-color: #b45309;
        }

        .rse-kpi-card--rose {
            border-top-color: #be123c;
        }

        .rse-kpi-label {
            font-size: 7.5pt;
            font-weight: bold;
            color: #475569;
            text-transform: uppercase;
            margin: 0 0 4px 0;
        }

        .rse-kpi-value {
            font-size: 15pt;
            font-weight: bold;
            color: #0f172a;
            margin: 0 0 2px 0;
        }

        .rse-kpi-note {
            font-size: 7.5pt;
            color: #475569;
            margin: 0;
        }

        .rse-section {
            margin-bottom: 14px;
            page-break-inside: avoid;
        }

        .rse-section--breakable {
            margin-bottom: 14px;
        }

        .rse-section-title {
            font-size: 10pt;
            font-weight: bold;
            color: #095988;
            border-bottom: 1px solid #cbd5e1;
            padding-bottom: 3px;
            margin: 0 0 8px 0;
        }

        .rse-chart-box {
            border: 1px solid #e2e8f0;
            background-color: #ffffff;
            padding: 8px;
            text-align: center;
        }

        .rse-chart-box img {
            width: 100%;
            height: auto;
            display: block;
        }

        .rse-data-table {
            width: 100%;
            border-collapse: collapse;
            font-size: 8.5pt;
        }

        .rse-data-table th {
            background-color: #f1f5f9;
            color: #334155;
            font-weight: bold;
            text-align: left;
            padding: 6px 8px;
            border: 1px solid #cbd5e1;
        }

        .rse-data-table td {
            padding: 5px 8px;
            border: 1px solid #e2e8f0;
            vertical-align: top;
        }

        .rse-num {
            text-align: right;
            white-space: nowrap;
        }

        .rse-badge-ok {
            color: #0f766e;
            font-weight: bold;
        }

        .rse-badge-warn {
            color: #b45309;
            font-weight: bold;
        }

        .rse-note-box {
            background-color: #f8fafc;
            border-left: 3px solid #095988;
            padding: 6px 9px;
            font-size: 8pt;
            color: #334155;
            margin-bottom: 12px;
        }

        .rse-signature-wrap {
            margin-top: 18px;
            page-break-inside: avoid;
        }

        .rse-signature-date {
            text-align: right;
            font-size: 8.5pt;
            color: #334155;
            margin: 0 0 8px 0;
        }

        .rse-signature-table {
            width: 100%;
            border-collapse: collapse;
        }

        .rse-signature-table td {
            width: 50%;
            text-align: center;
            vertical-align: top;
            padding: 4px 14px;
            font-size: 8.5pt;
        }

        .rse-signature-space {
            height: 56px;
        }

        .rse-signature-line {
            border-top: 1px solid #334155;
            width: 72%;
            margin: 0 auto 3px auto;
        }

        .rse-muted {
            color: #64748b;
            font-size: 8pt;
        }
    </style>
</head>
<body>
    <table class="rse-header">
        <tr>
            <td class="rse-logo-cell">
                <img src="{{ $logoDataUri }}" alt="Logo RS St. Elisabeth Semarang" class="rse-logo">
            </td>
            <td>
                <p class="rse-hospital-name">RS St. Elisabeth Semarang</p>
                <h1 class="rse-doc-title">{{ $documentTitle }}</h1>
                <p class="rse-doc-subtitle">{{ $documentSubtitle }}</p>
            </td>
        </tr>
    </table>

    <table class="rse-meta-table">
        <tr>
            <td class="rse-meta-label">Periode Laporan</td>
            <td class="rse-meta-value">{{ $periodLabel }}</td>
            <td class="rse-meta-label">Tanggal Cetak</td>
            <td class="rse-meta-value">{{ $printedAtLabel }}</td>
        </tr>
        <tr>
            <td class="rse-meta-label">Cakupan Data</td>
            <td class="rse-meta-value">{{ $scopeDescription }}</td>
            <td class="rse-meta-label">Dicetak Oleh</td>
            <td class="rse-meta-value">{{ $printedBy }}</td>
        </tr>
    </table>

    @yield('content')

    @if (! empty($includeSignature))
        <div class="rse-signature-wrap">
            <p class="rse-signature-date">Semarang, {{ $printedDateOnly }}</p>
            <table class="rse-signature-table">
                <tr>
                    <td>
                        <div>Mengetahui,</div>
                        <div><strong>Ketua Komite Mutu RS</strong></div>
                        <div class="rse-signature-space"></div>
                        <div class="rse-signature-line"></div>
                        <div class="rse-muted">Nama &amp; Tanda Tangan</div>
                    </td>
                    <td>
                        <div>Disetujui Oleh,</div>
                        <div><strong>Direktur RS St. Elisabeth Semarang</strong></div>
                        <div class="rse-signature-space"></div>
                        <div class="rse-signature-line"></div>
                        <div class="rse-muted">Nama &amp; Tanda Tangan</div>
                    </td>
                </tr>
            </table>
        </div>
    @endif
</body>
</html>
