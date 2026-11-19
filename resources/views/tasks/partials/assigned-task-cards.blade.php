<div class="divide-y divide-gray-100">
@forelse($tasks as $task)
    <article class="p-5 space-y-3">
        <div class="flex flex-wrap justify-between gap-3"><a href="{{ route('tasks.show',$task) }}" class="font-semibold text-teal-800 break-words">{{ $task->title }}</a><x-kpi.badge :tone="$task->status === 'active' ? 'success' : 'neutral'">{{ $task->status === 'active' ? 'Aktif' : 'Dibekukan' }}</x-kpi.badge></div>
        <p class="text-xs text-gray-500">{{ $task->division?->name ?? 'Tanpa divisi' }} · {{ ['once'=>'Sekali selesai','daily_split'=>'Harian','cumulative'=>'Kumulatif'][$task->repeat_mode] ?? $task->repeat_mode }} · {{ $task->period_start?->format('d M') }} – {{ $task->period_end?->format('d M Y') }}</p>
        <p class="text-sm text-gray-700">{{ $task->scoringLabel() }}</p>
        <div class="flex flex-wrap gap-4 text-xs"><span>{{ $task->assignees_count }} penerima</span><span class="{{ $task->unweighted_count ? 'text-amber-800' : 'text-teal-800' }}">{{ $task->unweighted_count ? $task->unweighted_count.' penerima belum diberi bobot' : 'Bobot penerima terisi' }}</span><a href="{{ route('tasks.show',$task) }}" class="text-teal-700 underline">Lihat detail &amp; penerima</a></div>
    </article>
@empty<p class="p-8 text-sm text-center text-gray-500">Tidak ada tugas pada bulan dan filter ini.</p>@endforelse
</div>
<div class="p-4 border-t">{{ $tasks->links() }}</div>
