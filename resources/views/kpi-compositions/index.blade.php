<x-app-layout>
<x-slot name="visualTheme">kpi</x-slot>
<x-slot name="header"><div class="kpi-page-heading"><span class="kpi-heading-icon"><x-kpi.icon name="chart" /></span><div class="min-w-0 flex-1"><h2 class="text-xl font-semibold text-gray-900">Komposisi KPI Tugas &amp; Hasil</h2><p class="mt-1 text-sm text-gray-500">Tentukan pembagian penilaian dalam divisi sebelum mengatur indikator dan target.</p></div></div></x-slot>
@php
    $personMode=in_array($role,['staff','kadiv'],true);
    $emptyState=$personMode && !$person;
    $divisionLabel=config('daily_report_fo.score_divisions.'.$division,$person?->division?->name ?? $division);
    $roleLabel=$roles[$role];
    $contextLabel=$person?->name ?? $roleLabel;
    $ctx=['role'=>$role,'month'=>$month->format('Y-m'),'division'=>$division,'user_id'=>$person?->id];
    $canSetResults=auth()->user()->hasAnyRole(['kadiv','superadmin','direktur_utama','direktur_bisnis','direktur_operasional']);
    $stepLinks=[1=>route('kpi-compositions.index',$ctx),2=>!$emptyState && $canSetResults ? ($personMode ? route('user-templates.index',['kind'=>$role,'user_id'=>$person?->id,'month'=>$month->format('Y-m')]) : route('report-templates.index',$ctx)) : null,3=>!$emptyState && $canSetResults ? ($personMode ? route('person-targets.index',['kind'=>$role,'month'=>$month->format('Y-m')]) : route('report-targets.index',$ctx)) : null];
@endphp
<div class="max-w-6xl mx-auto p-4 sm:p-6 space-y-5">
    @include('kpi-settings.alerts')
    @include('kpi-settings.steps',['step'=>1])
    <form method="GET" class="p-5 bg-white border border-gray-200 rounded-xl flex flex-wrap gap-4 items-end" data-composition-filter>
        <label class="text-sm font-medium text-gray-700">Bulan penilaian<input class="block mt-1 border-gray-300 rounded-lg text-sm" type="month" name="month" value="{{ $month->format('Y-m') }}" required></label>
        <label class="text-sm font-medium text-gray-700">Jabatan yang dinilai<select class="block mt-1 border-gray-300 rounded-lg text-sm" name="role" onchange="const person = this.form.elements.namedItem('user_id'); if (person) { person.value = ''; person.disabled = true; } this.form.requestSubmit();">@foreach($roles as $key=>$label)<option value="{{ $key }}" @selected($role===$key)>{{ $label }}</option>@endforeach</select></label>
        @role('superadmin')<label class="text-sm font-medium text-gray-700">Divisi<select class="block mt-1 border-gray-300 rounded-lg text-sm" name="division">@foreach(config('daily_report_fo.score_divisions') as $key=>$label)<option value="{{ $key }}" @selected($division===$key)>{{ $label }}</option>@endforeach</select></label>@endrole
        @if($personMode)<label class="text-sm font-medium text-gray-700">Orang yang dinilai<select class="block mt-1 border-gray-300 rounded-lg text-sm" name="user_id"><option value="">Pilih orang</option>@foreach($people as $p)<option value="{{ $p->id }}" @selected($person?->id===$p->id)>{{ $p->name }}</option>@endforeach</select></label>@endif
        <button class="px-4 py-2 text-sm bg-gray-900 text-white rounded-lg">Tampilkan</button>
    </form>
    @if($emptyState)
        <div class="p-6 bg-white border border-gray-200 rounded-xl" role="status"><h3 class="font-semibold text-gray-900">Belum ada {{ $roleLabel }} aktif yang dapat diatur</h3><p class="mt-2 text-sm text-gray-600">Periksa jabatan, status aktif, dan cakupan divisi pengguna bersama pengelola. Komposisi dapat disimpan setelah penerima tersedia.</p></div>
    @else
    <div class="grid lg:grid-cols-3 gap-5 items-start">
        <form method="POST" action="{{ route('kpi-compositions.save') }}" class="lg:col-span-2 p-5 sm:p-6 bg-white border border-gray-200 rounded-xl space-y-5" x-data="{task:@js(old('task_percent',$setting?->task_percent ?? 0)),num(v){return Number(v).toLocaleString('id-ID',{maximumFractionDigits:2});}}">
            @csrf
            <input type="hidden" name="role" value="{{ $role }}"><input type="hidden" name="month" value="{{ $month->format('Y-m') }}"><input type="hidden" name="division" value="{{ $division }}"><input type="hidden" name="user_id" value="{{ $person?->id }}">
            <div class="flex flex-wrap justify-between gap-3"><div><p class="text-xs uppercase tracking-wide text-gray-500">{{ $divisionLabel }} / {{ $month->translatedFormat('F Y') }}</p><h3 class="mt-1 text-lg font-semibold text-gray-900">{{ $contextLabel }}</h3></div><span class="self-start px-3 py-1 text-xs rounded-full {{ $setting ? 'bg-teal-50 text-teal-800' : 'bg-gray-100 text-gray-600' }}">{{ $setting ? 'Komposisi tersimpan' : 'Belum diatur' }}</span></div>
            @if(!$setting)<p class="p-3 text-sm text-amber-900 bg-amber-50 rounded-lg">Komposisi belum disimpan. Angka di bawah adalah rancangan; periode ini masih memakai perhitungan lama sampai komposisi disimpan.</p>@endif
            <div class="grid sm:grid-cols-2 gap-4">
                <label class="block p-4 bg-teal-50 border border-teal-100 rounded-xl"><span class="font-medium text-teal-900">KPI Tugas</span><span class="block mt-1 text-xs text-teal-800">Porsi dari penugasan dan penilaian tugas.</span><div class="flex gap-2 items-center mt-3"><input class="w-full border-teal-200 rounded-lg text-lg font-semibold" type="number" name="task_percent" x-model="task" min="0" max="100" step="0.01" required><span>%</span></div></label>
                <div class="p-4 bg-gray-50 border border-gray-200 rounded-xl"><p class="font-medium text-gray-800">KPI Hasil</p><p class="mt-1 text-xs text-gray-500">Porsi indikator capaian hasil kerja.</p><p class="mt-4 text-2xl font-semibold text-gray-900"><span x-text="num(100-Number(task))"></span>%</p><p class="text-xs text-gray-500 mt-1">Otomatis: 100% dikurangi porsi Tugas.</p></div>
            </div>
            <div><div class="flex h-3 overflow-hidden bg-gray-200 rounded-full" aria-hidden="true"><div class="bg-teal-600" :style="{width:Math.max(0,Math.min(100,Number(task)||0))+'%'}"></div></div><p class="mt-2 text-xs text-gray-500">Total komposisi dalam divisi: 100%.</p></div>
            <div class="pt-4 border-t border-gray-100 flex flex-wrap gap-4 justify-between items-center"><p class="text-xs text-gray-500">Perubahan berlaku setelah disimpan.</p><button class="px-5 py-2.5 bg-teal-600 text-white font-medium text-sm rounded-lg">Simpan komposisi</button></div>
        </form>
        <aside class="space-y-4">
            <div class="p-5 bg-white border border-gray-200 rounded-xl"><h3 class="font-semibold text-gray-900">Apa arti porsi ini?</h3><p class="mt-2 text-sm text-gray-600">Tugas dan Hasil membentuk 100% penilaian dalam divisi {{ $divisionLabel }}.</p><p class="mt-3 text-sm text-gray-600">{{ $personMode ? 'Penilaian orang ini memakai divisinya sendiri, tanpa dibagi empat.' : 'Untuk FO, AM, dan Korwil, masing-masing dari empat divisi berkontribusi 25% pada nilai akhir.' }}</p></div>
            <div class="p-5 bg-white border border-gray-200 rounded-xl"><h3 class="font-semibold text-gray-900">Setelah menyimpan</h3><ol class="mt-3 space-y-3 text-sm text-gray-600"><li>1. Bagikan porsi Tugas pada tugas yang diberikan.</li><li>2. Bagikan porsi Hasil pada indikator hasil kerja.</li><li>3. Siapkan target dan nilai yang diperlukan.</li></ol><div class="mt-4 flex flex-col gap-2 text-sm text-teal-700">@if($stepLinks[2])<a class="font-medium hover:underline" href="{{ $stepLinks[2] }}">Atur indikator Hasil &rarr;</a>@endif @if($stepLinks[3])<a class="hover:underline" href="{{ $stepLinks[3] }}">Buka Target &amp; Nilai &rarr;</a>@endif<a class="hover:underline" href="{{ route('tasks.create') }}">Buat KPI Tugas &rarr;</a></div></div>
            <details class="p-5 border border-gray-200 rounded-xl bg-white"><summary class="text-sm font-medium text-teal-700 cursor-pointer">Contoh pembagian bobot</summary><p class="mt-3 text-sm text-gray-600">Jika Finance memiliki Tugas 10% dan Hasil 90%, bobot Hasil dapat dibagi 45% + 27% + 18%. Masukkan angka asli tersebut, bukan bobot hasil konversi. Sistem menghitung konversi otomatis.</p></details>
        </aside>
    </div>
    @endif
</div>
</x-app-layout>
