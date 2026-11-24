@if(auth()->user()->hasAnyRole(['kadiv','superadmin']))
<section class="p-4 space-y-4 bg-white border border-gray-200 rounded-2xl sm:p-5" data-task-delegations>
    <div><h3 class="font-semibold">Delegasi Korwil</h3><p class="mt-1 text-xs text-gray-600">Izin membuat tugas dan membagi bobot FO aktif di cabang Korwil, khusus divisi dan bulan ini. Komposisi serta penilaian AM tetap dikelola seperti biasa.</p></div>
    @if($errors->any())<p role="alert" class="text-sm text-red-700">{{ $errors->first() }}</p>@endif
    @role('kadiv')
    <form action="{{ route('task-delegations.store') }}" method="POST" class="flex flex-wrap items-end gap-3">
        @csrf<input type="hidden" name="month" value="{{ $startOfMonth->format('Y-m') }}">
        <label class="flex-1 min-w-0 text-sm">Korwil<select name="korwil_id" required class="block w-full mt-1 border-gray-300 rounded-lg"><option value="">Pilih Korwil</option>@foreach(($delegationCandidates ?? collect()) as $candidate)<option value="{{ $candidate->id }}">{{ $candidate->name }}</option>@endforeach</select></label>
        <button class="px-4 py-3 text-sm font-semibold text-white bg-teal-700 rounded-lg">Berikan izin bulan ini</button>
    </form>
    @endrole
    <div class="space-y-3">
    @forelse(($taskDelegations ?? collect()) as $grant)
        @php
            $usable = !$grant->revoked_at && $grant->period_month->gte(now()->startOfMonth()) && $grant->korwil?->is_active && $grant->korwil->hasRole('korwil') && $grant->grantor?->is_active && $grant->grantor->hasRole('kadiv') && (int)$grant->grantor->division_id === (int)$grant->division_id;
        @endphp
        <div class="flex flex-wrap items-center justify-between gap-3 p-3 border rounded-lg">
            <div class="min-w-0 text-sm"><p class="font-medium break-words">{{ $grant->korwil?->name }} · {{ $grant->division?->name }}</p><p class="text-xs text-gray-500">{{ $grant->period_month->translatedFormat('F Y') }} · Penerima: FO · Pemberi: {{ $grant->grantor?->name }}</p><p class="mt-1 text-xs {{ $usable ? 'text-teal-800' : 'text-gray-500' }}">{{ $grant->revoked_at ? 'Dicabut' : ($usable ? 'Izin aktif; cabang dan komposisi diperiksa saat digunakan' : 'Tidak berlaku / perlu diperbarui Kadiv') }}</p></div>
            @if(!$grant->revoked_at)<form action="{{ route('task-delegations.destroy',$grant) }}" method="POST" onsubmit="return confirm('Cabut izin? Tugas dan laporan lama tetap tersimpan.')">@csrf @method('DELETE')<button class="px-3 py-3 text-sm text-red-700 border border-red-200 rounded-lg">Cabut izin</button></form>@endif
        </div>
    @empty<p class="text-sm text-gray-500">Belum ada delegasi pada bulan ini.</p>@endforelse
    </div>
</section>
@endif
