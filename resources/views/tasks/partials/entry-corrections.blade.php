@foreach($entry->corrections as $correction)
    @php($oldValue=json_decode($correction->old_value ?? '{}',true)['value_number'] ?? null)
    @php($newValue=json_decode($correction->new_value ?? '{}',true)['value_number'] ?? null)
    <div class="p-3 text-xs bg-blue-50 border border-blue-100 rounded-lg text-blue-900">
        <p class="font-semibold">Dikoreksi oleh {{ $correction->performer?->name ?? 'Superadmin' }} · {{ $correction->created_at?->format('d M Y H:i') }}</p>
        <p class="mt-1">Angka sebelumnya {{ $task->formatValue($oldValue) }} → {{ $task->formatValue($newValue) }}.</p>
        <p class="mt-1">Alasan: {{ $correction->reason }}</p>
    </div>
@endforeach
