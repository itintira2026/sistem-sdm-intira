<!doctype html><html lang="id"><head><meta charset="utf-8"><title>Modul Pengguna {{ $label }}</title>
<style>
@page { margin: 46pt 46pt 51pt; }
body { font-family: 'DejaVu Sans',sans-serif; color:#243746; font-size:11pt; line-height:1.43; }
h1 { font-size:24pt; line-height:1.2; color:#0f5c58; margin:12pt 0; } h2 { font-size:17pt; color:#0f5c58; margin:10pt 0; line-height:1.3; } h3 { font-size:12pt; color:#163f4a; margin:10pt 0 5pt; }
h1,h2,h3 { page-break-after:avoid; }
p { margin:5pt 0 9pt; } ul,ol { margin:5pt 0 10pt; padding-left:19pt; } li { margin-bottom:5pt; }
.cover { padding-top:70pt; } .cover img { width:210pt; margin-bottom:55pt; } .cover h1 { font-size:35pt; } .cover .role { font-size:26pt; color:#203f4b; margin:12pt 0 32pt; }
.eyebrow { font-size:9pt; text-transform:uppercase; color:#557376; letter-spacing:1pt; } .lead { color:#4e6570; }
.chapter,.image-page,.intro,.toc,.reference { page-break-before:always; }
.note { padding:10pt 12pt; border-left:3pt solid #11998a; background:#edf8f5; margin:12pt 0; }
.step { margin-bottom:11pt; page-break-inside:avoid; } .step h3 { border-bottom:1pt solid #deebe9; padding-bottom:5pt; }
.number { color:#0d8178; } .menu { font-size:10pt; color:#47716d; } a { color:#087b71; text-decoration:none; }
.data { border-collapse:collapse; width:100%; margin:8pt 0 12pt; table-layout:fixed; } .data th { background:#e6f3f0; font-weight:bold; } .data th,.data td { border:1pt solid #d5e2e0; padding:7pt; text-align:left; vertical-align:top; overflow-wrap:break-word; } .data tr { page-break-inside:avoid; }
.diagram { width:100%; border-collapse:separate; border-spacing:5pt; margin:12pt 0; table-layout:fixed; } .diagram td { background:#ecf6f3; border:1pt solid #abd5cb; padding:9pt; text-align:center; } .diagram .arrow { width:18pt; border:0; background:white; padding:0; color:#0f766e; } .diagram .muted { background:#f3f5f7; border-color:#cdd5db; }
.shot { width:100%; max-height:465pt; object-fit:contain; border:1pt solid #dce6e5; } .shot-history { max-height:410pt; } .shot-narrow { width:70%; max-height:390pt; } .caption { font-size:10pt; color:#587078; }
.toc a { display:block; font-size:10pt; line-height:1.25; padding:3pt 0; border-bottom:1pt solid #edf1f1; } .small { font-size:10pt; }
.case h1 { font-size:20pt; } .case .step { page-break-inside:auto; margin-bottom:5pt; } .case { line-height:1.32; }
.case h3 { font-size:11pt; margin:7pt 0 3pt; padding-bottom:3pt; } .case p { margin:3pt 0 6pt; } .case li { margin-bottom:3pt; } .case .data th,.case .data td { padding:5pt; }
</style></head><body>
<div class="cover"><img src="{{ \App\Support\GuidePdfDocument::image('public/assets/logo-intira.png') }}" alt="INTIRA"><p class="eyebrow">Sistem SDM INTIRA</p><h1>Modul Pengguna</h1><p class="role">{{ $label }}</p><p class="lead">Langkah kerja, alur keputusan,<br>dan contoh penggunaan sistem.</p><p>Versi {{ $version }}<br>Diperbarui {{ $date }}</p><div class="note">Panduan sesuai peran {{ $label }}. Semua nama dan angka pada gambar merupakan data contoh.</div></div>
<div class="toc"><h1>Daftar isi</h1><p>Klik judul untuk menuju bagian yang dibutuhkan.</p><a href="#mulai">Mulai dari alur kerja Anda</a>
@foreach($chapters as $index=>$chapter)
@if($index===count(array_filter($chapters,fn($c)=>!$c['appendix'])))<h3>Contoh pengaturan dan kondisi khusus</h3>@endif
<a href="#{{ $chapter['flow']['slug'] }}">{{ $index+1 }}. {{ $chapter['flow']['title'] }}</a>
@endforeach
<a href="#cek-akhir">Pemeriksaan akhir dan bantuan</a>@if($references)<a href="#referensi">Lampiran: arti pengaturan dan batas dukungan</a>@endif</div>
<div class="intro" id="mulai"><p class="eyebrow">Mulai di sini</p><h1>Alur kerja {{ $label }}</h1>
@if($role==='fo')
<p>Buka sidebar bagian pekerjaan Anda. Gunakan <b>Tugas Saya</b> untuk penugasan KPI, <b>Laporan FO</b> untuk laporan per slot, dan <b>KPI Saya</b> untuk memeriksa nilainya.</p>
<h3>Tugas yang Anda isi sendiri</h3><table class="diagram"><tr><td>Buka tugas<br>dan isi bukti</td><td class="arrow">→</td><td>Kirim<br>Menunggu AM</td><td class="arrow">→</td><td>Diterima /<br>Tidak diterima</td></tr></table>
<div class="note">Koreksi hanya pada hari pengisian yang sama dan sebelum keputusan, selama periode masih memungkinkan. Keputusan bersifat final. Tugas Tidak diterima tidak dikirim ulang melalui pengisian biasa.</div>
<h3>Tugas yang diisi atasan</h3><table class="diagram"><tr><td>AM mengisi hasil FO</td><td class="arrow">→</td><td>AM mengirim keputusan final</td><td class="arrow">→</td><td>Riwayat dan nilai tetap milik FO</td></tr></table>
<h3>Laporan FO per slot</h3><table class="diagram"><tr><td>FO mengirim laporan slot</td><td class="arrow">→</td><td>AM memeriksa</td><td class="arrow">→</td><td>Korwil memutuskan</td></tr><tr><td colspan="5" class="muted">Ditolak → perbaiki dan kirim ulang dalam jendela 72 jam sesuai modul. Korwil juga dapat memberi keputusan langsung sesuai akses.</td></tr></table>
<p>Tugas KPI dan Laporan FO memiliki alur berbeda. Jangan memakai aturan kirim ulang Laporan FO untuk Tugas KPI.</p>
@elseif(in_array($role,['am','korwil'],true))
@include('guide-modules.pdf.operational-intro')
@elseif($role==='direktur')
@include('guide-modules.pdf.director-intro')
@elseif($role==='staff')
@include('guide-modules.pdf.staff-intro')
@elseif($role==='superadmin')
@include('guide-modules.pdf.admin-intro')
@else
<p>Siapkan bulan dan komposisi terlebih dahulu. Gunakan dua jalur penilaian sesuai kebutuhan pekerjaan divisi.</p>
<table class="diagram"><tr><td>Komposisi dalam divisi<br>Tugas 40 / Hasil 60</td><td class="arrow">→</td><td>Tugas: buat, bagi bobot, pilih penerima</td><td class="arrow">→</td><td>Isi → putuskan → pantau</td></tr><tr><td>Komposisi yang sama</td><td class="arrow">→</td><td>Hasil: field → template → aktifkan</td><td class="arrow">→</td><td>Unduh template → isi → unggah → pantau</td></tr></table>
<h3>Contoh angka yang konsisten</h3>
@include('guide-modules.pdf.table',['table'=>['headers'=>['Bagian','Bobot asli dalam divisi','Contoh capaian / kontribusi'], 'rows'=>[['Tugas','24 + 16 = 40','80% × 40 = 32'],['Hasil','36 + 24 = 60','90% × 60 = 54'],['Total divisi','100','32 + 54 = 86%'],['FO/AM/Korwil','Maksimal 25 poin per divisi','86% × 25 = 21,5 poin']]]])
<div class="note">Masukkan 40 dan 60 pada konteks dalam divisi. Jika empat divisi memiliki capaian contoh yang sama, total KPI 4 × 21,5 = 86%. Staff dan Kadiv memakai divisi sendiri tanpa pembagian empat.</div>
<p>Manager tanpa role Korwil adalah AM. Manager dengan tambahan role Korwil mengikuti jalur Korwil. Anda mengatur dan menilai sesuai kewenangan divisi.</p>
@endif
</div>
@foreach($chapters as $index=>$chapter)
@php($flow=$chapter['flow'])
<div class="chapter {{ $chapter['appendix'] ? 'case' : '' }}" id="{{ $flow['slug'] }}"><p class="eyebrow">{{ $chapter['appendix'] ? 'Contoh pengaturan' : 'Langkah kerja' }} · {{ $index+1 }}</p><h1>{{ $flow['title'] }}</h1><p class="lead">{{ $flow['summary'] }}</p>
@if($flow['before'])<h3>Sebelum mulai</h3><ul>@foreach($flow['before'] as $text)<li>{{ $text }}</li>@endforeach</ul>@endif
@foreach($flow['steps'] as $i=>$step)<div class="step"><h3><span class="number">{{ $i+1 }}.</span> {{ $step['title'] }}</h3>@if($step['menu'])<p class="menu">Menu: {{ is_array($step['menu']) ? implode(', ', $step['menu']) : $step['menu'] }}</p>@endif<p>{{ $step['action'] }}</p>
@if($step['conditions'])<ul>@foreach($step['conditions'] as $text)<li>{{ $text }}</li>@endforeach</ul>@endif
@if($step['settings'])@include('guide-modules.pdf.table',['table'=>['headers'=>['Pengaturan','Isi / pilihan'],'rows'=>$step['settings']]])@endif
@if($step['branches'])<ul>@foreach($step['branches'] as $text)<li>{{ $text }}</li>@endforeach</ul>@endif
@if($step['table'])@include('guide-modules.pdf.table',['table'=>$step['table']])@endif</div>@endforeach
@if($flow['outcomes'])<h3>Setelah selesai</h3><ul>@foreach($flow['outcomes'] as $text)<li>{{ $text }}</li>@endforeach</ul>@endif
@if($flow['problems'])<h3>Jika menemui kendala</h3>@foreach($flow['problems'] as $problem)<div class="step"><b>{{ $problem['condition'] }}</b><p>{{ $problem['action'] }}</p></div>@endforeach
@endif
</div>
@foreach(array_merge($chapter['image'] ? [$chapter['image']] : [], $chapter['extraImages'] ?? []) as $shot)<div class="image-page"><p class="eyebrow">Contoh tampilan · {{ $index+1 }}</p><h2>{{ $shot['title'] }}</h2><p class="caption">Panel aplikasi saat ini, menggunakan data contoh. Nomor pada gambar mengikuti langkah di bawah.</p><div style="text-align:center"><img class="shot {{ str_ends_with($shot['file'], '-task-history') ? 'shot-history' : '' }} {{ $shot['file']==='fo-report' ? 'shot-narrow' : '' }}" src="{{ \App\Support\GuidePdfDocument::image('docs/modul-pengguna/gambar/'.$shot['file'].'.png') }}"></div><ol>@foreach($shot['cues'] as $text)<li>{{ $text }}</li>@endforeach</ol>@if($shot['file']==='my-kpi')<p class="caption">Contoh total 86% mengasumsikan seluruh divisi lengkap: porsi Tugas 40 dengan capaian 80%, Hasil 60 dengan capaian 90%. Baris tugas menampilkan sebagian rincian, bukan seluruh penyusun total.</p>@endif</div>@endforeach
@endforeach
<div class="chapter" id="cek-akhir"><h1>Pemeriksaan akhir</h1>
@if($role==='fo')<ol><li>Pastikan bulan, tanggal, dan tugas yang dipilih benar.</li><li>Periksa siapa pengisi tugas: Anda atau atasan.</li><li>Setelah mengirim tugas, pantau keputusan AM. Diterima belum selalu berarti target angka tercapai.</li><li>Jika nilai 0, periksa input, keputusan, target, dan hari kerja. Jika Belum lengkap, minta pengelola memeriksa komposisi, bobot, serta data Hasil.</li><li>Jika laporan slot ditolak, baca alasan dan batas waktu perbaikan pada halaman Laporan FO.</li></ol>
@elseif(in_array($role,['am','korwil'],true))
<ol><li>Periksa tanggal, cabang, dan pemilik tugas sebelum memilih penerima.</li><li>Bedakan Penilaian Tugas (laporan diisi bawahan) dengan Isi Penilaian Bawahan (atasan mengisi langsung).</li><li>Keputusan Tugas KPI langsung final. Tidak ada tahap checked untuk tugas ini.</li><li>Pada Validasi FO, {{ $role==='am'?'AM memeriksa laporan, lalu Korwil memberi keputusan akhir.':'Korwil memberi keputusan akhir Disetujui/Ditolak pada Laporan FO.' }} Ikuti jendela tindakan yang ditampilkan.</li><li>Selesaikan Tugas Saya dan laporan harian pribadi secara terpisah dari penilaian bawahan.</li><li>Jika nilai 0, telusuri keputusan dan target; jika Belum lengkap, koordinasikan komposisi, bobot, serta data Hasil dengan Kadiv/pengelola.</li></ol>
@elseif($role==='staff')
<ol><li>Pastikan bulan, periode, pemilik, dan pengisi tugas benar. Tugas yang diisi atasan dipantau dari akun Staff.</li><li>Kirim tugas yang diisi sendiri, lalu pantau penerimaan Kadiv. Diterima tidak otomatis berarti target angka terpenuhi.</li><li>Simpan laporan harian pribadi secara terpisah. Ikuti jenis serta batas lampiran pada form.</li><li>KPI Staff memakai divisi sendiri tanpa dibagi empat. Bedakan nilai 0 dengan Belum lengkap melalui rincian Tugas dan Hasil.</li><li>Gunakan pemantauan/rekonsiliasi sesuai akses. Jika ada kesalahan, sampaikan periode dan rincian kepada Kadiv/pengelola.</li><li>Koreksi tugas yang sudah final memerlukan pemeriksaan administratif; jangan memakai aturan kirim ulang Laporan FO untuk tugas Staff.</li></ol>
@elseif($role==='superadmin')
<ol><li>Periksa role, divisi, cabang, bulan, dan cakupan pengguna sebelum mengubah pengaturan.</li><li>Kalender harus berisi tanggal yang memang wajib dinilai. Untuk operasional mulai tanggal 16, jangan menandai tanggal 15 jika hanya persiapan.</li><li>Cocokkan total bobot Tugas dan Hasil dengan komposisi. Pastikan template aktif serta target/nilai/batas dan pembanding lengkap.</li><li>Periksa antrean keputusan dan bedakan Tugas KPI dari Validasi Laporan FO. Telusuri sumber nilai sebelum koreksi.</li><li>Jika bulan final, buka final dahulu. Koreksi dengan alasan wajib, periksa audit serta hasil, lalu finalkan kembali bila sudah memenuhi syarat.</li><li>Periksa bukti sebelum menghapus lampiran atau memulihkan tugas. Pastikan role serta versi PDF benar saat mengganti modul panduan.</li></ol>
@elseif($role==='direktur')
<ol><li>Pastikan Kadiv, divisi, bulan, serta daftar penerima tugas sudah benar. Komposisi Direktur hanya mengatur Kadiv.</li><li>Periksa bobot Tugas dan Hasil terhadap komposisi Kadiv; gunakan angka asli dalam divisi.</li><li>Gunakan Template per Orang dan Target &amp; Nilai per Orang untuk KPI Hasil Kadiv. Simpan dan aktifkan draf sebelum mengunduh template baru.</li><li>Periksa keputusan tugas Kadiv/Korwil serta sumber data sebelum menyimpulkan total KPI.</li><li>Telusuri nilai 0 dan status Belum lengkap melalui rincian rekonsiliasi; porsi kosong tidak dibagikan ulang.</li><li>Finalisasi, membuka bulan final, serta membuka indikator aktif yang terkunci dilakukan Superadmin sesuai prosedur.</li></ol>
@else<ol><li>Gunakan bulan dan divisi yang sama untuk komposisi, tugas, template, dan unggahan.</li><li>Pastikan total bobot tugas sesuai porsi Tugas, dan indikator Hasil sesuai porsi Hasil. Periksa penyesuaian personal bila digunakan.</li><li>Simpan dan aktifkan indikator sebelum mengunduh template Target &amp; Nilai.</li><li>Periksa target/batas, sumber data, pembanding, serta cakupan orang/cabang.</li><li>Periksa rekonsiliasi. Jangan memaksa jumlah menjadi 100 dengan membagikan ulang bobot dari data kosong.</li><li>Keputusan tugas final dan bulan final memerlukan prosedur koreksi administratif jika ada kesalahan.</li></ol>@endif
<h3>Mengunduh panduan lagi</h3><p>Login → Panduan Sistem → pilih Unduh Modul {{ $label }}. File yang disajikan adalah versi aktif. Simpan salinan jika memerlukan referensi versi lama.</p><h3>Jika masih membutuhkan bantuan</h3><p>Sampaikan menu, bulan, judul tugas/indikator, status, dan pesan kesalahan kepada pengelola. Jangan membagikan kata sandi. Panduan daring di Panduan Sistem menyediakan alur dan contoh lebih lanjut sesuai role Anda.</p></div>
@if($references)<div class="reference" id="referensi"><p class="eyebrow">Lampiran</p><h1>Arti pengaturan dan batas dukungan</h1><p>Gunakan bagian ini saat perlu memeriksa pilihan lanjutan. Langkah pengaturan utama tetap ada pada contoh kasus sebelumnya.</p>
@foreach($references as $topic)<h2>{{ $topic['title'] }}</h2>@foreach($topic['blocks'] as $block)<h3>{{ $block['title'] }}</h3>@foreach($block['paragraphs'] ?? [] as $text)<p>{{ $text }}</p>@endforeach @if(!empty($block['steps']))<ol>@foreach($block['steps'] as $text)<li>{{ $text }}</li>@endforeach</ol>@endif @if(!empty($block['table']))@include('guide-modules.pdf.table',['table'=>$block['table']])@endif @if(!empty($block['note']))<div class="note">{{ $block['note'] }}</div>@endif @endforeach @endforeach</div>@endif
</body></html>
