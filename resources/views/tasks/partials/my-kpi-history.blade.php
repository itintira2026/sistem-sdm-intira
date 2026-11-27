<section class="p-4 bg-white border border-gray-200 rounded-2xl sm:p-6" data-board-section="history">
    <x-kpi.section-heading title="Riwayat Tugas" :count="$history->total()" icon="history" description="Laporan masuk di sini setelah dikirim. Menunggu keputusan belum berarti gagal; Terlewat berarti jadwal lampau tanpa laporan." />
    <div class="p-4 mb-4 text-sm text-gray-700 border border-blue-100 rounded-xl bg-blue-50 sm:p-5">
        <h3 class="font-semibold text-blue-950">Cara membaca progres tugas</h3>
        <div class="grid gap-2 mt-2 sm:grid-cols-3">
            <p><strong>Proporsional/kumulatif:</strong> capaian ÷ target, maksimal 100%.</p>
            <p><strong>Ambang target:</strong> di bawah target 0%; mencapai target 100%.</p>
            <p><strong>Checklist:</strong> selesai 100%; tidak selesai 0%.</p>
        </div>
        <p class="mt-2 text-xs text-blue-900">Laporan menunggu keputusan belum dihitung; laporan tidak diterima tidak menambah progres. Persentase yang terlihat adalah progres tugas, bukan bobot atau nilai akhir KPI.</p>
    </div>
    <form method="GET" action="{{ route($historyRoute ?? 'tasks.my-kpi', $historyRouteParams ?? []) }}" class="kpi-history-filters">
        <input type="hidden" name="tab" value="history"><input type="hidden" name="month" value="{{ $startOfMonth->month }}"><input type="hidden" name="year" value="{{ $startOfMonth->year }}">
        @if($selectedAssignee)<input type="hidden" name="assignee" value="{{ $selectedAssignee }}">@endif
        <div><label for="history-search">Cari tugas</label><input id="history-search" name="search" type="search" maxlength="120" value="{{ $search }}" placeholder="Judul tugas"></div>
        <div><label for="history-status">Status laporan</label><select id="history-status" name="status">@foreach(['all'=>'Semua status','pending'=>'Menunggu keputusan','approved'=>'Diterima','rejected'=>'Tidak diterima','missed'=>'Terlewat'] as $value=>$label)<option value="{{ $value }}" @selected($status===$value)>{{ $label }}</option>@endforeach</select></div>
        <div><label for="history-division">Divisi tugas</label><select id="history-division" name="division_id"><option value="">Semua divisi</option>@foreach($historyDivisions as $division)<option value="{{ $division->id }}" @selected($selectedDivision===$division->id)>{{ $division->name }}</option>@endforeach</select></div>
        <button type="submit" class="px-4 font-semibold text-white bg-teal-700 rounded-lg">Tampilkan</button>
    </form>
    @if($selectedAssignee || $selectedDivision || $search!=='' || $status!=='all')<a class="inline-flex mb-4 text-sm font-semibold text-teal-700" href="{{ route($historyRoute ?? 'tasks.my-kpi', array_merge($historyRouteParams ?? [], $period, ['tab'=>'history'])) }}">Tampilkan seluruh riwayat bulan ini</a>@endif
    <div class="space-y-4">@forelse($history as $row)
        <article id="assignment-{{ $row['assignee']->id }}" class="kpi-task-card {{ $selectedAssignee===$row['assignee']->id ? 'kpi-task-card--selected' : '' }}">
            @include('tasks.partials.board-heading', ['showProgress'=>true])
            @if(($row['counts']['Menunggu keputusan'] ?? 0) > 0)<p class="mt-1 text-xs text-amber-800">Progres sementara dapat berubah setelah laporan yang menunggu diputuskan.</p>@endif
            @if($row['locked'])<p class="mt-3 text-xs font-semibold text-gray-600">{{ $row['assignee']->isRemoved() ? 'Dinonaktifkan' : 'Dibekukan / tidak aktif' }} · hanya dapat dilihat</p>@endif
            @if($row['assignee']->removed_reason)<p class="mt-1 text-xs text-gray-600">{{ $row['assignee']->removed_reason }}</p>@endif
            @if($row['task']->repeat_mode==='daily_split')
                <div class="flex flex-wrap gap-2 mt-3">@foreach($row['counts'] as $label=>$count)<x-kpi.badge :tone="str_starts_with($label, 'Diterima') ? 'success' : match($label) {'Tidak diterima'=>'danger','Menunggu keputusan'=>'warning',default=>'neutral'}">{{ $label }}: {{ $count }}</x-kpi.badge>@endforeach</div>
                <details class="mt-3" @if($selectedAssignee || $selectedDivision || $status!=='all') open @endif><summary class="text-sm font-semibold cursor-pointer text-teal-700">Detail Harian</summary><div class="mt-2 divide-y divide-gray-100">@foreach($row['rows'] as $record)@include('tasks.partials.board-entry', ['readOnly' => $historyReadOnly ?? false])@endforeach</div></details>
            @else
                @foreach($row['rows'] as $record)@include('tasks.partials.board-entry', ['readOnly' => $historyReadOnly ?? false])@endforeach
            @endif
            @if($row['rows']->isEmpty())<p class="mt-3 text-xs text-gray-500">{{ $row['calendarMissing'] ? 'Jadwal hari kerja belum tersedia pada periode ini.' : 'Belum ada laporan tersimpan.' }}</p>@endif
        </article>
    @empty<x-kpi.empty title="Tidak ada riwayat tugas yang sesuai pada bulan ini." icon="history" />@endforelse</div>
    @if($history->hasPages())<div class="mt-5 overflow-x-auto">{{ $history->links() }}</div>@endif
</section>
