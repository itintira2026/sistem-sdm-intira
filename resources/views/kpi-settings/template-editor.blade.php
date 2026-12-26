@include('kpi-settings.alerts')
@if(session('new_indicator_id'))<a class="text-sm font-semibold text-teal-700 underline" href="#indicator-{{ session('new_indicator_id') }}">Lihat indikator baru</a>@endif
@include('kpi-settings.steps',['step'=>2])
@include('kpi-settings.filter-'.$mode)
@if($personMode && ($canCreateIndicator ?? false))@include('kpi-settings.create-indicator')@endif
@php($templateState=\App\Support\KpiTemplateStatus::counts($draftCount,$activeCount))
<div data-result-editor x-data="kpiResultEditor({budget:@js($resultBudget),hasComposition:@js((bool)$compositionSetting)})" class="space-y-4">
<section class="p-5 bg-white border border-gray-200 rounded-xl space-y-4">
    <div class="flex flex-wrap gap-4 justify-between items-start">
        <div><p class="text-xs font-medium uppercase tracking-wide text-gray-500">Konteks penilaian</p><h2 class="mt-1 font-semibold text-gray-900">{{ $contextLabel }}</h2><p class="text-sm text-gray-500">{{ $divisionLabel }} · {{ $month->translatedFormat('F Y') }}</p></div>
        <div class="flex gap-2 text-xs"><span class="px-3 py-1 bg-gray-100 rounded-full">{{ $draftCount }} draf</span><span class="px-3 py-1 bg-green-50 text-green-800 rounded-full">{{ $activeCount }} aktif</span></div>
    </div>
    <div data-template-state><x-kpi.badge :tone="$templateState['tone']">{{ $templateState['label'] }}</x-kpi.badge><p class="mt-2 text-sm text-gray-600">{{ $templateState['description'] }}</p></div>
    <div class="p-4 bg-teal-50 border border-teal-100 rounded-lg text-sm text-teal-900"><strong>Porsi KPI Hasil: {{ $resultBudget }}% dalam divisi.</strong><p class="mt-1">Bagi porsi ini ke indikator yang dinilai. Contoh porsi Hasil 90%: bobot 45% + 27% + 18%. Masukkan bobot asli; konversi dihitung sistem.</p>
        @if(!$compositionSetting)<p class="mt-2 text-xs">Komposisi belum diatur. Halaman memakai aturan lama dengan acuan Hasil 100%. <a class="underline font-medium" href="{{ $stepLinks[1] }}">Lihat komposisi</a>.</p>@endif
    </div>
    <div class="flex flex-wrap gap-3 items-center">
        <form method="POST" action="{{ route($routePrefix.'.copy') }}">@csrf @foreach($ctx as $k=>$v)<input type="hidden" name="{{ $k }}" value="{{ $v }}">@endforeach<button {{ $editable ? '' : 'disabled' }} class="px-3 py-2 text-sm border border-gray-300 rounded-lg disabled:opacity-40">Salin bulan lalu</button></form>
        <form method="POST" action="{{ route($routePrefix.'.activate') }}" onsubmit="return confirm('Aktifkan dan kunci template bagian ini untuk bulan ini?')">@csrf @foreach($ctx as $k=>$v)<input type="hidden" name="{{ $k }}" value="{{ $v }}">@endforeach<button data-activate-template :disabled="@js(!$editable || $draftCount===0) || dirty || !summary.valid" {{ $editable && $draftCount>0 ? '' : 'disabled' }} class="px-3 py-2 text-sm bg-teal-600 text-white rounded-lg disabled:opacity-40">Aktifkan draf</button></form>
        @if($isSuperadmin)<form method="POST" action="{{ route($routePrefix.'.reopen') }}" onsubmit="return confirm('Buka kunci semua item aktif bagian ini?')">@csrf @foreach($ctx as $k=>$v)<input type="hidden" name="{{ $k }}" value="{{ $v }}">@endforeach<button {{ $activeCount>0 ? '' : 'disabled' }} class="px-3 py-2 text-sm text-red-700 border border-red-200 rounded-lg disabled:opacity-40">Buka kunci</button></form>@endif
        <p class="text-xs text-gray-500">Simpan draf untuk menyimpan perubahan. Aktifkan agar indikator digunakan dalam perhitungan.</p>
    </div>
    @if(!$editable)<p class="text-sm text-amber-800">Periode ini hanya bisa dilihat. Perubahan bulan lewat mengikuti kewenangan yang berlaku.</p>@endif
</section>
    <div class="sticky top-0 z-20 p-4 bg-white border border-gray-200 rounded-xl shadow-sm space-y-2" aria-live="polite" data-weight-summary>
        <div class="grid grid-cols-3 gap-3 text-sm"><div><p class="text-xs text-gray-500">Porsi Hasil</p><strong>{{ $resultBudget }}%</strong></div><div><p class="text-xs text-gray-500">Bobot terpakai</p><strong><span data-weight-total x-text="number(summary.total)">—</span>%</strong></div><div><p class="text-xs text-gray-500" x-text="summary.remaining < 0 ? 'Kelebihan' : 'Sisa bobot'">Sisa bobot</p><strong><span data-weight-remaining x-text="number(Math.abs(summary.remaining))">—</span>%</strong></div></div>
        <p class="text-sm" :class="summary.valid ? 'text-teal-800' : 'text-amber-800'" x-text="summary.message"></p>
        <p class="text-xs text-amber-800" x-show="dirty" x-cloak>Perubahan belum disimpan. Simpan perubahan draf terlebih dahulu sebelum mengaktifkan.</p>
    </div>
<form method="POST" action="{{ route($routePrefix.'.save') }}" data-template-save @input="changed($event)" @change="changed($event)" @invalid.capture="$event.target.closest('details')?.setAttribute('open','')" class="space-y-4 pb-20">
    @csrf @foreach($ctx as $k=>$v)<input type="hidden" name="{{ $k }}" value="{{ $v }}">@endforeach
    <template x-for="id in selectionOrder" :key="id"><input type="hidden" name="selection_order[]" :value="id"></template>
    @if($fields->isNotEmpty())<p class="text-xs text-gray-500">Setelah draf disimpan, indikator yang digunakan dan masuk KPI tampil lebih dahulu, lalu indikator pendukung. Pilihan yang baru dicentang naik dalam kelompoknya.</p>@endif
    @forelse($fields as $field) @include('kpi-settings.indicator')
    @empty<div class="p-8 bg-white border border-dashed border-gray-300 rounded-xl text-center"><p class="font-medium text-gray-800">Belum ada indikator yang tersedia</p><p class="mt-2 text-sm text-gray-500">@if($personMode && ($isDirector ?? false))@if($canCreateIndicator ?? false)Gunakan Tambah Indikator untuk membuat baru. @endif Untuk perubahan master indikator, hubungi Superadmin.@else Indikator mengikuti master dan divisi penilaian. Lengkapi indikator yang sesuai sebelum menyusun template ini.@endif</p></div>@endforelse
    <div class="kpi-mobile-flow kpi-form-actions sticky bottom-2 z-20 p-4 bg-white border border-gray-200 rounded-xl shadow-sm space-y-3" aria-live="polite">
        <div class="flex flex-wrap justify-between gap-4 items-center">
            <div class="grid grid-cols-3 gap-5 text-sm">
                <div><p class="text-xs text-gray-500">Porsi Hasil</p><p class="font-semibold">{{ $resultBudget }}%</p></div>
                <div><p class="text-xs text-gray-500">Bobot terisi</p><p class="font-semibold"><span x-text="number(summary.total)">0</span>%</p></div>
                <div><p class="text-xs text-gray-500" x-text="summary.remaining<0 ? 'Kelebihan' : 'Sisa bobot'"></p><p class="font-semibold"><span x-text="number(Math.abs(summary.remaining))"></span>%</p></div>
            </div>
            @if($editable && $fields->isNotEmpty())<button class="px-5 py-2.5 text-sm font-medium bg-teal-600 text-white rounded-lg">Simpan draf</button>@endif
        </div>
        <p class="text-xs text-gray-600" x-text="summary.message"></p>
    </div>
</form>
</div>
