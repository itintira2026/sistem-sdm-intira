@php($divisionGroups = $cards->groupBy(fn ($row) => $row['task']->division?->name ?? 'Divisi belum tersedia'))
<section class="kpi-board-panel {{ $section === 'upcoming' ? 'kpi-board-panel--upcoming' : '' }} min-w-0 p-4 space-y-3 bg-white border border-gray-200 shadow-sm rounded-2xl sm:p-5" data-board-section="{{ $section }}">
    <x-kpi.section-heading :title="$title" :count="$cards->count()" :icon="$section === 'active' ? 'task' : 'calendar'" :tone="$section === 'active' ? 'primary' : 'info'" :description="$section === 'active' ? 'Tugas dikelompokkan per divisi. Buka kelompok untuk melihat tugasnya.' : 'Jadwal terdekat dikelompokkan per divisi.'" />
    @forelse($divisionGroups as $division => $groupCards)
        <details class="overflow-hidden border border-gray-200 rounded-xl" @if($loop->first) open @endif>
            <summary class="flex items-center justify-between gap-3 min-h-12 px-4 py-3 cursor-pointer bg-gray-50 hover:bg-gray-100">
                <span class="font-semibold text-sm text-gray-800">{{ $division }}</span>
                <span class="text-xs text-gray-500">{{ $groupCards->count() }} tugas</span>
            </summary>
            <div class="p-3 space-y-3" x-data="{ limit: 5 }">
                @foreach($groupCards as $row)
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
                @endforeach
                @if ($groupCards->count() > 5)
                    <button type="button" x-show="limit < {{ $groupCards->count() }}" @click="limit += 5" class="w-full py-3 text-sm font-semibold text-teal-700">Tampilkan lainnya (<span x-text="Math.max(0, {{ $groupCards->count() }} - limit)"></span>)</button>
                @endif
            </div>
        </details>
    @empty
        <x-kpi.empty :title="$section === 'active' ? 'Tidak ada tugas yang perlu diisi saat ini.' : 'Belum ada tugas mendatang.'" :icon="$section === 'active' ? 'check' : 'calendar'" />
    @endforelse
</section>
