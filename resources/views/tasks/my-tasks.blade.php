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
            <div class="grid items-start gap-6 lg:grid-cols-2">
                @foreach (['active' => ['Perlu Dikerjakan', $activeAssignees], 'upcoming' => ['Akan Datang', $upcomingAssignees]] as $section => [$title, $cards])
                    <section class="kpi-board-panel {{ $section === 'upcoming' ? 'kpi-board-panel--upcoming' : '' }} min-w-0 bg-white border border-gray-200 shadow-sm rounded-2xl" x-data="{ limit: 5 }" data-board-section="{{ $section }}">
                        <x-kpi.section-heading :title="$title" :count="$cards->count()" :icon="$section === 'active' ? 'task' : 'calendar'" :tone="$section === 'active' ? 'primary' : 'info'" :description="$section === 'active' ? 'Belum diisi untuk hari ini atau periode yang sedang berjalan.' : 'Jadwal terdekat. Pengisian tersedia saat waktunya tiba.'" />
                        <div class="space-y-3">
                            @forelse ($cards as $row)
                                <article x-show="{{ $loop->index }} < limit" class="kpi-task-card">
                                    @include('tasks.partials.board-heading', ['showProgress'=>false])
                                    @if ($section === 'upcoming')
                                        <div class="mt-3"><x-kpi.badge tone="info" icon="calendar">Belum dimulai · {{ \Carbon\Carbon::parse($row['schedule'])->translatedFormat('d M Y') }}</x-kpi.badge></div>
                                    @elseif ($row['calendarMissing'])
                                        <p class="mt-3 text-xs text-amber-800">Jadwal hari kerja belum tersedia. Hubungi pembuat tugas.</p>
                                    @elseif (($row['task']->input_by ?? 'self') === 'supervisor')
                                        <div class="mt-3"><x-kpi.badge tone="warning" icon="clock">Menunggu pengisian atasan</x-kpi.badge></div>
                                    @elseif ($row['entry'] && app(\App\Services\TaskEntryPolicy::class)->canFill(auth()->user(), $row['entry']))
                                        @include('tasks.partials.board-fill', ['entry' => $row['entry'], 'label' => 'Isi Sekarang'])
                                    @else
                                        <p class="mt-3 text-xs text-gray-500">Pengisian belum tersedia. Hubungi pembuat tugas jika jadwal sudah sesuai.</p>
                                    @endif
                                </article>
                            @empty
                                <x-kpi.empty :title="$section === 'active' ? 'Tidak ada tugas yang perlu diisi saat ini.' : 'Belum ada tugas mendatang.'" :icon="$section === 'active' ? 'check' : 'calendar'" />
                            @endforelse
                        </div>
                        @if ($cards->count() > 5)<button type="button" x-show="limit < {{ $cards->count() }}" @click="limit += 5" class="w-full py-3 mt-3 text-sm font-semibold text-teal-700">Tampilkan lainnya (<span x-text="Math.max(0, {{ $cards->count() }} - limit)"></span>)</button>@endif
                    </section>
                @endforeach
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
