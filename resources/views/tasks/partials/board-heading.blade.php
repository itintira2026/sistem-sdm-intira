<div class="flex items-start justify-between gap-3">
    <a href="{{ route('tasks.show', $row['task']) }}" class="min-w-0 text-sm font-semibold break-words text-gray-900 hover:text-teal-700">{{ $row['task']->title }}</a>
    <span class="px-2 py-1 text-xs font-semibold text-teal-800 rounded-lg bg-teal-50 shrink-0" title="Capaian KPI">{{ number_format($row['percentage'], 1) }}%</span>
</div>
<p class="mt-2 text-xs leading-5 text-gray-500">
    {{ $row['task']->period_start->format('d M Y') }}@if(!$row['task']->period_start->equalTo($row['task']->period_end)) – {{ $row['task']->period_end->format('d M Y') }}@endif
    · {{ match($row['task']->repeat_mode) { 'daily_split' => 'Harian', 'cumulative' => 'Kumulatif', default => 'Sekali' } }}
</p>
<p class="mt-1 text-xs leading-5 text-gray-500">{{ $row['task']->division?->name ?? 'Divisi belum ditentukan' }} · {{ ($row['task']->input_by ?? 'self') === 'supervisor' ? 'Diisi atasan' : 'Diisi sendiri' }}</p>
