<x-app-layout>
    <x-slot name="visualTheme">kpi</x-slot>
    <x-slot name="header"><x-kpi.page-heading title="KPI Tim" description="Ringkasan KPI dan aktivitas anggota yang berada dalam cakupan Anda." /></x-slot>
    @php
        $period = ['month' => $month, 'year' => $year];
        $routeParams = ['user' => $targetUser->id];
        $taskDetails = $taskDetails ?? ($composition['task_details'] ?? null);
        $percent = fn ($value, $digits = 2) => $value === null ? 'Belum lengkap' : number_format($value, $digits) . '%';
        $roleLabel = $targetUser->hasRole('korwil') ? 'Korwil' : ($targetUser->hasRole('manager') ? 'AM' : ($targetUser->getRoleNames()->first() ?? 'Anggota'));
        $historyUrl = route('tasks.team-member-detail', array_merge($routeParams, $period, ['tab' => 'history']));
    @endphp
    <div class="py-6 sm:py-10">
        <div class="max-w-5xl px-4 mx-auto space-y-5 sm:px-6 lg:px-8" data-team-kpi>
            <div class="flex flex-wrap items-center justify-between gap-3 p-4 bg-white border border-gray-200 rounded-2xl">
                <div class="flex items-center gap-3 min-w-0">
                    <div class="flex items-center justify-center w-11 h-11 text-sm font-semibold text-teal-700 bg-teal-100 rounded-full shrink-0">{{ strtoupper(substr($targetUser->name, 0, 2)) }}</div>
                    <div class="min-w-0"><h2 class="font-semibold text-gray-800 truncate">{{ $targetUser->name }}</h2><p class="text-xs text-gray-500">{{ $roleLabel }}@if($targetUser->division) · {{ $targetUser->division->name }}@endif</p></div>
                </div>
                <div class="flex items-center gap-2">
                    <span class="px-2.5 py-1 text-xs text-gray-600 border border-gray-200 rounded-lg">Hanya lihat</span>
                    <a href="{{ route('tasks.team-drilldown', $period) }}" class="px-3 py-2 text-sm text-teal-700 bg-teal-50 rounded-lg hover:bg-teal-100">← Kembali ke KPI Tim</a>
                </div>
            </div>

            @include('tasks.partials.kpi-tabs-navigation', ['pageRoute' => 'tasks.team-member-detail', 'routeParams' => $routeParams, 'month' => $month, 'year' => $year])

            @if ($tab === 'history')
                @include('tasks.partials.my-kpi-history', [
                    'historyRoute' => 'tasks.team-member-detail',
                    'historyRouteParams' => $routeParams,
                    'historyReadOnly' => true,
                ])
            @elseif ($tab === 'additional')
                @include('tasks.partials.my-kpi-additional', ['manageAdditionalUrl' => null])
            @else
                @include('tasks.partials.my-kpi-summary', ['historyUrl' => $historyUrl])
            @endif
        </div>
    </div>
</x-app-layout>
