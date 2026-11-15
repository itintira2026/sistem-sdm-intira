@php($worker=$role==='am'?'FO':'AM')
<p>{{ $role==='am'?'AM adalah manager tanpa role tambahan Korwil. Anda mengelola penilaian FO pada cabang yang ditugaskan.':'Korwil adalah manager dengan role tambahan Korwil. Anda mengikuti jalur Korwil: menilai tugas AM dan memantau cabang yang dikelola.' }}</p>
<h3>Laporan tugas yang diisi {{ $worker }}</h3>
<table class="diagram"><tr><td>{{ $worker }} mengisi tugas</td><td class="arrow">→</td><td>Anda memeriksa laporan dan bukti</td><td class="arrow">→</td><td>Terima / Tidak terima<br>Langsung final</td></tr></table>
<h3>Tugas yang ditetapkan diisi atasan</h3>
<table class="diagram"><tr><td>Isi Penilaian Bawahan</td><td class="arrow">→</td><td>Isi hasil {{ $worker }} dan keputusan</td><td class="arrow">→</td><td>Submit final<br>Riwayat milik {{ $worker }}</td></tr></table>
<div class="note">Tugas KPI tidak memakai tahap checked. Koreksi oleh pengisi sendiri hanya pada hari pengisian yang sama sebelum keputusan, selama periode memungkinkan. Penilai dapat memutuskan kemudian selama tugas aktif dan bulan belum final.</div>
<h3>Alur berbeda: Laporan FO per slot</h3>
<table class="diagram"><tr><td>FO mengirim slot</td><td class="arrow">→</td><td>AM memeriksa</td><td class="arrow">→</td><td>Korwil memutuskan<br>Disetujui / Ditolak</td></tr></table>
<p>{{ $role==='am'?'Sudah Dicek, Lanjutkan meneruskan laporan ke Korwil; AM juga dapat memakai Tolak Langsung jika laporan belum sesuai. Pemeriksaan AM belum menjadi persetujuan akhir Laporan FO.':'Korwil dapat memberikan keputusan langsung sesuai akses, tanpa harus menunggu pemeriksaan AM.' }} FO dapat memperbaiki laporan yang ditolak dalam 72 jam sejak penolakan. Ikuti status dan jendela tindakan di halaman Validasi FO.</p>
<h3>Pekerjaan Anda sendiri</h3>
<p>Tugas Saya → isi dan kirim → {{ $role==='am'?'menunggu Korwil':'menunggu Kadiv divisi tugas atau pimpinan sesuai kewenangan' }}. Laporan harian pribadi diisi terpisah, termasuk file yang diwajibkan template. Mengisi tugas bawahan tidak otomatis mengisi laporan pribadi.</p>
<p class="small">KPI FO/AM/Korwil terdiri dari empat divisi, masing-masing maksimal 25 poin. Komposisi dan bobot disiapkan pengelola; Anda menelusuri kontribusinya melalui rincian KPI dan rekonsiliasi.</p>
