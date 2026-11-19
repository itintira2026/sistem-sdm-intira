<x-app-layout>
<x-slot name="visualTheme">kpi</x-slot>
    <x-slot name="header">
        <x-kpi.page-heading title="Tugas Saya" :description="now()->translatedFormat('l, d F Y')" />
    </x-slot>
    <div class="py-6 sm:py-10">
        <div class="max-w-5xl px-4 mx-auto space-y-6 sm:px-6 lg:px-8" data-task-board>
            @if (session('success'))<p role="status" class="p-4 text-sm text-teal-800 bg-teal-50 rounded-xl">{{ session('success') }}</p>@endif
            @if(session('entry_history_url'))<a href="{{ session('entry_history_url') }}" class="inline-flex text-sm font-semibold text-teal-700">Lihat laporan yang baru disimpan →</a>@endif
            @if (session('error') || $errors->any())<div role="alert" class="p-4 text-sm text-red-800 bg-red-50 rounded-xl">{{ session('error') }} @foreach($errors->all() as $error)<p>{{ $error }}</p>@endforeach</div>@endif
            <div class="kpi-history-navigation"><p>Kerjakan tugas di sini. Laporan dan keputusan atasan tersedia di KPI Saya.</p><a href="{{ route('tasks.my-kpi', ['tab'=>'history', 'month'=>now()->month, 'year'=>now()->year]) }}">Lihat Riwayat Tugas →</a></div>
            <div class="grid items-start gap-6 lg:grid-cols-3">
                <div class="min-w-0 space-y-6 lg:col-span-2">
                    @include('tasks.partials.board-panel', ['section'=>'active', 'title'=>'Perlu Dikerjakan', 'cards'=>$activeAssignees])
                    @include('tasks.partials.today-status')
                </div>
                <div class="min-w-0">
                    @include('tasks.partials.board-panel', ['section'=>'upcoming', 'title'=>'Akan Datang', 'cards'=>$upcomingAssignees])
                </div>
            </div>
            <nav aria-label="Bulan riwayat" class="kpi-month-nav flex items-center justify-between gap-3 p-4 bg-white border border-gray-200 rounded-2xl">
                <a class="p-2 text-sm text-teal-700" href="{{ route('tasks.my-tasks', ['month'=>$prevMonth->month, 'year'=>$prevMonth->year]) }}">← <span class="hidden sm:inline">Sebelumnya</span></a>
                <div class="text-center"><p class="text-sm font-bold">{{ $startOfMonth->translatedFormat('F Y') }}</p><p class="mt-1 text-xs text-gray-500">Bulan Tugas Tambahan</p></div>
                <a class="p-2 text-sm text-teal-700" href="{{ route('tasks.my-tasks', ['month'=>$nextMonth->month, 'year'=>$nextMonth->year]) }}"><span class="hidden sm:inline">Berikutnya</span> →</a>
            </nav>
            @include('tasks.partials.self-records')
        </div>
    </div>
</x-app-layout>
