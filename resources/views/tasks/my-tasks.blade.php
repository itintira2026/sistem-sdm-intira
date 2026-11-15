<x-app-layout>
    <x-slot name="header">
        <h2 class="text-2xl font-bold text-gray-900">Tugas Saya</h2>
        <p class="mt-2 text-sm text-gray-500">{{ now()->translatedFormat('l, d F Y') }}</p>
    </x-slot>
    <div class="py-6 sm:py-10">
        <div class="max-w-5xl px-4 mx-auto space-y-6 sm:px-6 lg:px-8" data-task-board>
            @if (session('success'))<p role="status" class="p-4 text-sm text-teal-800 bg-teal-50 rounded-xl">{{ session('success') }}</p>@endif
            @if (session('error') || $errors->any())<div role="alert" class="p-4 text-sm text-red-800 bg-red-50 rounded-xl">{{ session('error') }} @foreach($errors->all() as $error)<p>{{ $error }}</p>@endforeach</div>@endif
            <div class="grid items-start gap-6 lg:grid-cols-2">
                @foreach (['active' => ['Perlu Dikerjakan', $activeAssignees], 'upcoming' => ['Akan Datang', $upcomingAssignees]] as $section => [$title, $cards])
                    <section class="min-w-0 p-4 bg-white border border-gray-200 shadow-sm rounded-2xl sm:p-6" x-data="{ limit: 5 }" data-board-section="{{ $section }}">
                        <div class="flex items-center justify-between gap-3"><h3 class="font-bold text-gray-900">{{ $title }}</h3><span class="px-2 py-1 text-xs text-gray-600 rounded-lg bg-gray-100">{{ $cards->count() }}</span></div>
                        <p class="mt-2 mb-5 text-xs leading-5 text-gray-500">{{ $section === 'active' ? 'Belum diisi untuk hari ini atau periode yang sedang berjalan.' : 'Jadwal terdekat. Pengisian tersedia saat waktunya tiba.' }}</p>
                        <div class="space-y-3">
                            @forelse ($cards as $row)
                                <article x-show="{{ $loop->index }} < limit" class="p-4 border border-gray-200 rounded-xl">
                                    @include('tasks.partials.board-heading')
                                    @if ($section === 'upcoming')
                                        <p class="mt-3 text-xs font-semibold text-blue-700">Belum dimulai · {{ \Carbon\Carbon::parse($row['schedule'])->translatedFormat('d M Y') }}</p>
                                    @elseif ($row['calendarMissing'])
                                        <p class="mt-3 text-xs text-amber-800">Jadwal hari kerja belum tersedia. Hubungi pembuat tugas.</p>
                                    @elseif (($row['task']->input_by ?? 'self') === 'supervisor')
                                        <p class="mt-3 text-xs font-semibold text-amber-800">Menunggu pengisian atasan</p>
                                    @elseif ($row['entry'] && app(\App\Services\TaskEntryPolicy::class)->canFill(auth()->user(), $row['entry']))
                                        @include('tasks.partials.board-fill', ['entry' => $row['entry'], 'label' => 'Isi Sekarang'])
                                    @else
                                        <p class="mt-3 text-xs text-gray-500">Pengisian belum tersedia. Hubungi pembuat tugas jika jadwal sudah sesuai.</p>
                                    @endif
                                </article>
                            @empty
                                <p class="p-6 text-sm text-center text-gray-500 border border-dashed rounded-xl">{{ $section === 'active' ? 'Tidak ada tugas yang perlu diisi saat ini.' : 'Belum ada tugas mendatang.' }}</p>
                            @endforelse
                        </div>
                        @if ($cards->count() > 5)<button type="button" x-show="limit < {{ $cards->count() }}" @click="limit += 5" class="w-full py-3 mt-3 text-sm font-semibold text-teal-700">Tampilkan lainnya (<span x-text="Math.max(0, {{ $cards->count() }} - limit)"></span>)</button>@endif
                    </section>
                @endforeach
            </div>
            <nav aria-label="Bulan riwayat" class="flex items-center justify-between gap-3 p-4 bg-white border border-gray-200 rounded-2xl">
                <a class="p-2 text-sm text-teal-700" href="{{ route('tasks.my-tasks', ['month'=>$prevMonth->month, 'year'=>$prevMonth->year]) }}">← <span class="hidden sm:inline">Sebelumnya</span></a>
                <div class="text-center"><p class="text-sm font-bold">{{ $startOfMonth->translatedFormat('F Y') }}</p><p class="mt-1 text-xs text-gray-500">Bulan Riwayat Tugas &amp; Tugas Tambahan</p></div>
                <a class="p-2 text-sm text-teal-700" href="{{ route('tasks.my-tasks', ['month'=>$nextMonth->month, 'year'=>$nextMonth->year]) }}"><span class="hidden sm:inline">Berikutnya</span> →</a>
            </nav>
            <section class="p-4 bg-white border border-gray-200 shadow-sm rounded-2xl sm:p-6" data-board-section="history">
                <h3 class="font-bold text-gray-900">Riwayat Tugas <span class="text-sm font-normal text-gray-500">· {{ $history->total() }} tugas</span></h3>
                <p class="mt-2 mb-5 text-xs leading-5 text-gray-500">Pengisian langsung muncul di sini. Terlewat berarti jadwal pengisian sudah lewat tanpa laporan. Persentase tetap mengikuti penilaian KPI.</p>
                <div class="space-y-4">
                    @forelse ($history as $row)
                        <article class="p-4 border border-gray-200 rounded-xl">
                            @include('tasks.partials.board-heading')
                            @if ($row['locked'])<p class="mt-3 text-xs font-semibold text-gray-600">{{ $row['assignee']->isRemoved() ? 'Dinonaktifkan' : 'Dibekukan / tidak aktif' }} · hanya dapat dilihat</p>@endif
                            @if ($row['assignee']->removed_reason)<p class="mt-1 text-xs text-gray-600">{{ $row['assignee']->removed_reason }}</p>@endif
                            @if ($row['task']->repeat_mode === 'daily_split')
                                <div class="flex flex-wrap gap-2 mt-3">@foreach($row['counts'] as $status => $count)<span class="px-2 py-1 text-xs text-gray-700 rounded-md bg-gray-100">{{ $status }}: {{ $count }}</span>@endforeach</div>
                                <details class="mt-3"><summary class="text-sm font-semibold cursor-pointer text-teal-700">Detail Harian</summary><div class="mt-2 divide-y divide-gray-100">@foreach($row['rows'] as $record)@include('tasks.partials.board-entry')@endforeach</div></details>
                            @else
                                @foreach($row['rows'] as $record)@include('tasks.partials.board-entry')@endforeach
                            @endif
                            @if($row['rows']->isEmpty())<p class="mt-3 text-xs text-gray-500">{{ $row['calendarMissing'] ? 'Jadwal hari kerja belum tersedia pada periode ini.' : 'Belum ada laporan tersimpan.' }}</p>@endif
                        </article>
                    @empty
                        <p class="p-6 text-sm text-center text-gray-500 border border-dashed rounded-xl">Belum ada riwayat tugas pada Bulan KPI ini.</p>
                    @endforelse
                </div>
                @if($history->hasPages())<div class="mt-5 overflow-x-auto">{{ $history->links() }}</div>@endif
            </section>
            @include('tasks.partials.self-records')
        </div>
    </div>
</x-app-layout>
