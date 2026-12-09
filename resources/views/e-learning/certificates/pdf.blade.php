<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>Sertifikat {{ $certificateCode }}</title>
    <style>
        @page { size: A4 landscape; margin: 0; }
        * { box-sizing: border-box; }
        html, body { width: 297mm; height: 210mm; margin: 0; padding: 0; }
        body { color: #263329; font-family: DejaVu Sans, sans-serif; background: #FFFDF6; }
        .pg { position: relative; width: 297mm; height: 208mm; overflow: hidden; background: #FFFDF6; page-break-inside: avoid; }
        .frame-outer { position: absolute; left: 4mm; top: 4mm; width: 289mm; height: 200mm; border: 1.2mm solid #0B6B2E; }
        .frame-inner { position: absolute; left: 7mm; top: 7mm; width: 283mm; height: 194mm; border: .45mm solid #A9803A; }
        .corner { position: absolute; width: 17mm; height: 17mm; border-color: #D49B1A; border-style: solid; }
        .corner-tl { left: 9mm; top: 9mm; border-width: .8mm 0 0 .8mm; }
        .corner-tr { right: 9mm; top: 9mm; border-width: .8mm .8mm 0 0; }
        .corner-bl { left: 9mm; bottom: 9mm; border-width: 0 0 .8mm .8mm; }
        .corner-br { right: 9mm; bottom: 9mm; border-width: 0 .8mm .8mm 0; }
        .logo { position: absolute; left: 34mm; top: 16mm; width: 178px; height: auto; max-height: 16mm; }
        .brand-fallback { position: absolute; left: 34mm; top: 18mm; width: 90mm; color: #0B6B2E; font-size: 16px; font-weight: bold; }
        .company-name { position: absolute; left: 34mm; top: 34mm; width: 90mm; line-height: 1.32; }
        .company-line-1 { color: #0B6B2E; font-size: 12px; font-weight: bold; letter-spacing: .35px; }
        .company-line-2 { color: #6A6A5C; font-size: 8.7px; font-weight: bold; letter-spacing: 1.25px; }
        .verification { position: absolute; left: 175mm; top: 19mm; width: 88mm; text-align: right; color: #6A6A5C; font-size: 9px; }
        .verification strong { color: #0B6B2E; font-family: DejaVu Sans Mono, monospace; font-size: 9px; }
        .subtitle { position: absolute; left: 65mm; top: 49mm; width: 167mm; text-align: center; color: #6A6A5C; font-size: 9px; font-weight: bold; letter-spacing: 1.35px; }
        .subtitle:before, .subtitle:after { content: ''; position: absolute; top: 2.2mm; width: 26mm; border-top: .45mm solid #D49B1A; }
        .subtitle:before { left: 0; }
        .subtitle:after { right: 0; }
        .main-title { position: absolute; left: 65mm; top: 54mm; width: 167mm; text-align: center; color: #0B6B2E; font-family: DejaVu Serif, serif; font-size: 24px; font-weight: bold; letter-spacing: 2.4px; }
        .recipient { position: absolute; left: 32mm; top: 72mm; width: 233mm; text-align: center; color: #263329; font-family: DejaVu Serif, serif; font-size: 24px; font-weight: bold; white-space: nowrap; overflow: hidden; }
        .recipient-rule { position: absolute; left: 105mm; top: 86mm; width: 87mm; border-top: .8mm solid #D49B1A; }
        .identity { position: absolute; left: 35mm; top: 90mm; width: 227mm; text-align: center; color: #6A6A5C; font-size: 9px; font-weight: bold; letter-spacing: 1.1px; }
        .achievement { position: absolute; left: 30mm; top: 101mm; width: 237mm; text-align: center; color: #48534A; font-size: 9px; }
        .learning-title { position: absolute; left: 23mm; top: 107mm; width: 251mm; text-align: center; color: #0B6B2E; font-family: DejaVu Serif, serif; font-size: 18px; font-weight: bold; white-space: nowrap; overflow: hidden; }
        .event-title { position: absolute; left: 28mm; top: 116mm; width: 241mm; text-align: center; color: #6A6A5C; font-size: 8.5px; }
        .version { position: absolute; left: 28mm; top: 121mm; width: 241mm; text-align: center; color: #8A8068; font-size: 8px; }
        .summary { position: absolute; left: 28mm; top: 129mm; width: 241mm; border-collapse: collapse; table-layout: fixed; border-top: .8mm solid #A9803A; border-bottom: .8mm solid #A9803A; }
        .summary td { text-align: center; vertical-align: middle; padding: 2.2mm 2mm; border-right: .25mm solid #D9C69B; }
        .summary td:last-child { border-right: 0; }
        .summary-label { color: #6A6A5C; font-size: 7.7px; letter-spacing: .4px; text-transform: uppercase; }
        .summary-value { margin-top: 1.2mm; color: #0B6B2E; font-size: 13px; font-weight: bold; }
        .summary-value.final { color: #A9803A; font-family: DejaVu Serif, serif; font-size: 16px; }
        .authority-block { position: absolute; top: 152mm; width: 75mm; text-align: center; }
        .authority-block.left { left: 32mm; }
        .authority-block.right { left: 190mm; }
        .authority-label { color: #6A6A5C; font-size: 7.5px; font-weight: bold; letter-spacing: .45px; }
        .authority-rule { width: 24mm; height: .5mm; margin: 2mm auto; background: #A9803A; }
        .authority-value { color: #0B6B2E; font-family: DejaVu Serif, serif; font-size: 10px; font-weight: bold; }
        .seal-image { position: absolute; left: 133.5mm; top: 145mm; width: 30mm; height: auto; }
        .footer { position: absolute; left: 20mm; top: 186mm; width: 257mm; color: #6A6A5C; text-align: center; font-size: 7px; white-space: nowrap; }

        /* Compact Event / Course Besar per-division score breakdown (single-page A4 landscape fit) */
        .pg.has-divisions .summary { top: 117mm; }
        .pg.has-divisions .summary td { padding: 1.5mm 2mm; }
        .pg.has-divisions .summary-value { font-size: 11.5px; margin-top: .8mm; }
        .pg.has-divisions .summary-value.final { font-size: 14px; }
        .division-breakdown-wrap { position: absolute; left: 28mm; top: 132.5mm; width: 241mm; }
        .division-breakdown-heading { color: #6A6A5C; font-size: 7px; font-weight: bold; letter-spacing: .5px; text-transform: uppercase; text-align: center; margin-bottom: 1.2mm; }
        .division-breakdown-table { width: 100%; border-collapse: collapse; table-layout: fixed; }
        .division-breakdown-table td { border: .25mm solid #D9C69B; background: #FDFBF5; padding: 1.2mm 1.8mm; text-align: center; vertical-align: middle; }
        .division-breakdown-name { color: #263329; font-size: 7.4px; font-weight: bold; white-space: nowrap; overflow: hidden; }
        .division-breakdown-meta { color: #6A6A5C; font-size: 6.6px; margin-top: .3mm; }
        .division-breakdown-score { color: #0B6B2E; font-size: 9px; font-weight: bold; margin-top: .4mm; }
        .pg.has-divisions .seal-image { left: 136.5mm; top: 158mm; width: 24mm; }
        .pg.has-divisions .authority-block { top: 162mm; }
        .pg.has-divisions .footer { top: 189mm; }
    </style>
</head>
<body>
    <div class="pg {{ !empty($divisionBreakdown) ? 'has-divisions' : '' }}">
        <div class="frame-outer"></div>
        <div class="frame-inner"></div>
        <div class="corner corner-tl"></div><div class="corner corner-tr"></div>
        <div class="corner corner-bl"></div><div class="corner corner-br"></div>

        @if (is_file(public_path('assets/logo-kspps.png')))
            <img class="logo" src="{{ public_path('assets/logo-kspps.png') }}" alt="KSPP Syariah Intira">
        @else
            <div class="brand-fallback">KSPP SYARIAH INTIRA</div>
        @endif
        <div class="company-name">
            <div class="company-line-1">KSPP SYARIAH INTIRA</div>
            <div class="company-line-2">INOVASI PASTI NUSANTARA</div>
        </div>
        <div class="verification">No. Sertifikat: <strong>{{ $certificateCode }}</strong></div>
        <div class="subtitle">PENGEMBANGAN KOMPETENSI &amp; SERTIFIKASI INTERNAL</div>
        <div class="main-title">SERTIFIKAT KELULUSAN</div>

        <div class="recipient">{{ $participantName }}</div>
        <div class="recipient-rule"></div>
        <div class="identity">{{ strtoupper($participantRole) }} &middot; {{ strtoupper($participantBranch) }}</div>
        <div class="achievement">Diberikan atas keberhasilan menyelesaikan pembelajaran</div>
        <div class="learning-title">{{ $title }}</div>
        @if ($eventTitle && $eventTitle !== $title)<div class="event-title">Bagian dari Event: {{ $eventTitle }}</div>@endif
        @if ($moduleVersion)<div class="version">Versi {{ $moduleVersion }}</div>@endif

        <table class="summary">
            @if ($hasEssayFileQuestions)
                <tr>
                    <td><div class="summary-label">{{ $pgLabel }}</div><div class="summary-value">{{ $pgValue }}</div></td>
                    <td><div class="summary-label">Skor esai / praktik</div><div class="summary-value">{{ $essayScore !== null ? number_format($essayScore, 1).'%' : '—' }}</div></td>
                    <td><div class="summary-label">Nilai akhir</div><div class="summary-value final">{{ $finalScore !== null ? number_format($finalScore, 1).'%' : 'LULUS' }}</div></td>
                    <td><div class="summary-label">Tanggal kelulusan</div><div class="summary-value">{{ $completedAt?->format('d F Y') ?? '—' }}</div></td>
                </tr>
            @else
                <tr>
                    <td><div class="summary-label">{{ $pgLabel }}</div><div class="summary-value">{{ $pgValue }}</div></td>
                    <td><div class="summary-label">Nilai akhir</div><div class="summary-value final">{{ $finalScore !== null ? number_format($finalScore, 1).'%' : 'LULUS' }}</div></td>
                    <td><div class="summary-label">Tanggal kelulusan</div><div class="summary-value">{{ $completedAt?->format('d F Y') ?? '—' }}</div></td>
                </tr>
            @endif
        </table>

        @if (!empty($divisionBreakdown))
            <div class="division-breakdown-wrap">
                <div class="division-breakdown-heading">Rincian Nilai per Divisi</div>
                <table class="division-breakdown-table">
                    @foreach (array_chunk($divisionBreakdown, 4) as $row)
                        <tr>
                            @foreach ($row as $divItem)
                                <td>
                                    <div class="division-breakdown-name">{{ $divItem['divisionName'] }}</div>
                                    <div class="division-breakdown-meta">{{ $divItem['passedCount'] }}/{{ $divItem['modulesCount'] }} Modul</div>
                                    <div class="division-breakdown-score">{{ $divItem['scoreDisplay'] }}</div>
                                </td>
                            @endforeach
                        </tr>
                    @endforeach
                </table>
            </div>
        @endif

        @if (file_exists(public_path('assets/seal-lulus.png')))
            <img class="seal-image" src="{{ public_path('assets/seal-lulus.png') }}" alt="Segel Lulus">
        @endif
        <div class="authority-block left">
            <div class="authority-label">DISUSUN OLEH (MATERI)</div>
            <div class="authority-rule"></div>
            <div class="authority-value">{{ $materialOwner }}</div>
        </div>
        <div class="authority-block right">
            <div class="authority-label">DIBERIKAN / DITUGASKAN OLEH</div>
            <div class="authority-rule"></div>
            <div class="authority-value">{{ $assignedBy }}</div>
        </div>
        <div class="footer">Dokumen ini diterbitkan secara elektronik oleh Sistem SDM KSPP Syariah Intira (Inovasi Pasti Nusantara) dan dapat divalidasi melalui portal internal.</div>
    </div>
</body>
</html>
