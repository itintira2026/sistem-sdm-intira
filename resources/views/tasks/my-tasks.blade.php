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
            <form method="GET" action="{{ route('tasks.my-tasks') }}" class="grid gap-3 p-4 bg-white border border-gray-200 shadow-sm rounded-2xl sm:grid-cols-[minmax(0,1fr)_minmax(12rem,0.7fr)_auto]">
                <label class="text-xs font-semibold text-gray-600">Cari tugas<input type="search" name="task_search" value="{{ request('task_search') }}" maxlength="120" placeholder="Ketik judul tugas" class="block w-full min-h-11 mt-1 text-sm border-gray-300 rounded-lg"></label>
                <label class="text-xs font-semibold text-gray-600">Divisi<select name="task_division" class="block w-full min-h-11 mt-1 text-sm border-gray-300 rounded-lg"><option value="">Semua divisi</option>@foreach($taskDivisionOptions as $division)<option value="{{ $division->id }}" @selected((string)request('task_division') === (string)$division->id)>{{ $division->name }}</option>@endforeach</select></label>
                <div class="flex items-end gap-2"><button class="min-h-11 px-5 text-sm font-semibold text-white bg-teal-700 rounded-lg">Cari</button><a href="{{ route('tasks.my-tasks') }}" class="inline-flex items-center min-h-11 px-3 text-sm text-gray-600">Reset</a></div>
            </form>
            <div class="grid grid-cols-2 gap-3 text-xs sm:grid-cols-3 xl:grid-cols-6" aria-label="Ringkasan tugas">
                <div class="p-3 bg-white border border-gray-200 rounded-xl"><span class="block text-gray-500">Perlu dikerjakan</span><strong class="text-lg text-gray-900">{{ $activeAssignees->count() }}</strong></div>
                <div class="p-3 bg-white border border-gray-200 rounded-xl"><span class="block text-gray-500">Menunggu keputusan</span><strong class="text-lg text-amber-700">{{ $todayCounts['pending'] }}</strong></div>
                <div class="p-3 bg-white border border-gray-200 rounded-xl"><span class="block text-gray-500">Diterima</span><strong class="text-lg text-green-700">{{ $todayCounts['approved'] }}</strong></div>
                <div class="p-3 bg-white border border-gray-200 rounded-xl"><span class="block text-gray-500">Diterima · Dikoreksi</span><strong class="text-lg text-green-700">{{ $todayCounts['corrected'] }}</strong></div>
                <div class="p-3 bg-white border border-gray-200 rounded-xl"><span class="block text-gray-500">Tidak diterima</span><strong class="text-lg text-red-700">{{ $todayCounts['rejected'] }}</strong></div>
                <div class="p-3 bg-white border border-gray-200 rounded-xl"><span class="block text-gray-500">Akan datang</span><strong class="text-lg text-blue-700">{{ $upcomingAssignees->count() }}</strong></div>
            </div>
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
