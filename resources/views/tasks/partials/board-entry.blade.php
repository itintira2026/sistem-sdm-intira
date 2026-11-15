@php($entry = $record['entry'])
<div class="py-3 space-y-2 text-xs">
    <div class="flex flex-wrap justify-between gap-2">
        <span class="text-gray-500">{{ implode(' – ', array_map(fn($d) => \Carbon\Carbon::parse($d)->format('d M Y'), explode(' / ', $record['date']))) }}</span>
        <span class="font-semibold {{ match($record['status']) { 'Diterima' => 'text-green-700', 'Tidak diterima' => 'text-red-700', default => 'text-amber-800' } }}">{{ $record['status'] }}</span>
    </div>
    @if($entry?->hasSubmittedValue())<p class="text-gray-700">Isian: {{ $row['task']->tracking_mode === 'checklist' ? ($entry->value_checklist ? 'Selesai' : 'Tidak selesai') : $row['task']->formatValue($entry->value_number) }}</p>@endif
    @if($entry?->rejected_reason)<p class="text-red-700">Alasan: {{ $entry->rejected_reason }}</p>@endif
    @if($entry)
        @foreach($entry->attachments as $attachment)<a href="{{ route('task-attachments.show', $attachment) }}" target="_blank" rel="noopener" class="block break-all text-teal-700 hover:underline">Lampiran: {{ $attachment->file_name }}</a>@endforeach
        @if(!$row['locked'] && app(\App\Services\TaskEntryPolicy::class)->canFill(auth()->user(), $entry))
            @include('tasks.partials.board-fill', ['label' => 'Ubah Isian'])
            <p class="text-gray-500">Koreksi tersedia pada hari pengisian selama belum diputuskan atasan.</p>
        @endif
    @endif
</div>
