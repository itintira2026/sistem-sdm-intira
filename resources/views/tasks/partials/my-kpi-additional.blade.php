<section class="p-5 bg-white border border-gray-200 rounded-2xl sm:p-6" data-kpi-additional>
    <x-kpi.section-heading title="Tugas Tambahan" :count="$additionalTasks->total()" icon="task" description="Catatan aktivitas pribadi di luar penilaian KPI. Tugas Tambahan tidak menambah nilai KPI." />
    @if (!empty($manageAdditionalUrl))
        <a class="inline-flex mt-3 text-sm font-semibold text-teal-700 hover:text-teal-900" href="{{ $manageAdditionalUrl }}">Kelola Tugas Tambahan di Tugas Saya →</a>
    @else
        <span class="inline-flex mt-3 px-2.5 py-1 text-xs text-gray-500 border border-gray-200 rounded-lg">Hanya lihat</span>
    @endif

    <div class="mt-4 space-y-3">
        @forelse ($additionalTasks as $assignee)
            @php $entry = $assignee->entries->first(); $task = $assignee->task; @endphp
            <article class="p-4 border border-gray-100 rounded-xl">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div class="min-w-0 flex-1">
                        <h3 class="text-sm font-semibold text-gray-800">{{ $task->title }}</h3>
                        <p class="mt-1 text-xs text-gray-500">Dicatat {{ $assignee->created_at->format('d M Y') }} · {{ match ($task->tracking_mode) { 'checklist' => 'Checklist', 'text' => 'Teks', default => 'Angka' } }}</p>
                        @if ($task->description)<p class="mt-2 text-sm text-gray-600">{{ $task->description }}</p>@endif
                    </div>
                    <p class="text-sm font-medium text-gray-700">
                        @if (!$entry)
                            Belum ada isian
                        @elseif ($task->tracking_mode === 'checklist')
                            {{ $entry->value_checklist ? '✓ Selesai' : 'Belum selesai' }}
                        @elseif ($task->tracking_mode === 'text')
                            {{ $entry->value_text ?? '—' }}
                        @else
                            {{ $task->formatValue($entry->value_number) }}
                        @endif
                    </p>
                </div>
            </article>
        @empty
            <x-kpi.empty title="Belum ada Tugas Tambahan pada bulan ini." icon="task" />
        @endforelse
    </div>
    @if ($additionalTasks->hasPages())<div class="mt-4">{{ $additionalTasks->links() }}</div>@endif
</section>
