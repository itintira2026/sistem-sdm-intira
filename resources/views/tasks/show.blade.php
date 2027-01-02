<x-app-layout>
<x-slot name="visualTheme">kpi</x-slot>
<x-slot name="header"><div class="kpi-page-heading"><span class="kpi-heading-icon"><x-kpi.icon name="task" /></span><div class="min-w-0 flex-1"><h2 class="text-xl font-semibold text-gray-900 break-words">{{ $task->title }}</h2><p class="mt-1 text-sm text-gray-500">Detail penugasan, penerima, dan hasil penilaian.</p></div></div></x-slot>
<div class="max-w-7xl mx-auto p-4 sm:p-6 space-y-5" data-task-detail>
    @if(session('success'))<p class="p-4 bg-green-50 text-green-800 rounded-xl">{{ session('success') }}</p>@endif
    <section class="p-5 bg-white border border-gray-200 rounded-2xl space-y-4">
        <div class="flex flex-wrap justify-between gap-3 items-center">
            <div class="flex flex-wrap gap-2"><x-kpi.badge tone="neutral">{{ $task->has_weight ? 'Tugas KPI' : 'Tugas Tambahan' }}</x-kpi.badge><x-kpi.badge :tone="$task->status === 'active' ? 'success' : 'neutral'">{{ $task->status === 'active' ? 'Aktif' : 'Dibekukan' }}</x-kpi.badge></div>
            @if($canManage)<div class="flex flex-wrap gap-2"><a href="{{ route('tasks.edit',$task) }}" class="px-4 py-2 text-sm text-teal-800 border border-teal-200 rounded-lg">Edit tugas</a>@if($canDelete ?? $canManage)<form action="{{ route('tasks.destroy',$task) }}" method="POST" onsubmit="return confirm('Hapus tugas ini?')">@csrf @method('DELETE')<button class="px-4 py-2 text-sm text-red-700 border border-red-200 rounded-lg">Hapus</button></form>@endif</div>@endif
        </div>
        @if($task->description)<p class="text-sm text-gray-700 whitespace-pre-line">{{ $task->description }}</p>@endif
        <dl class="grid grid-cols-2 lg:grid-cols-4 gap-4 text-sm">
            @foreach(['Jenis tugas'=>['once'=>'Sekali selesai','daily_split'=>'Harian','cumulative'=>'Kumulatif'][$task->repeat_mode] ?? $task->repeat_mode,'Jenis isian'=>match($task->tracking_mode){'numeric'=>'Angka','text'=>'Teks',default=>'Checklist'},'Divisi'=>$task->division?->name ?? 'Tidak ditentukan','Pembuat'=>$task->creator?->name ?? 'Tidak tersedia','Mulai'=>$task->period_start?->format('d M Y') ?? '-','Selesai'=>$task->period_end?->format('d M Y') ?? '-','Pengisi'=>($task->input_by ?? 'self') === 'self' ? 'Penerima tugas' : 'Atasan / penilai','Lampiran'=>['none'=>'Tidak digunakan','optional'=>'Opsional','required'=>'Wajib'][$task->attachment_policy ?? 'optional']] as $label=>$value)
                <div><dt class="text-xs text-gray-500">{{ $label }}</dt><dd class="mt-1 font-medium break-words">{{ $value }}</dd></div>
            @endforeach
        </dl>
        <div class="p-4 bg-teal-50 border border-teal-100 rounded-xl"><p class="font-semibold text-sm text-teal-900">{{ $task->scoringLabel() }}</p><p class="mt-1 text-xs text-teal-800">Hanya isian yang diterima yang dihitung. Status menunggu keputusan berbeda dari tidak diterima. Bobot tugas merupakan porsi asli dalam divisi.</p></div>
        @if($task->referenceTask)<a class="text-sm text-teal-700 underline" href="{{ route('tasks.show',$task->referenceTask) }}">Referensi: {{ $task->referenceTask->title }}</a>@endif
    </section>
    <section class="bg-white border border-gray-200 rounded-2xl overflow-hidden">
        <div class="p-5 border-b space-y-3"><h3 class="font-semibold">Penerima tugas ({{ isset($assignees) ? $assignees->total() : $assigneesData->count() }})</h3>
            <form method="GET" class="flex flex-wrap gap-3" data-recipient-filter><input type="search" name="search" value="{{ request('search') }}" placeholder="Cari nama penerima" aria-label="Cari nama penerima" class="min-w-0 w-full sm:w-auto sm:flex-1 border-gray-300 rounded-lg"><select name="role" aria-label="Role penerima" class="border-gray-300 rounded-lg"><option value="">Semua role</option>@foreach(\App\Support\TaskPeople::ROLES as $key=>$label)<option value="{{ $key }}" @selected(request('role')===$key)>{{ $label }}</option>@endforeach</select><button class="px-4 py-2 text-white bg-teal-600 rounded-lg">Cari</button></form>
        </div>
        <div class="divide-y divide-gray-100">
            @forelse($assigneesData as $data)
                @php($assignee=$data['assignee'])
                @php($pending=$assignee->entries->filter(fn($entry)=>in_array($entry->validation_status,['pending','checked'],true) && $entry->hasSubmittedValue())->count())
                <article class="p-5">
                    <div class="flex flex-wrap justify-between gap-4"><div><h4 class="font-semibold text-gray-900">{{ $assignee->user->name }}</h4><p class="mt-1 text-xs text-gray-500">{{ \App\Support\TaskPeople::label($assignee->user) }} &middot; Target {{ $task->formatValue($assignee->individual_target) }} &middot; Bobot {{ $assignee->weight_percent !== null ? number_format((float)$assignee->weight_percent,2,',','.').'%' : 'Belum diatur' }}</p>
                        @if($assignee->isFinalized())<p class="mt-2 text-xs text-blue-800">{{ $assignee->isRemoved() ? 'Dinonaktifkan' : 'Dibekukan' }} sejak {{ $assignee->finalized_at->format('d M Y') }}</p>@endif
                    </div><div class="text-right"><p class="text-xs text-gray-500">Nilai tugas saat ini</p><p class="text-2xl font-semibold text-teal-700">{{ number_format($data['percentage'],2,',','.') }}%</p>@if($pending)<p class="text-xs text-amber-800">{{ $pending }} isian menunggu keputusan</p>@endif</div></div>
                    <x-task-daily-detail :assignee="$assignee" :show-fill-link="true" />
                </article>
            @empty<p class="p-8 text-sm text-gray-500 text-center">Tidak ada penerima sesuai pencarian.</p>@endforelse
        </div>
        @isset($assignees)<div class="p-5 border-t">{{ $assignees->links() }}</div>@endisset
    </section>
</div>
</x-app-layout>
