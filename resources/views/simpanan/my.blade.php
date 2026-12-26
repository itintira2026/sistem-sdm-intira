<x-app-layout>
    <x-slot name="header">
        <div>
            <h2 class="text-xl font-semibold leading-tight text-gray-800">
                Simpanan Saya
            </h2>
            <p class="mt-1 text-sm text-gray-500">
                Pantau saldo simpanan Anda dan ajukan penarikan secara online.
            </p>
        </div>
    </x-slot>

    <div class="py-6">
        <div class="mx-auto max-w-6xl sm:px-6 lg:px-8 space-y-6">
            @if (session('success'))
                <div class="p-4 text-sm text-green-800 bg-green-100 border border-green-200 rounded-lg space-y-2">
                    <p>{{ session('success') }}</p>
                    @if (session('new_withdrawal_id') && $account)
                        @php
                            $justCreatedWd = $withdrawals->firstWhere('id', session('new_withdrawal_id'));
                            $justCreatedWa = $justCreatedWd ? $justCreatedWd->buildWhatsappUrl($setting) : null;
                        @endphp
                        @if ($justCreatedWd)
                            <div class="flex flex-wrap gap-2 pt-1">
                                <a href="{{ route('simpanan-saya.pdf', $justCreatedWd) }}"
                                    class="inline-flex items-center gap-1.5 px-3.5 py-2 text-xs font-semibold text-white bg-indigo-600 rounded-lg hover:bg-indigo-700">
                                    1. Download Dokumen PDF
                                </a>
                                @if ($justCreatedWa)
                                    <a href="{{ $justCreatedWa }}" target="_blank" rel="noopener"
                                        class="inline-flex items-center gap-1.5 px-3.5 py-2 text-xs font-semibold text-white bg-green-600 rounded-lg hover:bg-green-700">
                                        2. Kirim ke WA Admin
                                    </a>
                                @else
                                    <span class="inline-flex items-center px-3 py-2 text-xs text-amber-800 bg-amber-100 rounded-lg">
                                        No. WA Admin belum diatur di Pengaturan Simpanan
                                    </span>
                                @endif
                            </div>
                        @endif
                    @endif
                </div>
            @endif

            @if (session('error'))
                <div class="p-4 text-sm text-red-800 bg-red-100 border border-red-200 rounded-lg">
                    {{ session('error') }}
                </div>
            @endif

            @if ($errors->any())
                <div class="p-4 text-sm text-red-800 bg-red-100 border border-red-200 rounded-lg">
                    <ul class="list-disc list-inside space-y-1">
                        @foreach ($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            @if (!$account)
                <div class="p-8 text-center bg-white border border-gray-200 rounded-xl shadow-sm">
                    <h3 class="text-lg font-semibold text-gray-800">Rekening Simpanan Belum Terdaftar</h3>
                    <p class="mt-2 text-sm text-gray-500">
                        Data rekening simpanan Anda belum tersedia atau belum dihubungkan ke akun ini. Silakan hubungi tim HR atau Finance.
                    </p>
                </div>
            @else
                @php
                    $pb = $account->pending_breakdown;
                @endphp

                {{-- Kartu Saldo Pribadi (Ringkasan Utama) --}}
                <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
                    <div class="p-5 bg-teal-600 text-white rounded-xl shadow-sm">
                        <p class="text-xs font-semibold uppercase opacity-80">Total Saldo Simpanan</p>
                        <p class="mt-2 text-2xl font-bold">Rp {{ number_format($account->total_saldo, 0, ',', '.') }}</p>
                        <p class="mt-1 text-xs opacity-90">ID: {{ $account->kode_karyawan }} &middot; {{ $account->status }}</p>
                    </div>

                    <div class="p-5 bg-white border border-gray-200 rounded-xl shadow-sm">
                        <div class="flex items-center justify-between gap-2">
                            <p class="text-xs font-semibold text-gray-500 uppercase">Saldo Bisa Ditarik</p>
                            @if ($pb['total_pending'] > 0)
                                <span class="px-2 py-0.5 text-[11px] font-semibold text-amber-800 bg-amber-100 rounded-full">
                                    Pending: Rp {{ number_format($pb['total_pending'], 0, ',', '.') }}
                                </span>
                            @endif
                        </div>
                        <p class="mt-2 text-2xl font-bold text-green-700">Rp {{ number_format($pb['sisa_total'], 0, ',', '.') }}</p>
                        @if ($pb['total_pending'] > 0)
                            <p class="mt-1 text-xs text-gray-600">
                                Rp {{ number_format($pb['total_kotor'], 0, ',', '.') }} (Wajib+Sukarela) &minus;
                                <span class="font-semibold text-amber-700">Rp {{ number_format($pb['total_pending'], 0, ',', '.') }} pending</span>
                            </p>
                        @else
                            <p class="mt-1 text-xs text-gray-500">Wajib + Sukarela (Simpanan Pokok ditahan)</p>
                        @endif
                    </div>

                    <div class="p-5 bg-white border border-gray-200 rounded-xl shadow-sm">
                        <p class="text-xs font-semibold text-gray-500 uppercase">Total Sudah Ditarik</p>
                        <p class="mt-2 text-2xl font-bold text-rose-600">Rp {{ number_format($account->total_penarikan, 0, ',', '.') }}</p>
                        <p class="mt-1 text-xs text-gray-500">Rek: {{ $account->no_rekening ?: 'Belum diisi' }}</p>
                    </div>
                </div>

                {{-- Kartu Rincian per Jenis Simpanan --}}
                <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
                    <div class="p-5 bg-white border border-gray-200 rounded-xl shadow-sm">
                        <div class="flex items-center justify-between">
                            <p class="text-xs font-semibold text-gray-500 uppercase">Total Simpanan Pokok</p>
                            <span class="px-2 py-0.5 text-[11px] font-semibold text-amber-800 bg-amber-100 rounded-full">Ditahan</span>
                        </div>
                        <p class="mt-2 text-2xl font-bold text-gray-800">Rp {{ number_format($account->saldo_pokok, 0, ',', '.') }}</p>
                        <p class="mt-1 text-xs text-gray-500">Tidak dapat ditarik selama menjadi anggota</p>
                    </div>

                    <div class="p-5 bg-white border border-gray-200 rounded-xl shadow-sm">
                        <div class="flex items-center justify-between gap-2">
                            <p class="text-xs font-semibold text-gray-500 uppercase">Total Simpanan Wajib</p>
                            @if ($pb['pending_wajib'] > 0)
                                <span class="px-2 py-0.5 text-[11px] font-semibold text-amber-800 bg-amber-100 rounded-full">
                                    Pending &minus;Rp {{ number_format($pb['pending_wajib'], 0, ',', '.') }}
                                </span>
                            @endif
                        </div>
                        <p class="mt-2 text-2xl font-bold text-gray-800">Rp {{ number_format($account->saldo_wajib, 0, ',', '.') }}</p>
                        @if ($pb['pending_wajib'] > 0)
                            <p class="mt-1 text-xs text-gray-600">
                                Sisa bisa ditarik: <strong class="text-green-700">Rp {{ number_format($pb['sisa_wajib'], 0, ',', '.') }}</strong>
                            </p>
                        @else
                            <p class="mt-1 text-xs text-gray-500">Iuran wajib rutin bulanan</p>
                        @endif
                    </div>

                    <div class="p-5 bg-white border border-gray-200 rounded-xl shadow-sm">
                        <div class="flex items-center justify-between gap-2">
                            <p class="text-xs font-semibold text-gray-500 uppercase">Total Simpanan Sukarela</p>
                            @if ($pb['pending_sukarela'] > 0)
                                <span class="px-2 py-0.5 text-[11px] font-semibold text-amber-800 bg-amber-100 rounded-full">
                                    Pending &minus;Rp {{ number_format($pb['pending_sukarela'], 0, ',', '.') }}
                                </span>
                            @endif
                        </div>
                        <p class="mt-2 text-2xl font-bold text-blue-700">Rp {{ number_format($account->saldo_sukarela, 0, ',', '.') }}</p>
                        @if ($pb['pending_sukarela'] > 0)
                            <p class="mt-1 text-xs text-gray-600">
                                Sisa bisa ditarik: <strong class="text-green-700">Rp {{ number_format($pb['sisa_sukarela'], 0, ',', '.') }}</strong>
                            </p>
                        @else
                            <p class="mt-1 text-xs text-gray-500">Dapat diajukan penarikan kapan saja</p>
                        @endif
                    </div>
                </div>

                @if ($pb['total_pending'] > 0)
                    <div class="p-4 text-xs text-amber-900 bg-amber-50 border border-amber-200 rounded-xl">
                        <strong>Info Pengajuan Menunggu Approval:</strong>
                        Saat ini terdapat pengajuan penarikan sebesar <strong>Rp {{ number_format($pb['total_pending'], 0, ',', '.') }}</strong> yang sedang menunggu persetujuan
                        (alokasi pemotongan:
                        @if ($pb['pending_sukarela'] > 0)
                            Simpanan Sukarela <strong>Rp {{ number_format($pb['pending_sukarela'], 0, ',', '.') }}</strong>{{ $pb['pending_wajib'] > 0 ? ' + ' : '' }}
                        @endif
                        @if ($pb['pending_wajib'] > 0)
                            Simpanan Wajib <strong>Rp {{ number_format($pb['pending_wajib'], 0, ',', '.') }}</strong>
                        @endif
                        ), sehingga sisa saldo yang masih bisa diajukan adalah <strong>Rp {{ number_format($pb['sisa_total'], 0, ',', '.') }}</strong>.
                        Jika pengajuan dibatalkan atau ditolak, saldo tersebut otomatis kembali tersedia.
                    </div>
                @endif

                {{-- Form Pengajuan Penarikan & Status Pengajuan --}}
                <div class="grid grid-cols-1 gap-6 lg:grid-cols-2">
                    <div class="p-6 bg-white border border-gray-200 rounded-xl shadow-sm">
                        <h3 class="text-base font-semibold text-gray-800 mb-1">Ajukan Penarikan Simpanan</h3>
                        <p class="text-xs text-gray-500 mb-4">
                            Maksimal penarikan: <strong class="text-green-700">Rp {{ number_format($account->saldo_tersedia, 0, ',', '.') }}</strong>.
                            Simpanan Pokok sebesar Rp {{ number_format($account->saldo_pokok, 0, ',', '.') }} ditahan dan tidak dapat ditarik.
                        </p>

                        <form method="POST" action="{{ route('simpanan-saya.withdraw') }}" class="space-y-3">
                            @csrf
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-1">Nominal Penarikan (Rp)</label>
                                <input type="number" name="jumlah_diajukan" min="1000" max="{{ (int) $account->saldo_tersedia }}" step="1000" required
                                    placeholder="Masukkan nominal..."
                                    class="w-full px-3 py-2 text-sm border border-gray-300 rounded-lg">
                            </div>

                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-1">No. Rekening Tujuan</label>
                                <input type="text" name="no_rekening_tujuan" value="{{ old('no_rekening_tujuan', $account->no_rekening) }}" required
                                    placeholder="Nomor rekening transfer"
                                    class="w-full px-3 py-2 text-sm border border-gray-300 rounded-lg">
                            </div>

                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-1">Keperluan / Alasan (Opsional)</label>
                                <textarea name="alasan" rows="2" placeholder="Contoh: Keperluan keluarga"
                                    class="w-full px-3 py-2 text-sm border border-gray-300 rounded-lg">{{ old('alasan') }}</textarea>
                            </div>

                            <button type="submit" {{ $account->saldo_tersedia < 1000 ? 'disabled' : '' }}
                                class="w-full px-4 py-2.5 text-sm font-semibold text-white bg-teal-600 rounded-lg hover:bg-teal-700 disabled:opacity-50 disabled:cursor-not-allowed">
                                Kirim Pengajuan Penarikan
                            </button>
                        </form>
                    </div>

                    <div class="p-6 bg-white border border-gray-200 rounded-xl shadow-sm">
                        <h3 class="text-base font-semibold text-gray-800 mb-4">Status Pengajuan Penarikan</h3>
                        <div class="space-y-3 max-h-80 overflow-y-auto">
                            @forelse ($withdrawals as $wd)
                                <div class="p-3.5 border border-gray-200 rounded-lg">
                                    <div class="flex items-center justify-between gap-2">
                                        <span class="font-mono text-xs font-semibold text-gray-800">{{ $wd->kode_pengajuan }}</span>
                                        @if ($wd->status === 'pending')
                                            <span class="px-2 py-0.5 text-xs font-semibold text-amber-800 bg-amber-100 rounded-full">Menunggu Approval</span>
                                        @elseif ($wd->status === 'approved')
                                            <span class="px-2 py-0.5 text-xs font-semibold text-green-800 bg-green-100 rounded-full">Disetujui</span>
                                        @elseif ($wd->status === 'rejected')
                                            <span class="px-2 py-0.5 text-xs font-semibold text-red-800 bg-red-100 rounded-full">Ditolak</span>
                                        @else
                                            <span class="px-2 py-0.5 text-xs font-semibold text-gray-600 bg-gray-100 rounded-full">Dibatalkan</span>
                                        @endif
                                    </div>
                                    <div class="mt-1 flex items-center justify-between">
                                        <span class="text-sm font-bold text-gray-900">Rp {{ number_format($wd->jumlah_diajukan, 0, ',', '.') }}</span>
                                        <span class="text-xs text-gray-500">{{ $wd->created_at->format('d/m/Y H:i') }}</span>
                                    </div>
                                    @if ($wd->catatan_admin)
                                        <p class="mt-1 text-xs text-gray-600">Catatan: {{ $wd->catatan_admin }}</p>
                                    @endif
                                    <div class="mt-2.5 flex flex-wrap items-center justify-between gap-2">
                                        <div class="flex flex-wrap items-center gap-2">
                                            <a href="{{ route('simpanan-saya.pdf', $wd) }}"
                                                class="inline-flex items-center px-2.5 py-1 text-xs font-medium text-indigo-700 bg-indigo-50 rounded-lg hover:bg-indigo-100">
                                                Download PDF
                                            </a>
                                            @php $waUrl = $wd->buildWhatsappUrl($setting); @endphp
                                            @if ($wd->status === 'pending' && $waUrl)
                                                <a href="{{ $waUrl }}" target="_blank" rel="noopener"
                                                    class="inline-flex items-center px-2.5 py-1 text-xs font-medium text-green-700 bg-green-50 rounded-lg hover:bg-green-100">
                                                    Kirim WA Admin
                                                </a>
                                            @endif
                                            @php
                                                $wdDocs = array_values(array_filter([
                                                    $wd->bukti_transfer,
                                                    $wd->dokumen_ttd,
                                                    $wd->dokumen_instruksi,
                                                ]));
                                            @endphp
                                            @foreach ($wdDocs as $idx => $docPath)
                                                <a href="{{ asset('storage/' . $docPath) }}" target="_blank" class="text-xs font-medium text-teal-600 hover:underline">
                                                    Lampiran {{ $idx + 1 }}
                                                </a>
                                            @endforeach
                                        </div>

                                        @if ($wd->status === 'pending')
                                            <form method="POST" action="{{ route('simpanan-saya.cancel', $wd) }}"
                                                onsubmit="return confirm('Batalkan pengajuan penarikan ini?')">
                                                @csrf
                                                @method('PATCH')
                                                <button type="submit" class="text-xs font-medium text-rose-600 hover:underline">
                                                    Batalkan
                                                </button>
                                            </form>
                                        @endif
                                    </div>
                                </div>
                            @empty
                                <p class="text-sm text-gray-500 text-center py-6">Belum ada pengajuan penarikan.</p>
                            @endforelse
                        </div>
                    </div>
                </div>

                {{-- Riwayat Mutasi Pribadi --}}
                <div class="bg-white border border-gray-200 rounded-xl shadow-sm overflow-hidden">
                    <div class="px-6 py-4 border-b border-gray-200">
                        <h3 class="text-base font-semibold text-gray-800">Riwayat Mutasi Simpanan Saya</h3>
                    </div>
                    <div class="overflow-x-auto">
                        <table class="min-w-full divide-y divide-gray-200 text-sm">
                            <thead class="bg-gray-50 text-xs font-semibold text-gray-600 uppercase">
                                <tr>
                                    <th class="px-4 py-3 text-left">Tanggal</th>
                                    <th class="px-4 py-3 text-left">Jenis</th>
                                    <th class="px-4 py-3 text-right">Pokok</th>
                                    <th class="px-4 py-3 text-right">Wajib</th>
                                    <th class="px-4 py-3 text-right">Sukarela</th>
                                    <th class="px-4 py-3 text-right">Mutasi</th>
                                    <th class="px-4 py-3 text-right">Saldo Akhir</th>
                                    <th class="px-4 py-3 text-left">Keterangan</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-100">
                                @forelse ($transactions as $trx)
                                    <tr>
                                        <td class="px-4 py-3 whitespace-nowrap">{{ $trx->tanggal->format('d/m/Y') }}</td>
                                        <td class="px-4 py-3 whitespace-nowrap">{{ $trx->type_label }}</td>
                                        <td class="px-4 py-3 text-right whitespace-nowrap">{{ number_format($trx->amount_pokok, 0, ',', '.') }}</td>
                                        <td class="px-4 py-3 text-right whitespace-nowrap">{{ number_format($trx->amount_wajib, 0, ',', '.') }}</td>
                                        <td class="px-4 py-3 text-right whitespace-nowrap">{{ number_format($trx->amount_sukarela, 0, ',', '.') }}</td>
                                        <td class="px-4 py-3 text-right font-semibold whitespace-nowrap {{ $trx->total_amount < 0 ? 'text-rose-600' : 'text-green-700' }}">
                                            {{ $trx->total_amount >= 0 ? '+' : '' }}{{ number_format($trx->total_amount, 0, ',', '.') }}
                                        </td>
                                        <td class="px-4 py-3 text-right font-semibold whitespace-nowrap">{{ number_format($trx->saldo_after, 0, ',', '.') }}</td>
                                        <td class="px-4 py-3 text-gray-600">{{ $trx->keterangan ?: '-' }}</td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="8" class="px-4 py-8 text-center text-gray-500">Belum ada riwayat mutasi.</td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                    <div class="p-4 border-t border-gray-200">
                        {{ $transactions->links() }}
                    </div>
                </div>
            @endif
        </div>
    </div>
</x-app-layout>
