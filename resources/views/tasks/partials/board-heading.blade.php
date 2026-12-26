<div class="flex items-start justify-between gap-3">
    <a href="{{ route('tasks.show', $row['task']) }}" class="kpi-task-title min-w-0 hover:text-teal-700">{{ $row['task']->title }}</a>
</div>
<p class="kpi-task-date mt-2"><x-kpi.icon name="calendar" />
    {{ $row['task']->period_start->format('d M Y') }}@if(!$row['task']->period_start->equalTo($row['task']->period_end)) – {{ $row['task']->period_end->format('d M Y') }}@endif
</p>
<div class="kpi-task-meta"><span>{{ $row['task']->division?->name ?? 'Divisi belum ditentukan' }}</span><span aria-hidden="true">·</span><span>{{ match($row['task']->repeat_mode) { 'daily_split' => 'Harian', 'cumulative' => 'Kumulatif', default => 'Sekali' } }}</span><span aria-hidden="true">·</span><span>{{ ($row['task']->input_by ?? 'self') === 'supervisor' ? 'Diisi atasan' : 'Diisi sendiri' }}</span></div>
@if($showProgress ?? true)<div class="kpi-task-progress"><div class="kpi-task-progress-label"><span>Progres tugas</span><strong>{{ number_format($row['percentage'], 1) }}%</strong></div><div class="kpi-progress-track" aria-hidden="true"><span style="width:{{ max(0, min(100, $row['percentage'])) }}%"></span></div></div>@endif
