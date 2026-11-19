@php($entry = $record['entry'])
@php($tone = match($record['status']) { 'Diterima' => 'success', 'Tidak diterima' => 'danger', 'Menunggu keputusan' => 'warning', default => 'neutral' })
<div class="kpi-history-entry kpi-history-entry--{{ $tone }} py-3 space-y-2 text-xs">
    <div class="flex flex-wrap justify-between gap-2">
        <span class="text-gray-500">{{ implode(' – ', array_map(fn($d) => \Carbon\Carbon::parse($d)->format('d M Y'), explode(' / ', $record['date']))) }}</span>
        <x-kpi.badge :tone="$tone" :icon="match($tone) { 'success' => 'check', 'danger' => 'close', 'warning' => 'clock', default => 'history' }">{{ $record['status'] }}</x-kpi.badge>
    </div>
    @if($entry?->hasSubmittedValue())<p class="text-gray-700">Isian: {{ $row['task']->tracking_mode === 'checklist' ? ($entry->value_checklist ? 'Selesai' : 'Tidak selesai') : $row['task']->formatValue($entry->value_number) }}</p>@endif
    @if($entry?->rejected_reason)<p class="text-red-700">Alasan: {{ $entry->rejected_reason }}</p>@endif
    @if($entry)
        @include('tasks.partials.entry-corrections',['task'=>$row['task']])
        @foreach($entry->attachments as $attachment)<a href="{{ route('task-attachments.show', $attachment) }}" target="_blank" rel="noopener" class="block break-all text-teal-700 hover:underline">Lampiran: {{ $attachment->file_name }}</a>@endforeach
        @if(!$row['locked'] && app(\App\Services\TaskEntryPolicy::class)->canFill(auth()->user(), $entry))
            @include('tasks.partials.board-fill', ['label' => 'Ubah Isian'])
            <p class="text-gray-500">Koreksi tersedia pada hari pengisian selama belum diputuskan atasan.</p>
        @endif
    @endif
</div>
