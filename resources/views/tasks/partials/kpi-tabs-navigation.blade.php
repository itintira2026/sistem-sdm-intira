@php
    $routeParams = $routeParams ?? [];
    $routeArgs = array_merge($routeParams, ['month' => $month, 'year' => $year]);
    $tabNames = ['summary' => 'Ringkasan KPI', 'history' => 'Riwayat Tugas', 'additional' => 'Tugas Tambahan'];
@endphp
<nav class="kpi-month-nav flex items-center justify-between gap-3 p-4 bg-white border border-gray-200 rounded-2xl" aria-label="Bulan KPI dan riwayat">
    <a class="p-2 text-sm text-teal-700" href="{{ route($pageRoute, array_merge($routeArgs, ['tab' => $tab, 'month' => $prevMonth->month, 'year' => $prevMonth->year])) }}">← <span class="hidden sm:inline">Sebelumnya</span></a>
    <div class="text-center"><p class="font-bold">{{ $startOfMonth->translatedFormat('F Y') }}</p><p class="mt-1 text-xs text-gray-500">KPI dan aktivitas bulan ini</p></div>
    <a class="p-2 text-sm text-teal-700" href="{{ route($pageRoute, array_merge($routeArgs, ['tab' => $tab, 'month' => $nextMonth->month, 'year' => $nextMonth->year])) }}"><span class="hidden sm:inline">Berikutnya</span> →</a>
</nav>
<nav class="kpi-personal-tabs" aria-label="Bagian KPI">
    @foreach ($tabNames as $key => $label)
        <a href="{{ route($pageRoute, array_merge($routeArgs, ['tab' => $key])) }}" @if($tab === $key) aria-current="page" @endif>
            <x-kpi.icon :name="match($key) { 'summary' => 'chart', 'history' => 'history', default => 'task' }" />{{ $label }}
        </a>
    @endforeach
</nav>
