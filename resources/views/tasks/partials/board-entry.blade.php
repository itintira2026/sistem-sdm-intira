@php
    $entry = $record['entry'];
    $tone = str_starts_with($record['status'], 'Diterima') ? 'success' : match($record['status']) { 'Tidak diterima' => 'danger', 'Menunggu keputusan' => 'warning', default => 'neutral' };
    $calculation = $record['calculation'] ?? null;
    $calculatedPercent = $calculation ? rtrim(rtrim(number_format($calculation['percentage'], 2, ',', '.'), '0'), ',') : null;
    $zeroScore = $calculation && $calculation['percentage'] <= 0;
@endphp
<div class="kpi-history-entry kpi-history-entry--{{ $tone }} py-3 space-y-2 text-xs">
    <div class="flex flex-wrap justify-between gap-2">
        <span class="text-gray-500">{{ implode(' – ', array_map(fn($d) => \Carbon\Carbon::parse($d)->format('d M Y'), explode(' / ', $record['date']))) }}</span>
        <x-kpi.badge :tone="$tone" :icon="match($tone) { 'success' => 'check', 'danger' => 'close', 'warning' => 'clock', default => 'history' }">{{ $record['status'] }}</x-kpi.badge>
    </div>
    @if(!empty($record['impact']))<p class="text-gray-600">{{ $record['impact'] }}</p>@endif
    @if($entry?->hasSubmittedValue())<p class="text-gray-700">Isian: {{ match($row['task']->tracking_mode) { 'checklist' => $entry->value_checklist ? 'Selesai' : 'Tidak selesai', 'text' => \Illuminate\Support\Str::limit((string) $entry->value_text, 80), default => $row['task']->formatValue($entry->value_number) } }}</p>@endif
    @if($calculation)
        <p class="inline-flex flex-wrap items-center gap-1 px-3 py-2 font-semibold rounded-lg {{ $zeroScore ? 'text-amber-900 bg-amber-100 border border-amber-200' : 'text-teal-900 bg-teal-50 border border-teal-100' }}">
            Nilai ke progres tugas: {{ $calculatedPercent }}%
            @if($zeroScore)<span class="font-normal">· {{ $calculation['zero_message'] }}</span>@endif
        </p>
    @endif
    @if($entry?->rejected_reason)<p class="text-red-700">Alasan: {{ $entry->rejected_reason }}</p>@endif
    @if($entry)
        @include('tasks.partials.entry-corrections',['task'=>$row['task']])
        @foreach($entry->attachments as $attachment)<a href="{{ route('task-attachments.show', $attachment) }}" target="_blank" rel="noopener" class="block break-all text-teal-700 hover:underline">Lampiran: {{ $attachment->file_name }}</a>@endforeach
        @if(!($readOnly ?? false) && !$row['locked'] && app(\App\Services\TaskEntryPolicy::class)->canFill(auth()->user(), $entry))
            @include('tasks.partials.board-fill', ['label' => 'Ubah Isian'])
            <p class="text-gray-500">Koreksi tersedia pada hari pengisian selama belum diputuskan atasan.</p>
        @endif
    @endif
</div>
