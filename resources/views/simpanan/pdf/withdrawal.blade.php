<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Form Pengajuan Penarikan Simpanan - {{ $withdrawal->kode_pengajuan }}</title>
    <style>
        @page {
            size: A4 portrait;
            margin: 2cm 2.2cm;
        }
        body {
            font-family: 'DejaVu Serif', 'Times New Roman', Georgia, serif;
            font-size: 10pt;
            color: #111111;
            background: #ffffff;
            line-height: 1.5;
            margin: 0;
            padding: 0;
        }
        .header-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 24px;
        }
        .header-table td {
            vertical-align: middle;
        }
        .logo-cell {
            width: 120px;
            text-align: left;
        }
        .logo-cell img {
            max-width: 105px;
            max-height: 55px;
        }
        .title-cell {
            text-align: center;
            padding: 0 10px;
        }
        .form-title {
            font-size: 12pt;
            font-weight: bold;
            text-transform: uppercase;
            text-decoration: underline;
            letter-spacing: 0.4px;
            color: #000000;
        }
        .form-subtitle {
            font-size: 8.5pt;
            color: #333333;
            margin-top: 3px;
        }
        .code-cell {
            width: 125px;
            text-align: right;
        }
        .code-box {
            display: inline-block;
            border: 1.2px solid #111111;
            padding: 5px 8px;
            text-align: center;
        }
        .code-box-main {
            font-family: 'DejaVu Sans', sans-serif;
            font-size: 8pt;
            font-weight: bold;
            color: #000000;
        }
        .code-box-sub {
            font-family: 'DejaVu Sans', sans-serif;
            font-size: 6.5pt;
            color: #333333;
            text-transform: uppercase;
            margin-top: 2px;
        }

        .fields-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 18px;
        }
        .fields-table td {
            padding: 5px 4px;
            vertical-align: bottom;
            font-size: 9.8pt;
        }
        .fields-table td.lbl {
            width: 22%;
            white-space: nowrap;
        }
        .fields-table td.sep {
            width: 3%;
            text-align: center;
        }
        .fields-table td.val {
            border-bottom: 1px solid #333333;
            font-weight: normal;
            color: #111111;
        }
        .fields-table td.val-plain {
            border-bottom: 1px solid #333333;
            font-weight: normal;
            color: #111111;
        }
        .fields-table td.lbl-right {
            width: 14%;
            padding-left: 14px;
            white-space: nowrap;
        }
        .fields-table td.val-right {
            width: 24%;
            border-bottom: 1px solid #333333;
            font-weight: normal;
            color: #111111;
        }

        .section-heading {
            font-size: 9.5pt;
            font-weight: bold;
            margin: 14px 0 6px 0;
            color: #000000;
        }

        .detail-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 8px;
            font-family: 'DejaVu Sans', sans-serif;
            font-size: 8.5pt;
        }
        .detail-table th {
            background: #efefef;
            border: 1px solid #111111;
            padding: 6px 8px;
            text-align: left;
            font-weight: bold;
            color: #000000;
        }
        .detail-table th.num,
        .detail-table td.num {
            text-align: right;
        }
        .detail-table td {
            border: 1px solid #111111;
            padding: 6px 8px;
            color: #111111;
        }
        .detail-table tr.total-row td {
            font-weight: bold;
            background: #f7f7f7;
        }

        .meta-note {
            font-family: 'DejaVu Sans', sans-serif;
            font-size: 7.8pt;
            color: #333333;
            line-height: 1.5;
            margin-bottom: 18px;
        }

        .date-line {
            text-align: right;
            font-size: 9.5pt;
            margin: 18px 0 14px 0;
        }

        .sig-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 24px;
        }
        .sig-table td {
            width: 33.33%;
            text-align: center;
            vertical-align: top;
            padding: 0 8px;
        }
        .sig-label {
            font-size: 9.5pt;
            margin-bottom: 54px;
        }
        .sig-name {
            display: inline-block;
            min-width: 135px;
            border-bottom: 1px solid #111111;
            padding-bottom: 2px;
            font-weight: bold;
            font-size: 9pt;
        }
        .sig-role {
            font-size: 8pt;
            color: #444444;
            margin-top: 3px;
        }

        .footer-note {
            border-top: 1px solid #cccccc;
            padding-top: 6px;
            font-family: 'DejaVu Sans', sans-serif;
            font-size: 7.2pt;
            color: #555555;
        }
    </style>
</head>
<body>
    @php
        $terbilangFn = function ($angka) use (&$terbilangFn): string {
            $angka = abs((int) round($angka));
            $baca = ['', 'Satu', 'Dua', 'Tiga', 'Empat', 'Lima', 'Enam', 'Tujuh', 'Delapan', 'Sembilan', 'Sepuluh', 'Sebelas'];
            if ($angka < 12) return $baca[$angka];
            if ($angka < 20) return $terbilangFn($angka - 10) . ' Belas';
            if ($angka < 100) return trim($terbilangFn(intdiv($angka, 10)) . ' Puluh ' . $terbilangFn($angka % 10));
            if ($angka < 200) return trim('Seratus ' . $terbilangFn($angka - 100));
            if ($angka < 1000) return trim($terbilangFn(intdiv($angka, 100)) . ' Ratus ' . $terbilangFn($angka % 100));
            if ($angka < 2000) return trim('Seribu ' . $terbilangFn($angka - 1000));
            if ($angka < 1000000) return trim($terbilangFn(intdiv($angka, 1000)) . ' Ribu ' . $terbilangFn($angka % 1000));
            if ($angka < 1000000000) return trim($terbilangFn(intdiv($angka, 1000000)) . ' Juta ' . $terbilangFn($angka % 1000000));
            return trim($terbilangFn(intdiv($angka, 1000000000)) . ' Miliar ' . $terbilangFn($angka % 1000000000));
        };
        $terbilangText = trim($terbilangFn($data['jumlah_diajukan'])) . ' Rupiah';

        $bulanIndo = [
            1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
            5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
            9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember',
        ];
        $tglPengajuan = $withdrawal->created_at;
        $tglIndo = $tglPengajuan->format('d') . ' ' . $bulanIndo[(int) $tglPengajuan->format('n')] . ' ' . $tglPengajuan->format('Y');
    @endphp

    {{-- Header Sederhana: Judul di Tengah --}}
    <table class="header-table">
        <tr>
            <td class="title-cell">
                <div class="form-title">Form Pengajuan Penarikan<br>Simpanan Karyawan</div>
                <div class="form-subtitle">PT Solusi Intira Sejahtera</div>
            </td>
        </tr>
    </table>

    {{-- Biodata & Pengajuan (Gaya Garis Bawah Sederhana) --}}
    <table class="fields-table">
        <tr>
            <td class="lbl">Nama Karyawan</td>
            <td class="sep">:</td>
            <td class="val">{{ strtoupper($karyawan->nama) }}</td>
            <td class="lbl-right">ID Karyawan</td>
            <td class="sep">:</td>
            <td class="val-right">{{ $karyawan->kode_karyawan }}</td>
        </tr>
        <tr>
            <td class="lbl">NIK</td>
            <td class="sep">:</td>
            <td class="val-plain">{{ $karyawan->nik ?: '-' }}</td>
            <td class="lbl-right">Masa Kerja</td>
            <td class="sep">:</td>
            <td class="val-right">{{ $karyawan->masa_kerja }}</td>
        </tr>
        <tr>
            <td class="lbl">Wilayah</td>
            <td class="sep">:</td>
            <td class="val-plain">{{ $karyawan->wilayah ?: '-' }}</td>
            <td class="lbl-right">Jabatan</td>
            <td class="sep">:</td>
            <td class="val-right">{{ $karyawan->jabatan ?: '-' }}</td>
        </tr>
        <tr>
            <td class="lbl">Jenis Simpanan</td>
            <td class="sep">:</td>
            <td class="val" colspan="4">
                @if ($data['potong_wajib'] > 0 && $data['potong_sukarela'] > 0)
                    SIMPANAN SUKARELA &amp; SIMPANAN WAJIB
                @elseif ($data['potong_wajib'] > 0)
                    SIMPANAN WAJIB
                @else
                    SIMPANAN SUKARELA
                @endif
            </td>
        </tr>
        <tr>
            <td class="lbl">Jumlah Diajukan</td>
            <td class="sep">:</td>
            <td class="val" colspan="4">Rp {{ number_format($data['jumlah_diajukan'], 0, ',', '.') }}</td>
        </tr>
        <tr>
            <td class="lbl">Terbilang</td>
            <td class="sep">:</td>
            <td class="val-plain" colspan="4" style="font-style: italic;">{{ $terbilangText }}</td>
        </tr>
        <tr>
            <td class="lbl">No. Rekening{{ $karyawan->nama_bank ? ' (' . $karyawan->nama_bank . ')' : '' }}</td>
            <td class="sep">:</td>
            <td class="val" colspan="4">{{ $withdrawal->no_rekening_tujuan ?: ($karyawan->no_rekening ?: '-') }}</td>
        </tr>
        <tr>
            <td class="lbl">Keperluan</td>
            <td class="sep">:</td>
            <td class="val-plain" colspan="4">{{ $withdrawal->alasan ?: '-' }}</td>
        </tr>
    </table>

    {{-- Tabel Rincian Penarikan --}}
    <div class="section-heading">Rincian Penarikan Simpanan:</div>
    <table class="detail-table">
        <thead>
            <tr>
                <th>Jenis Simpanan</th>
                <th class="num">Saldo Sebelum</th>
                <th class="num">Nominal Diajukan</th>
                <th class="num">Saldo Sesudah</th>
            </tr>
        </thead>
        <tbody>
            <tr>
                <td>Simpanan Wajib</td>
                <td class="num">Rp {{ number_format($data['wajib_sebelum'], 0, ',', '.') }}</td>
                <td class="num">Rp {{ number_format($data['potong_wajib'], 0, ',', '.') }}</td>
                <td class="num">Rp {{ number_format($data['wajib_sesudah'], 0, ',', '.') }}</td>
            </tr>
            <tr>
                <td>Simpanan Sukarela</td>
                <td class="num">Rp {{ number_format($data['sukarela_sebelum'], 0, ',', '.') }}</td>
                <td class="num">Rp {{ number_format($data['potong_sukarela'], 0, ',', '.') }}</td>
                <td class="num">Rp {{ number_format($data['sukarela_sesudah'], 0, ',', '.') }}</td>
            </tr>
            <tr class="total-row">
                <td>TOTAL</td>
                <td class="num">Rp {{ number_format($data['total_sebelum'], 0, ',', '.') }}</td>
                <td class="num">Rp {{ number_format($data['jumlah_diajukan'], 0, ',', '.') }}</td>
                <td class="num">Rp {{ number_format($data['total_sesudah'], 0, ',', '.') }}</td>
            </tr>
        </tbody>
    </table>

    <div class="meta-note">
        Total Penarikan Sebelumnya: <strong>Rp {{ number_format($data['penarikan_sebelumnya'], 0, ',', '.') }}</strong>
        &nbsp;|&nbsp; Estimasi Saldo Sesudah: <strong>Rp {{ number_format($data['total_sesudah'], 0, ',', '.') }}</strong>
        &nbsp;|&nbsp; Simpanan Pokok Ditahan: <strong>Rp {{ number_format((float) $account->saldo_pokok, 0, ',', '.') }}</strong><br>
        <em>Catatan: Wajib dan Sukarela pada formulir ini merupakan satu pengajuan. Setelah ditandatangani karyawan dan diverifikasi Finance, diteruskan ke SDM untuk proses memo penarikan.</em>
    </div>

    <div class="date-line">
        Banjarmasin, {{ $tglIndo }}
    </div>

    {{-- Tanda Tangan 3 Kolom Sederhana --}}
    <table class="sig-table">
        <tr>
            <td>
                <div class="sig-label">Yang Mengajukan,</div>
                <div class="sig-name">{{ strtoupper($karyawan->nama) }}</div>
                <div class="sig-role">Karyawan</div>
            </td>
            <td>
                <div class="sig-label">Verifikasi Finance,</div>
                <div class="sig-name">{{ $setting->nama_verifikator_finance ?: '...........................' }}</div>
                <div class="sig-role">Finance</div>
            </td>
            <td>
                <div class="sig-label">Diproses Oleh,</div>
                <div class="sig-name">...........................</div>
                <div class="sig-role">SDM &bull; Proses Memo</div>
            </td>
        </tr>
    </table>

    <div class="footer-note">
        {{ $withdrawal->kode_pengajuan }} &middot; PT Solusi Intira Sejahtera &middot; Dicetak {{ now()->format('d/m/Y H:i') }}
    </div>
</body>
</html>
