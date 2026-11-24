<x-app-layout>
<x-slot name="visualTheme">kpi</x-slot>
<x-slot name="header"><div class="kpi-page-heading"><span class="kpi-heading-icon"><x-kpi.icon name="task" /></span><div class="min-w-0 flex-1"><h2 class="text-xl font-semibold">Tugas &amp; Bobot Personal</h2><p class="mt-1 text-sm text-gray-500">Pantau penugasan dan kelengkapan bobot pada bulan yang dipilih.</p></div></div></x-slot>
<div class="max-w-7xl mx-auto p-4 sm:p-6 space-y-6" data-assigned-tasks>
    @include('tasks.partials.delegations')
    <div class="flex flex-wrap gap-3 items-center justify-between bg-white border border-gray-200 rounded-xl p-4">
        <a class="text-sm text-teal-700" href="{{ route('tasks.assigned',['month'=>$prevMonth->month,'year'=>$prevMonth->year]) }}">Sebelumnya</a>
        <form method="GET" class="flex flex-wrap gap-2 items-center"><label class="text-sm">Bulan<select name="month" class="ml-2 border-gray-300 rounded-lg">@foreach(range(1,12) as $m)<option value="{{ $m }}" @selected($m===$startOfMonth->month)>{{ \Carbon\Carbon::create(2026,$m,1)->translatedFormat('F') }}</option>@endforeach</select></label><input type="number" name="year" min="2000" max="2100" value="{{ $startOfMonth->year }}" aria-label="Tahun" class="w-24 border-gray-300 rounded-lg">@if($delegatedAccess ?? false)<label class="text-sm">Divisi<select name="division_scope" class="block border-gray-300 rounded-lg">@foreach($delegationDivisions as $grant)<option value="{{ $grant->division_id }}" @selected((int)$divisionScope===(int)$grant->division_id)>{{ $grant->division?->name }}</option>@endforeach</select></label>@endif<button class="px-3 py-2 border rounded-lg text-sm">Tampilkan</button></form>
        <a class="text-sm text-teal-700" href="{{ route('tasks.assigned',['month'=>$nextMonth->month,'year'=>$nextMonth->year]) }}">Berikutnya</a>
        <a href="{{ route('tasks.create') }}" class="px-4 py-2 text-sm bg-teal-600 text-white rounded-lg">Buat Tugas KPI</a>
        <p class="w-full text-xs text-gray-500">{{ $startOfMonth->translatedFormat('F Y') }} berlaku untuk bobot personal, daftar tugas, dan pemantauan pembuat.</p>
    </div>
    <section class="bg-white border border-gray-200 rounded-2xl overflow-hidden">
        <div class="p-5 border-b space-y-3"><h3 class="font-semibold">Bobot Personal</h3><p class="text-sm text-gray-500">Periksa porsi tugas tiap orang. Kadiv mengatur tugas divisinya; Superadmin dapat mengatur lintas divisi. Tombol Atur Bobot Personal membuka rincian tugas dan target.</p>
            <form method="GET" class="flex flex-wrap gap-3">@foreach(request()->except('people_search','people_role','weight_status','people_page') + ['month'=>$startOfMonth->month,'year'=>$startOfMonth->year] as $key=>$value)@if(is_scalar($value))<input type="hidden" name="{{ $key }}" value="{{ $value }}">@endif @endforeach
                <input type="search" name="people_search" value="{{ request('people_search') }}" placeholder="Cari nama penerima" aria-label="Cari nama penerima" class="min-w-0 w-full sm:w-auto sm:flex-1 border-gray-300 rounded-lg">
                <select name="people_role" aria-label="Role penerima" class="border-gray-300 rounded-lg"><option value="">Semua role</option>@foreach(\App\Support\TaskPeople::ROLES as $role=>$label)<option value="{{ $role }}" @selected(request('people_role')===$role)>{{ $label }}</option>@endforeach</select>
                <select name="weight_status" aria-label="Status bobot" class="border-gray-300 rounded-lg"><option value="">Semua status bobot</option>@foreach(['complete'=>'Sesuai','incomplete'=>'Total belum sesuai','unweighted'=>'Bobot belum terisi','missing_composition'=>'Komposisi belum diatur','no_tasks'=>'Belum ada tugas'] as $key=>$label)<option value="{{ $key }}" @selected(request('weight_status')===$key)>{{ $label }}</option>@endforeach</select><button class="px-4 py-2 bg-teal-600 text-white rounded-lg text-sm">Cari</button>
            </form>
        </div>
        <div class="divide-y">@forelse($team as $member)
            @php($row=$weightTotals->get($member->id))
            <article class="p-5 flex flex-wrap justify-between gap-4 items-center"><div class="min-w-0"><h4 class="font-semibold break-words">{{ $member->name }}</h4><p class="mt-1 text-xs text-gray-500">{{ \App\Support\TaskPeople::label($member) }} &middot; {{ $member->division?->name ?? 'Tanpa divisi' }} &middot; {{ $row->jumlah }} tugas aktif</p></div><div class="flex flex-wrap gap-3 items-center">
                <x-kpi.badge :tone="$row->status === 'complete' ? 'success' : ($row->status === 'no_tasks' ? 'neutral' : 'warning')">{{ ['complete'=>'Sesuai','incomplete'=>'Total belum sesuai','unweighted'=>'Bobot belum terisi','missing_composition'=>'Komposisi belum diatur','no_tasks'=>'Belum ada tugas'][$row->status] }}</x-kpi.badge>
                @if($row->jumlah)<p class="text-xs text-gray-600">{{ number_format($row->total,2,',','.') }}% / {{ $row->expected !== null ? number_format($row->expected,2,',','.').'%' : 'belum diatur' }}</p>@endif
                @if(auth()->user()->hasAnyRole(['kadiv','superadmin']) || ($delegatedAccess ?? false))<a class="px-3 py-2 text-sm text-teal-700 border border-teal-200 rounded-lg" href="{{ route('tasks.weight-reinput',['user'=>$member,'month'=>$startOfMonth->format('Y-m'),'division_scope'=>$divisionScope ?? null]) }}">Atur Bobot Personal</a>@endif
            </div></article>
        @empty<p class="p-8 text-sm text-gray-500 text-center">Tidak ada penerima sesuai filter.</p>@endforelse</div>
        <div class="p-4 border-t">{{ $team->links() }}</div>
    </section>
    @if($creators !== null)
    <section class="bg-white border border-gray-200 rounded-2xl overflow-hidden">
        <div class="p-5 border-b space-y-3"><h3 class="font-semibold">Pemantauan Tugas per Pembuat</h3><p class="text-sm text-gray-500">Buka nama pembuat untuk memuat tugasnya. Pembuat dengan tugas tampil lebih dahulu; Kadiv tanpa tugas pada bulan ini tetap ditampilkan di bawah.</p><form method="GET" class="flex gap-3 flex-wrap">@foreach(request()->except('creator_search','creators_page') + ['month'=>$startOfMonth->month,'year'=>$startOfMonth->year] as $key=>$value)@if(is_scalar($value))<input type="hidden" name="{{ $key }}" value="{{ $value }}">@endif @endforeach<input name="creator_search" type="search" value="{{ request('creator_search') }}" placeholder="Cari nama pembuat" aria-label="Cari nama pembuat" class="min-w-0 w-full sm:w-auto sm:flex-1 border-gray-300 rounded-lg"><button class="px-4 py-2 text-sm text-white bg-teal-600 rounded-lg">Cari</button></form></div>
        @forelse($creators->getCollection()->groupBy(fn($creator)=>\App\Support\TaskPeople::creatorLabel($creator).'|'.($creator->month_tasks_count ? 'ada' : 'kosong')) as $group=>$members)
            <div class="p-4 bg-gray-50 border-b"><h4 class="text-sm font-semibold">{{ explode('|',$group)[0] }} {{ str_ends_with($group,'|kosong') ? '- belum ada tugas bulan ini' : '' }}</h4></div>
            @foreach($members as $creator)
                <details class="border-b" data-creator-id="{{ $creator->id }}" x-data="{ loaded:false, loading:false, error:'', html:'', requestId:0, async load(url) { if(this.loading)return; this.loading=true; this.error=''; const version=++this.requestId; try {const response=await fetch(url,{headers:{Accept:'text/html'}}); if(!response.ok || response.redirected)throw Error(); const body=await response.text(); if(version===this.requestId){this.html=body;this.loaded=true;}} catch {this.error='Tugas belum dapat dimuat. Coba lagi.';} finally {this.loading=false;} } }" @toggle="if($el.open && !loaded)load(@js(route('tasks.assigned.creator',['creator'=>$creator,'month'=>$startOfMonth->month,'year'=>$startOfMonth->year])))">
                    <summary class="p-5 cursor-pointer text-sm"><strong>{{ $creator->name }}</strong><span class="ml-2 text-gray-500">{{ $creator->division?->name }} &middot; {{ $creator->month_tasks_count }} tugas {{ !$creator->is_active ? '- Akun nonaktif' : '' }}</span></summary>
                    <p x-show="loading" class="px-5 pb-4 text-sm text-gray-500">Memuat tugas...</p><div x-show="error" class="px-5 pb-4 text-sm text-red-700"><span x-text="error"></span><button type="button" class="ml-2 underline" @click="load(@js(route('tasks.assigned.creator',['creator'=>$creator,'month'=>$startOfMonth->month,'year'=>$startOfMonth->year])))">Coba lagi</button></div>
                    <div x-html="html" @click="const link=$event.target.closest('a'); if(link && link.href.includes('page=')){ $event.preventDefault(); load(link.href); }"></div>
                </details>
            @endforeach
        @empty<p class="p-8 text-sm text-center text-gray-500">Tidak ada pembuat sesuai filter.</p>@endforelse
        <div class="p-4">{{ $creators->links() }}</div>
    </section>
    @endif
    <section class="bg-white border border-gray-200 rounded-2xl overflow-hidden">
        <div class="p-5 border-b space-y-3"><h3 class="font-semibold">Tugas yang Saya Buat</h3><p class="text-sm text-gray-500">Tugas yang Anda buat dan tanggal selesainya berada pada bulan terpilih.</p><form method="GET" class="flex flex-wrap gap-3">@foreach(request()->except('task_search','task_status','tasks_page') + ['month'=>$startOfMonth->month,'year'=>$startOfMonth->year] as $key=>$value)@if(is_scalar($value))<input type="hidden" name="{{ $key }}" value="{{ $value }}">@endif @endforeach<input type="search" name="task_search" value="{{ request('task_search') }}" placeholder="Cari judul tugas" aria-label="Cari judul tugas" class="min-w-0 w-full sm:w-auto sm:flex-1 border-gray-300 rounded-lg"><select name="task_status" aria-label="Status tugas" class="border-gray-300 rounded-lg"><option value="">Semua status</option><option value="active" @selected(request('task_status')==='active')>Aktif</option><option value="frozen" @selected(request('task_status')==='frozen')>Dibekukan</option></select><button class="px-4 py-2 text-sm text-white bg-teal-600 rounded-lg">Cari</button></form></div>
        @include('tasks.partials.assigned-task-cards')
    </section>
</div>
</x-app-layout>
