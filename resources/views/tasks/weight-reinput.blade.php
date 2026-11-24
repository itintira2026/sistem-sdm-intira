<x-app-layout>
<x-slot name="visualTheme">kpi</x-slot>
<x-slot name="header"><div class="kpi-page-heading"><span class="kpi-heading-icon"><x-kpi.icon name="chart" /></span><div class="min-w-0 flex-1"><h2 class="text-xl font-semibold">Bobot Personal &amp; Target - {{ $targetUser->name }}</h2><p class="text-sm text-gray-500">Perubahan hanya berlaku untuk orang ini. Kadiv hanya dapat mengubah tugas divisinya.</p></div></div></x-slot>
<div class="max-w-4xl mx-auto p-6 space-y-5">
<form method="GET" class="flex flex-wrap gap-3 items-end">
    @if($delegatedWeights ?? false)<input type="hidden" name="division_scope" value="{{ $divisionScope }}"><p class="w-full text-xs text-teal-800">Delegasi FO: hanya bobot tugas divisi yang diizinkan. Target personal tetap dikelola Kadiv.</p>@endif
    <label class="text-sm">Bulan<input type="month" name="month" value="{{ $month->format('Y-m') }}" required class="block border-gray-300 rounded-lg"></label><button class="px-4 py-2 bg-white border rounded-lg">Tampilkan</button>
    <a class="py-2 text-sm text-teal-700" href="{{ route('tasks.assigned',['month'=>$month->month,'year'=>$month->year]) }}">Kembali ke daftar orang</a>
</form>
@if(session('success'))<p class="p-4 bg-green-50 text-green-800 rounded-lg">{{ session('success') }}</p>@endif
@if($errors->any())<p class="p-4 bg-red-50 text-red-800 rounded-lg">{{ $errors->first() }}</p>@endif
@if(!$editable)<p class="p-3 bg-yellow-50 text-yellow-800">Bulan lewat hanya dapat diubah Superadmin.</p>@endif
@if($assignments->isEmpty())<p class="p-6 bg-white border rounded-lg">Tidak ada tugas aktif yang dapat diatur pada bulan ini.</p>
@else
<form method="POST" action="{{ route('tasks.weight-reinput.update',$targetUser) }}" class="space-y-4" x-data="{
    weights: @js($assignments->mapWithKeys(fn($a)=>[(string)$a->id=>old('weights.'.$a->id,$a->weight_percent ?? '')])), budgets: @js($budgets),
    total(group) { return group.ids.reduce((sum,id)=>sum+Number(this.weights[id] || 0),0); },
    get valid() { return this.budgets.every(g=>g.expected!==null &amp;&amp; Math.abs(this.total(g)-g.expected)&lt;0.000001); }
}">
@csrf @method('PUT') @if($delegatedWeights ?? false)<input type="hidden" name="division_scope" value="{{ $divisionScope }}">@endif<input type="hidden" name="month" value="{{ $month->format('Y-m') }}">
@foreach($budgets as $i=>$budget)
<div class="p-3 space-y-1 text-sm text-teal-800 rounded-lg bg-teal-50">
    <p class="font-medium">{{ $budget['label'] }}</p>
    <p>Total bobot asli KPI Tugas (target {{ $budget['expected'] === null ? 'belum diatur' : number_format($budget['expected'], 2, ',', '.').'%' }}):
        <strong x-text="total(budgets[{{ $i }}]).toLocaleString('id-ID', { maximumFractionDigits: 2 }) + '%'"
            :class="budgets[{{ $i }}].expected !== null &amp;&amp; Math.abs(total(budgets[{{ $i }}])-budgets[{{ $i }}].expected) < 0.000001 ? 'text-green-700' : 'text-amber-800'"></strong>
    </p>
    @if($budget['expected'] !== null)
        <p class="text-xs">Ubah pembagian bobot semua tugas di bawah hingga total sesuai target, lalu simpan sekaligus.</p>
    @else
        <p class="text-xs text-amber-800">Atur komposisi divisi terlebih dahulu agar target bobot tersedia.</p>
    @endif
</div>
@endforeach
<div class="bg-white border rounded-lg divide-y">
@foreach($assignments as $assignment)
    <div class="p-4 grid sm:grid-cols-3 gap-3 items-end">
        <div><a class="font-medium text-teal-700" href="{{ route('tasks.show',$assignment->task_id) }}">{{ $assignment->task->title }}</a><p class="text-xs text-gray-500">{{ $assignment->task->division?->name }} / {{ $assignment->task->period_start?->format('d/m') }} - {{ $assignment->task->period_end?->format('d/m/Y') }}</p><p class="mt-1 text-xs text-teal-800">{{ $assignment->task->scoringLabel() }}</p></div>
        <label class="text-sm">Bobot asli (%)<input name="weights[{{ $assignment->id }}]" x-model="weights['{{ $assignment->id }}']" type="number" min="0" max="100" step="0.01" required @disabled(!$editable) class="block w-full border-gray-300 rounded-lg"></label>
        <label class="text-sm">Target {{ $assignment->task->unit }}<input name="targets[{{ $assignment->id }}]" value="{{ old('targets.'.$assignment->id,$assignment->individual_target) }}" type="number" min="{{ $assignment->task->numeric_scoring === 'proportional' ? '0.01' : '0' }}" @required($assignment->task->numeric_scoring === 'proportional') step="0.01" @if($assignment->task->unit_type==='percent') max="100" @endif @disabled(!$editable || ($delegatedWeights ?? false) || $assignment->task->tracking_mode!=='numeric') class="block w-full border-gray-300 rounded-lg"></label>
    </div>
@endforeach
</div>
<p class="text-sm text-gray-500">Perubahan bobot memengaruhi kontribusi seluruh bulan, termasuk laporan yang sudah diterima. Total bobot personal harus sesuai porsi Tugas divisi agar nilai gabungan konsisten. Bobot default tugas dan bobot orang lain tidak berubah.</p>
<button :disabled="!valid" @disabled(!$editable) class="px-4 py-2 bg-teal-600 text-white rounded-lg disabled:opacity-40">Simpan Bobot Personal</button>
</form>
@endif
</div>
</x-app-layout>
