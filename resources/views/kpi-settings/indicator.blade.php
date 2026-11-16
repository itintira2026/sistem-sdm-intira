@php
    $item=$items->get($field->id); $locked=$item && $item->isActivated();
    $dis=$locked || !$editable ? 'disabled' : ''; $n="items[{$field->id}]";
    $indicatorOptions=[
        'formula'=>$item?->formula ?? '', 'direction'=>$item?->direction ?? '', 'collect'=>$item?->collect_mode ?? '',
        'level'=>$personMode ? 'user' : ($item?->level ?? ''), 'autoSource'=>$item?->auto_source ?? '', 'rollup'=>$item?->rollup ?? 'self',
        'master'=>['formula'=>$field->formula,'direction'=>$field->direction,'collect'=>$field->collect_mode,'level'=>$field->level,'source'=>$field->input_source],
    ];
    $advanced=['direction'=>['Arah penilaian','Tentukan apakah capaian yang lebih besar atau lebih kecil lebih baik.'],
        'collect_mode'=>['Cara menggabungkan nilai','Jumlahkan nilai dalam periode atau gunakan nilai terakhir, sesuai kebutuhan indikator.'],
        'limit'=>['Batas penilaian','Untuk metode ambang atau lulus/gagal. Kosong berarti memakai batas dari unggahan, sesuai aturan indikator.'],
        'limit_mode'=>['Bentuk batas','Angka tetap atau persentase dari indikator pembanding.'],
        'limit_base'=>['Indikator pembanding','Digunakan bila batas berupa persentase dari indikator lain.'],
        'rollup'=>['Data yang digunakan','Data orang ini, bawahan, atau seluruh FO sesuai pilihan yang tersedia.'],
        'auto_source'=>['Sumber otomatis','Kepatuhan otomatis hanya berlaku untuk indikator angka dengan metode rasio.']];
    if(!$personMode) $advanced=['level'=>['Tingkat data','Tentukan apakah target disiapkan per orang atau per cabang.']]+$advanced;
@endphp
<article id="indicator-{{ $field->id }}" data-field-row data-field-id="{{ $field->id }}" class="bg-white border border-gray-200 rounded-xl overflow-hidden {{ session('new_indicator_id')==$field->id ? 'ring-2 ring-teal-500' : '' }}" x-data="kpiResultIndicator(@js($indicatorOptions))">
    <div class="px-5 py-4 flex flex-wrap justify-between items-start gap-2 border-b border-gray-100">
        <div><h3 class="font-semibold text-gray-900">{{ $field->name }}</h3><p class="mt-1 text-xs text-gray-500"><span x-text="sourceLabel"></span> · {{ $field->category?->name ?? 'Tanpa kategori' }}</p></div>
        <span class="px-2 py-1 text-xs rounded-md {{ $locked ? 'text-green-800 bg-green-50' : 'text-gray-600 bg-gray-100' }}">{{ $locked ? 'Aktif · terkunci' : ($item ? 'Draf' : 'Belum digunakan') }}</span>
    </div>
    @if($field->archived_at)<p class="px-5 pt-3 text-xs text-amber-800"><strong>Diarsipkan dari katalog.</strong> Tetap digunakan pada template ini. Tidak ditawarkan untuk pilihan baru atau salin bulan berikutnya.</p>@endif
    <div class="p-5 grid gap-4 sm:grid-cols-2 xl:grid-cols-4 items-start">
        <label class="flex items-start gap-2 text-sm">@include('kpi-settings.control',['control'=>'use'])<span>Gunakan indikator<span class="block mt-1 text-xs text-gray-500">Masukkan ke template periode ini.</span></span></label>
        <label class="flex items-start gap-2 text-sm">@include('kpi-settings.control',['control'=>'kpi'])<span>Masuk penilaian KPI<span class="block mt-1 text-xs text-gray-500">Berkontribusi pada nilai. Aktifkan juga “Gunakan indikator”.</span></span></label>
        <label class="block text-sm font-medium text-gray-700">Bobot asli (%)<div class="mt-1">@include('kpi-settings.control',['control'=>'weight'])</div><span class="block mt-1 text-xs font-normal text-gray-500">Porsi indikator dalam divisi, sebelum konversi otomatis.</span></label>
        <label class="block text-sm font-medium text-gray-700">Metode penilaian<div class="mt-1">@include('kpi-settings.control',['control'=>'formula'])</div></label>
    </div>
    <div class="mx-5 mb-4 px-4 py-3 bg-gray-50 rounded-lg text-sm">
        <p class="font-medium text-gray-800" x-text="method[0]"></p><p class="mt-1 text-gray-600" x-text="method[1]"></p>
        <p class="mt-1 text-xs text-gray-500" x-text="example"></p>
        <p x-show="unsupported" x-cloak class="mt-2 text-xs text-amber-800">Pilihan ini belum didukung oleh perhitungan KPI saat ini. Perubahan tampilan tidak menambahkan dukungan perhitungannya.</p>
    </div>
    <details class="border-t border-gray-100">
        <summary class="px-5 py-3 text-sm font-medium text-teal-700 cursor-pointer">Pengaturan lanjutan <span class="font-normal text-gray-500">· sumber data, penggabungan, dan batas</span></summary>
        <div class="p-5 pt-1 space-y-4">
            <p class="text-xs text-gray-500">“Ikuti pengaturan awal” menggunakan aturan indikator: <span x-text="effectiveLevel==='branch' ? 'per cabang' : 'per orang'"></span>, <span x-text="effectiveCollect==='latest' ? 'nilai terakhir' : 'nilai dijumlahkan'"></span>, <span x-text="effectiveDirection==='lower_better' ? 'makin kecil lebih baik' : 'makin besar lebih baik'"></span>. Kode indikator: <code>{{ $field->code }}</code>.</p>
            <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                @foreach($advanced as $control=>[$label,$hint])
                    <label class="block text-sm font-medium text-gray-700">{{ $label }}<div class="mt-1">@include('kpi-settings.control')</div><span class="block mt-1 text-xs font-normal text-gray-500">{{ $hint }}</span></label>
                @endforeach
            </div>
            <p class="text-xs text-gray-500">Target dan nilai capaian diisi pada tahap <strong>Target &amp; Nilai</strong>. Angka persen ditulis sebagai angka: 10 untuk 10%.</p>
        </div>
    </details>
</article>
