@php
    $todayCounts = $todayCounts ?? ['pending'=>0, 'approved'=>0, 'rejected'=>0];
    $todayStatus = $todayStatus ?? 'all';
    $previousPending = $previousPending ?? collect();
    $statusLabels = ['all'=>'Semua', 'pending'=>'Menunggu keputusan', 'approved'=>'Diterima', 'corrected'=>'Diterima · Dikoreksi', 'rejected'=>'Tidak diterima'];
@endphp
<section class="min-w-0 p-4 space-y-4 bg-white border border-gray-200 shadow-sm rounded-2xl sm:p-5" data-board-section="today">
    <x-kpi.section-heading title="Status Hari Ini" :count="$todayCounts['pending'] + $todayCounts['approved'] + $todayCounts['corrected'] + $todayCounts['rejected']" icon="history" description="Laporan hari ini tetap terlihat setelah dikirim dan diputuskan atasan." />
    <div class="flex flex-wrap gap-2 text-xs">
        @foreach($todayCounts as $key=>$count)<x-kpi.badge :tone="match($key) {'approved'=>'success','corrected'=>'success','rejected'=>'danger',default=>'warning'}">{{ $statusLabels[$key] ?? $key }}: {{ $count }}</x-kpi.badge>@endforeach
    </div>
    <nav aria-label="Filter status hari ini" class="flex flex-wrap gap-2 text-xs">
        @foreach($statusLabels as $key=>$label)
            <a href="{{ route('tasks.my-tasks', array_merge(request()->except(['today_page','today_status']), ['today_status'=>$key])) }}#status-hari-ini" @if($todayStatus===$key) aria-current="true" @endif class="inline-flex items-center min-h-11 px-3 py-2 border rounded-lg {{ $todayStatus===$key ? 'bg-teal-700 text-white border-teal-700' : 'text-gray-700 border-gray-200' }}">{{ $label }}</a>
        @endforeach
    </nav>
    <div id="status-hari-ini" class="space-y-3">
        @forelse(($todayEntries ?? collect()) as $entry)
            @php
                $assignment = $entry->taskAssignee;
                $task = $assignment->task;
                $status = in_array($entry->validation_status,['pending','checked']) ? 'pending' : $entry->validation_status;
                $historyMonth = $task->period_end;
            @endphp
            <article class="p-3 space-y-2 border border-gray-200 rounded-xl" data-today-entry="{{ $entry->id }}">
                <div class="flex flex-wrap items-start justify-between gap-2">
                    <div class="min-w-0"><p class="font-semibold text-gray-800 break-words">{{ $task->title }}</p><p class="text-xs text-gray-500">{{ $task->division?->name ?? 'Divisi belum tersedia' }}</p></div>
                    <x-kpi.badge :tone="match($status) {'approved'=>'success','rejected'=>'danger',default=>'warning'}">{{ $status === 'approved' && $entry->corrections->isNotEmpty() ? 'Diterima · Dikoreksi' : ($statusLabels[$status] ?? 'Menunggu keputusan') }}</x-kpi.badge>
                </div>
                @if($entry->hasSubmittedValue())
                    <p class="text-xs text-gray-700">Isian: {{ match($task->tracking_mode) { 'checklist' => $entry->value_checklist ? 'Selesai' : 'Tidak selesai', 'text' => \Illuminate\Support\Str::limit((string) $entry->value_text, 80), default => $task->formatValue($entry->value_number) } }}@if($task->tracking_mode==='numeric' && $assignment->individual_target!==null) · Target: {{ $task->formatValue($assignment->individual_target) }}@endif</p>
                @endif
                @if($status === 'approved')
                    <p class="text-xs text-green-800">{{ $entry->corrections->isNotEmpty() ? 'Laporan diterima setelah koreksi; angka akhir masuk ke progres tugas.' : 'Laporan diterima dan masuk ke progres tugas.' }} Dampak KPI akhir mengikuti kelengkapan dan finalisasi periode.</p>
                @elseif($status === 'rejected')
                    <p class="text-xs text-red-700">Laporan tidak diterima dan tidak menambah progres tugas.@if($entry->rejected_reason) Alasan: {{ $entry->rejected_reason }}@endif</p>
                @elseif($status === 'pending')
                    <p class="text-xs text-amber-800">Belum masuk ke progres tugas; menunggu keputusan atasan.</p>
                @endif
                @if($status === 'approved' && $entry->corrections->isNotEmpty())
                    <div class="space-y-2" aria-label="Riwayat koreksi">
                        @include('tasks.partials.entry-corrections', ['task' => $task])
                    </div>
                @endif
                <div class="flex flex-wrap items-center gap-3">
                    <a href="{{ route('tasks.my-kpi', ['tab'=>'history','month'=>$historyMonth->month,'year'=>$historyMonth->year,'assignee'=>$assignment->id]) }}" class="inline-flex items-center min-h-11 text-xs font-semibold text-teal-700">Lihat detail &amp; riwayat →</a>
                    @if(!in_array($historyMonth->format('Y-m'), $todayLockedMonths ?? []) && ($task->input_by ?? 'self')==='self' && app(\App\Services\TaskEntryPolicy::class)->canFill(auth()->user(), $entry))
                        @include('tasks.partials.board-fill', ['row'=>['task'=>$task], 'label'=>'Ubah Isian'])
                    @endif
                </div>
            </article>
        @empty
            <x-kpi.empty title="Belum ada laporan dengan status ini untuk hari ini." icon="history" />
        @endforelse
    </div>
    @if(isset($todayEntries) && $todayEntries->hasPages()){{ $todayEntries->fragment('status-hari-ini')->links() }}@endif
    @if($previousPending->isNotEmpty())
        <aside class="p-3 space-y-1 text-xs text-amber-900 border border-amber-100 bg-amber-50 rounded-xl">
            <p class="font-semibold">Laporan sebelumnya masih menunggu keputusan</p>
            @foreach($previousPending as $pending)
                @php
                    $pendingMonth = \Carbon\Carbon::parse($pending->kpi_month.'-01');
                @endphp
                <a href="{{ route('tasks.my-kpi', ['tab'=>'history','status'=>'pending','month'=>$pendingMonth->month,'year'=>$pendingMonth->year]) }}" class="inline-flex items-center min-h-11 mr-3 underline">{{ $pendingMonth->translatedFormat('F Y') }}: {{ $pending->total }} laporan →</a>
            @endforeach
        </aside>
    @endif
</section>
