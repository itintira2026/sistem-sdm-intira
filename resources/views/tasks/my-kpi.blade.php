<x-app-layout>
    <x-slot name="visualTheme">kpi</x-slot>
    <x-slot name="header"><x-kpi.page-heading title="KPI Saya" description="Lihat ringkasan KPI, riwayat laporan, dan Tugas Tambahan Anda." /></x-slot>
    @php
        $tab = $tab ?? 'summary';
        $isFinal = $isFinal ?? false;
        $taskDetails = $taskDetails ?? ($composition['task_details'] ?? null);
        $period = ['month' => $startOfMonth->month, 'year' => $startOfMonth->year];
        $status = $status ?? 'all';
        $search = $search ?? '';
        $selectedAssignee = $selectedAssignee ?? null;
        $percent = fn ($value, $digits = 2) => $value === null ? 'Belum lengkap' : number_format($value, $digits) . '%';
    @endphp
    <div class="py-6 sm:py-10">
        <div class="max-w-5xl px-4 mx-auto space-y-5 sm:px-6 lg:px-8" data-my-kpi>
            @if (session('success'))<p role="status" class="p-4 text-sm text-teal-800 bg-teal-50 rounded-xl">{{ session('success') }}</p>@endif
            @if ($errors->any())<div role="alert" class="p-4 text-sm text-red-800 bg-red-50 rounded-xl">{{ $errors->first() }}</div>@endif
            <div class="kpi-history-navigation"><p>Tugas baru dan jadwal mendatang tetap ada di Tugas Saya.</p><a href="{{ route('tasks.my-tasks') }}">Buka Tugas Saya →</a></div>
            @include('tasks.partials.kpi-tabs-navigation', ['pageRoute' => 'tasks.my-kpi', 'routeParams' => [], 'month' => $month, 'year' => $year])
            @if ($tab === 'history')
                @include('tasks.partials.my-kpi-history', ['historyRoute' => 'tasks.my-kpi', 'historyRouteParams' => [], 'historyReadOnly' => false])
            @elseif ($tab === 'additional')
                @include('tasks.partials.my-kpi-additional', ['manageAdditionalUrl' => route('tasks.my-tasks', $period)])
            @else
                @include('tasks.partials.my-kpi-summary', ['historyUrl' => route('tasks.my-kpi', $period + ['tab' => 'history'])])
            @endif
        </div>
    </div>
</x-app-layout>
