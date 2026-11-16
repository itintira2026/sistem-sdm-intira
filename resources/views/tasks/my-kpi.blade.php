<x-app-layout>
<x-slot name="visualTheme">kpi</x-slot>
<x-slot name="header"><x-kpi.page-heading title="KPI Saya" description="Lihat nilai bulanan dan telusuri riwayat laporan tugas Anda." /></x-slot>
@php
    $tab = $tab ?? 'summary'; $isFinal = $isFinal ?? false;
    $taskDetails = $taskDetails ?? ($composition['task_details'] ?? null);
    $period = ['month'=>$startOfMonth->month, 'year'=>$startOfMonth->year];
    $status = $status ?? 'all'; $search = $search ?? ''; $selectedAssignee = $selectedAssignee ?? null;
    $nav = ['tab'=>$tab, 'status'=>$status];
    $percent = fn($value, $digits=2) => $value === null ? 'Belum lengkap' : number_format($value, $digits).'%';
@endphp
<div class="py-6 sm:py-10"><div class="max-w-5xl px-4 mx-auto space-y-5 sm:px-6 lg:px-8" data-my-kpi>
    @if(session('success'))<p role="status" class="p-4 text-sm text-teal-800 bg-teal-50 rounded-xl">{{ session('success') }}</p>@endif
    @if($errors->any())<div role="alert" class="p-4 text-sm text-red-800 bg-red-50 rounded-xl">{{ $errors->first() }}</div>@endif
    <div class="kpi-history-navigation"><p>Tugas baru dan jadwal mendatang tetap ada di Tugas Saya.</p><a href="{{ route('tasks.my-tasks') }}">Buka Tugas Saya →</a></div>
    <nav class="kpi-month-nav flex items-center justify-between gap-3 p-4 bg-white border border-gray-200 rounded-2xl" aria-label="Bulan KPI dan riwayat">
        <a class="p-2 text-sm text-teal-700" href="{{ route('tasks.my-kpi', $nav + ['month'=>$prevMonth->month, 'year'=>$prevMonth->year]) }}">← <span class="hidden sm:inline">Sebelumnya</span></a>
        <div class="text-center"><p class="font-bold">{{ $startOfMonth->translatedFormat('F Y') }}</p><p class="mt-1 text-xs text-gray-500">Bulan KPI &amp; Riwayat Tugas</p></div>
        <a class="p-2 text-sm text-teal-700" href="{{ route('tasks.my-kpi', $nav + ['month'=>$nextMonth->month, 'year'=>$nextMonth->year]) }}"><span class="hidden sm:inline">Berikutnya</span> →</a>
    </nav>
    <nav class="kpi-personal-tabs" aria-label="Bagian KPI Saya">
        <a href="{{ route('tasks.my-kpi', $period + ['tab'=>'summary']) }}" @if($tab==='summary') aria-current="page" @endif><x-kpi.icon name="chart" />Ringkasan KPI</a>
        <a href="{{ route('tasks.my-kpi', $period + ['tab'=>'history']) }}" @if($tab==='history') aria-current="page" @endif><x-kpi.icon name="history" />Riwayat Tugas</a>
    </nav>
    @if($tab==='history')
        @include('tasks.partials.my-kpi-history', ['returnContext'=>'history'])
    @else
        @include('tasks.partials.my-kpi-summary')
    @endif
</div></div>
</x-app-layout>
