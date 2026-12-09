<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>{{ $title }}</title>
    <style>
        @page {
            margin: 34px 40px 50px 40px;
        }
        body {
            font-family: "DejaVu Sans", sans-serif;
            font-size: 10pt;
            line-height: 1.55;
            color: #1E293B;
        }
        .header-table {
            width: 100%;
            border-collapse: collapse;
            border-bottom: 2.5px solid #0B2A4A;
            padding-bottom: 12px;
            margin-bottom: 18px;
        }
        .header-logo-cell {
            width: 60px;
            vertical-align: middle;
        }
        .header-logo {
            width: 50px;
            height: 50px;
        }
        .header-info-cell {
            vertical-align: middle;
            padding-left: 10px;
        }
        .hospital-name {
            font-size: 13pt;
            font-weight: bold;
            color: #0B2A4A;
            margin: 0 0 2px 0;
        }
        .hospital-sub {
            font-size: 8.5pt;
            color: #475569;
            margin: 0;
        }
        .doc-badge {
            display: inline-block;
            background-color: #E0F2FE;
            color: #0B2A4A;
            border: 1px solid #BAE6FD;
            border-radius: 3px;
            padding: 3px 9px;
            font-size: 8pt;
            font-weight: bold;
            text-transform: uppercase;
            margin-bottom: 8px;
        }
        .doc-title {
            font-size: 16pt;
            font-weight: bold;
            color: #0B2A4A;
            margin: 0 0 6px 0;
            line-height: 1.3;
        }
        .doc-subtitle {
            font-size: 9.5pt;
            color: #475569;
            margin: 0 0 14px 0;
        }
        .meta-box {
            width: 100%;
            border-collapse: collapse;
            background-color: #F8FAFC;
            border: 1px solid #CBD5E1;
            margin-bottom: 18px;
        }
        .meta-box td {
            padding: 7px 10px;
            font-size: 8.5pt;
            border-bottom: 1px solid #E2E8F0;
        }
        .meta-label {
            width: 28%;
            font-weight: bold;
            color: #334155;
        }
        .summary-box {
            background-color: #F0F9FF;
            border-left: 4px solid #0D9488;
            padding: 10px 14px;
            margin-bottom: 18px;
            font-size: 9.5pt;
        }
        .section {
            margin-bottom: 16px;
            page-break-inside: avoid;
        }
        .section-title {
            font-size: 11.5pt;
            font-weight: bold;
            color: #0B2A4A;
            border-bottom: 1px solid #CBD5E1;
            padding-bottom: 4px;
            margin: 0 0 8px 0;
        }
        .section-body {
            margin: 0 0 8px 0;
            text-align: justify;
        }
        .bullet-list {
            margin: 4px 0 6px 18px;
            padding: 0;
        }
        .bullet-list li {
            margin-bottom: 5px;
        }
        .checklist-box {
            background-color: #F8FAFC;
            border: 1px solid #CBD5E1;
            padding: 12px 14px;
            margin-top: 14px;
            page-break-inside: avoid;
        }
        .checklist-title {
            font-size: 10.5pt;
            font-weight: bold;
            color: #0B2A4A;
            margin: 0 0 8px 0;
        }
        .contact-box {
            margin-top: 18px;
            padding: 10px 14px;
            background-color: #0B2A4A;
            color: #FFFFFF;
            font-size: 8.8pt;
            page-break-inside: avoid;
        }
        .contact-box strong {
            color: #FDE68A;
        }
    </style>
</head>
<body>
    <table class="header-table">
        <tr>
            <td class="header-logo-cell">
                <img src="{{ $logoDataUri }}" alt="Logo RS St. Elisabeth Semarang" class="header-logo">
            </td>
            <td class="header-info-cell">
                <p class="hospital-name">RUMAH SAKIT ST. ELISABETH SEMARANG</p>
                <p class="hospital-sub">Jl. Kawi No. 1, Semarang 50231 | Layanan Informasi &amp; Perpustakaan Online Pasien</p>
            </td>
        </tr>
    </table>

    <div class="doc-badge">{{ $category }}</div>
    <h1 class="doc-title">{{ $title }}</h1>
    <p class="doc-subtitle">{{ $subtitle }}</p>

    <table class="meta-box">
        <tr>
            <td class="meta-label">Kode Dokumen</td>
            <td>{{ $documentCode }}</td>
        </tr>
        <tr>
            <td class="meta-label">Unit Penerbit</td>
            <td>{{ $unitName }}</td>
        </tr>
        <tr>
            <td class="meta-label">Tanggal Terbit</td>
            <td>{{ $publishedDate }}</td>
        </tr>
        <tr>
            <td class="meta-label">Sasaran Pembaca</td>
            <td>{{ $audience }}</td>
        </tr>
    </table>

    <div class="summary-box">
        <strong>Ringkasan Panduan:</strong> {{ $summary }}
    </div>

    @foreach ($sections as $section)
        <div class="section">
            <h2 class="section-title">{{ $section['heading'] }}</h2>
            <p class="section-body">{{ $section['body'] }}</p>
            @if (! empty($section['points']))
                <ul class="bullet-list">
                    @foreach ($section['points'] as $point)
                        <li>{{ $point }}</li>
                    @endforeach
                </ul>
            @endif
        </div>
    @endforeach

    @if (! empty($checklist))
        <div class="checklist-box">
            <p class="checklist-title">Daftar Periksa Pasien &amp; Keluarga</p>
            <ul class="bullet-list">
                @foreach ($checklist as $item)
                    <li>[ ] {{ $item }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <div class="contact-box">
        <strong>Pusat Informasi &amp; Bantuan Pasien RS St. Elisabeth Semarang</strong><br>
        Alamat: Jl. Kawi No. 1, Tegalsari, Kec. Candisari, Kota Semarang, Jawa Tengah 50231<br>
        Website Resmi: www.rs-elisabeth.com | Layanan IGD Siaga 24 Jam
    </div>
</body>
</html>
