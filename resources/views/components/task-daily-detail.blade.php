@props(['assignee', 'showFillLink' => true])
@php
    $task=$assignee->task;
@endphp
<details class="mt-4 border border-gray-200 rounded-xl overflow-hidden" data-task-entry-details>
    <summary class="px-4 py-3 text-sm font-medium text-teal-800 bg-gray-50 cursor-pointer">{{ $task->repeat_mode === 'daily_split' ? 'Detail harian' : 'Isian dan keputusan' }} · {{ $assignee->entries->count() }} isian</summary>
    <p class="px-4 py-3 text-xs text-gray-500 border-t">Status laporan berbeda dari nilai pencapaian. Menunggu keputusan belum dihitung, bukan berarti ditolak.</p>
    <div class="divide-y divide-gray-100 max-h-[32rem] overflow-y-auto">
        @forelse($assignee->entries->sortBy(fn($entry)=>$entry->entry_date?->toDateString() ?? '') as $entry)
            @php
                $entry->setRelation('taskAssignee',$assignee);
                [$label,$tone]=\App\Support\TaskEntryPresentation::status($entry);
                $rowClass=match($tone){'success'=>'bg-green-50/40','warning'=>'bg-amber-50/50','danger'=>'bg-red-50/50',default=>'bg-white'};
                $score=app(\App\Services\TaskProgressService::class)->entryPercentage($entry,$assignee);
                $canFill=$showFillLink && app(\App\Services\TaskEntryPolicy::class)->canFill(auth()->user(),$entry);
            @endphp
            <div class="p-4 space-y-3 {{ $rowClass }}" data-entry-id="{{ $entry->id }}" data-entry-tone="{{ $tone }}">
                <div class="flex flex-wrap justify-between gap-2 items-center"><p class="text-sm font-medium">{{ $entry->entry_date?->format('d M Y') ?? 'Periode tugas' }}</p><x-kpi.badge :tone="$tone">{{ $label }}</x-kpi.badge></div>
                <div class="flex flex-wrap gap-4 text-sm">
                    <p>Isian: <strong>{{ match($task->tracking_mode) { 'numeric' => $task->formatValue($entry->value_number), 'text' => $entry->value_text ?? 'Belum ada isian', default => $entry->hasSubmittedValue() ? 'Dilaporkan' : 'Belum ada isian' } }}</strong></p>
                    @if($entry->validation_status === 'approved')<p>Nilai: <strong class="{{ $score < 100 ? 'text-amber-800' : 'text-teal-800' }}">{{ number_format($score,2,',','.') }}%</strong></p>@endif
                </div>
                @if($entry->rejected_reason)<p class="text-xs text-red-800">Alasan tidak diterima: {{ $entry->rejected_reason }}</p>@endif
                @include('tasks.partials.entry-corrections')
                <div class="flex flex-wrap gap-3 text-xs">
                    @if($canFill)<a href="{{ route('task-entries.edit',$entry) }}" class="font-semibold text-teal-700 underline">{{ $entry->hasSubmittedValue() ? 'Ubah isian' : 'Isi sekarang' }}</a>@endif
                    @foreach($entry->attachments as $attachment)<a href="{{ route('task-attachments.show',$attachment) }}" target="_blank" rel="noopener" class="text-teal-700 underline break-all">Lampiran: {{ $attachment->file_name }}</a>@endforeach
                </div>
            </div>
        @empty<p class="p-4 text-sm text-gray-500">Belum ada jadwal isian. Untuk tugas harian, periksa kalender kerja.</p>@endforelse
    </div>
</details>
