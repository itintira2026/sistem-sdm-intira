<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <a href="{{ route('simpanan.index') }}" class="text-xs font-medium text-teal-600 hover:underline">&larr; Kembali ke Daftar Simpanan</a>
                <h2 class="mt-1 text-xl font-semibold leading-tight text-gray-800">
                    {{ $account->nama }} <span class="text-sm font-mono text-gray-500">({{ $account->kode_karyawan }})</span>
                </h2>
                <p class="text-xs text-gray-500 mt-0.5">
                    Wilayah: <strong class="text-gray-700">{{ $karyawan->wilayah ?: '-' }}</strong>
                    &middot; Rekening: <strong class="font-mono text-gray-700">{{ $karyawan->no_rekening ?: '-' }}</strong>
                    &middot; Masa Kerja: <strong class="text-gray-700">{{ $karyawan->masa_kerja }}</strong>
                    @if ($karyawan->tanggal_resign)
                        &middot; <span class="text-rose-600 font-semibold">Resign: {{ $karyawan->tanggal_resign->format('d/m/Y') }}</span>
                    @endif
                </p>
            </div>
            <div class="flex items-center gap-2">
                @if ($account->status === 'AKTIF')
                    <span class="px-3 py-1 text-xs font-semibold text-green-700 bg-green-100 rounded-full">AKTIF</span>
                @else
                    <span class="px-3 py-1 text-xs font-semibold text-gray-700 bg-gray-200 rounded-full">NON AKTIF</span>
                @endif
            </div>
        </div>
    </x-slot>

    <div class="py-6">
        <div class="mx-auto max-w-7xl sm:px-6 lg:px-8 space-y-6">
            @if (session('success'))
                <div class="p-4 text-sm text-green-800 bg-green-100 border border-green-200 rounded-lg">
                    {{ session('success') }}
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

            {{-- Ringkasan Saldo --}}
            <div class="grid grid-cols-2 gap-4 lg:grid-cols-5">
                <div class="p-4 bg-white border border-gray-200 rounded-xl">
                    <p class="text-xs text-gray-500">Simpanan Pokok (Ditahan)</p>
                    <p class="mt-1 text-lg font-bold text-gray-800">Rp {{ number_format($account->saldo_pokok, 0, ',', '.') }}</p>
                </div>
                <div class="p-4 bg-white border border-gray-200 rounded-xl">
                    <p class="text-xs text-gray-500">Simpanan Wajib</p>
                    <p class="mt-1 text-lg font-bold text-gray-800">Rp {{ number_format($account->saldo_wajib, 0, ',', '.') }}</p>
                </div>
                <div class="p-4 bg-white border border-gray-200 rounded-xl">
                    <p class="text-xs text-gray-500">Simpanan Sukarela</p>
                    <p class="mt-1 text-lg font-bold text-blue-700">Rp {{ number_format($account->saldo_sukarela, 0, ',', '.') }}</p>
                </div>
                <div class="p-4 bg-white border border-gray-200 rounded-xl">
                    <p class="text-xs text-gray-500">Total Penarikan</p>
                    <p class="mt-1 text-lg font-bold text-rose-600">Rp {{ number_format($account->total_penarikan, 0, ',', '.') }}</p>
                </div>
                <div class="p-4 bg-teal-50 border border-teal-200 rounded-xl">
                    <p class="text-xs text-teal-700 font-medium">Total Saldo (Bisa Ditarik: Rp {{ number_format($account->saldo_tersedia, 0, ',', '.') }})</p>
                    <p class="mt-1 text-xl font-bold text-teal-800">Rp {{ number_format($account->total_saldo, 0, ',', '.') }}</p>
                </div>
            </div>

            {{-- Form Tambah Simpanan Manual (Pilih Pokok / Wajib / Sukarela secara dinamis) --}}
            <div class="p-6 bg-white border border-gray-200 rounded-xl shadow-sm">
                <div class="flex flex-wrap items-center justify-between gap-2 mb-4">
                    <div>
                        <h3 class="text-base font-semibold text-gray-800">Tambah Simpanan Manual</h3>
                        <p id="manualDepositHint" class="text-xs text-gray-500">
                            Pilih jenis simpanan yang ingin ditambah. Opsi Pokok &amp; Wajib otomatis hilang bila sudah terpenuhi.
                        </p>
                    </div>
                    <a href="{{ route('karyawan.index', ['search' => $karyawan->kode_karyawan]) }}"
                        class="text-xs font-medium text-teal-700 hover:underline">
                        Edit biodata di Data Karyawan &rarr;
                    </a>
                </div>
                <form method="POST" action="{{ route('simpanan.transactions.store', $account) }}" class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-5 items-end">
                    @csrf
                    <div>
                        <label class="block text-xs font-medium text-gray-600 mb-1">Tanggal</label>
                        <input type="date" id="manual_tanggal" name="tanggal" value="{{ old('tanggal', now()->toDateString()) }}" required
                            onchange="refreshManualTargetOptions()"
                            class="w-full px-3 py-2 text-sm border border-gray-300 rounded-lg">
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-gray-600 mb-1">Jenis Simpanan</label>
                        <select id="manual_target_simpanan" name="target_simpanan" required
                            onchange="syncManualNominalHint()"
                            class="w-full px-3 py-2 text-sm border border-gray-300 rounded-lg">
                            <option value="sukarela">Simpanan Sukarela</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-gray-600 mb-1">Nominal (Rp)</label>
                        <input type="number" id="manual_jumlah" name="jumlah" min="1" step="1" value="{{ old('jumlah') }}" required placeholder="Contoh: 50000"
                            class="w-full px-3 py-2 text-sm border border-gray-300 rounded-lg">
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-gray-600 mb-1">Keterangan</label>
                        <input type="text" name="keterangan" value="{{ old('keterangan') }}" placeholder="Contoh: Setoran bulan ini"
                            class="w-full px-3 py-2 text-sm border border-gray-300 rounded-lg">
                    </div>
                    <div>
                        <button type="submit" class="w-full px-4 py-2 text-sm font-medium text-white bg-teal-600 rounded-lg hover:bg-teal-700">
                            + Tambah Simpanan
                        </button>
                    </div>
                </form>
            </div>

            {{-- Riwayat Mutasi --}}
            <div class="bg-white border border-gray-200 rounded-xl shadow-sm">
                <div class="px-6 py-4 border-b border-gray-200">
                    <h3 class="text-base font-semibold text-gray-800">Riwayat Mutasi Simpanan</h3>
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
                                <th class="px-4 py-3 text-right">Total Mutasi</th>
                                <th class="px-4 py-3 text-right">Saldo Akhir</th>
                                <th class="px-4 py-3 text-left">Keterangan</th>
                                <th class="px-4 py-3 text-center">Aksi</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100">
                            @forelse ($transactions as $trx)
                                @php
                                    $isPastWindow = $trx->isPastEditWindow();
                                    $canEdit = $trx->canBeEditedBy(auth()->user());
                                    $ralatPayload = [
                                        'action' => route('simpanan.transactions.update', $trx),
                                        'nama' => $account->nama,
                                        'type' => $trx->type,
                                        'type_label' => $trx->type_label,
                                        'tanggal' => $trx->tanggal->format('Y-m-d'),
                                        'amount_pokok' => (float) $trx->amount_pokok,
                                        'amount_wajib' => (float) $trx->amount_wajib,
                                        'amount_sukarela' => (float) $trx->amount_sukarela,
                                        'keterangan' => $trx->keterangan ?? '',
                                        'is_past_window' => $isPastWindow,
                                    ];
                                @endphp
                                <tr class="hover:bg-gray-50">
                                    <td class="px-4 py-3 whitespace-nowrap text-gray-700">{{ $trx->tanggal->format('d/m/Y') }}</td>
                                    <td class="px-4 py-3 whitespace-nowrap">
                                        <span class="px-2 py-0.5 text-xs font-medium rounded-full {{ $trx->total_amount < 0 ? 'bg-rose-100 text-rose-700' : 'bg-teal-100 text-teal-700' }}">
                                            {{ $trx->type_label }}
                                        </span>
                                    </td>
                                    <td class="px-4 py-3 text-right whitespace-nowrap">{{ number_format($trx->amount_pokok, 0, ',', '.') }}</td>
                                    <td class="px-4 py-3 text-right whitespace-nowrap">{{ number_format($trx->amount_wajib, 0, ',', '.') }}</td>
                                    <td class="px-4 py-3 text-right whitespace-nowrap">{{ number_format($trx->amount_sukarela, 0, ',', '.') }}</td>
                                    <td class="px-4 py-3 text-right font-semibold whitespace-nowrap {{ $trx->total_amount < 0 ? 'text-rose-600' : 'text-green-700' }}">
                                        {{ $trx->total_amount >= 0 ? '+' : '' }}{{ number_format($trx->total_amount, 0, ',', '.') }}
                                    </td>
                                    <td class="px-4 py-3 text-right font-semibold text-gray-900 whitespace-nowrap">{{ number_format($trx->saldo_after, 0, ',', '.') }}</td>
                                    <td class="px-4 py-3 text-gray-600">{{ $trx->keterangan ?: '-' }}</td>
                                    <td class="px-4 py-3 text-center whitespace-nowrap">
                                        @if ($canEdit)
                                            <div class="inline-flex gap-1.5">
                                                <button type="button" onclick='openRalatModal(@json($ralatPayload))'
                                                    class="px-2.5 py-1 text-xs font-medium rounded-lg {{ $isPastWindow ? 'text-rose-800 bg-rose-100 hover:bg-rose-200' : 'text-amber-800 bg-amber-100 hover:bg-amber-200' }}">
                                                    {{ $isPastWindow ? 'Ralat (>H+3)' : 'Ralat' }}
                                                </button>
                                                <form method="POST" action="{{ route('simpanan.transactions.destroy', $trx) }}"
                                                    onsubmit="return confirm('{{ $isPastWindow ? 'PERHATIAN (SUPERADMIN): Transaksi ini sudah melewati batas H+3 hari. Yakin ingin tetap menghapus transaksi ini? Saldo akan dihitung ulang.' : 'Hapus transaksi ini? Saldo akan otomatis dihitung ulang.' }}')">
                                                    @csrf
                                                    @method('DELETE')
                                                    @if ($isPastWindow)
                                                        <input type="hidden" name="confirm_override" value="1">
                                                    @endif
                                                    <button type="submit"
                                                        class="px-2.5 py-1 text-xs font-medium text-rose-700 bg-rose-50 rounded-lg hover:bg-rose-100">
                                                        Hapus
                                                    </button>
                                                </form>
                                            </div>
                                        @else
                                            <span class="px-2 py-0.5 text-[11px] font-medium text-gray-500 bg-gray-100 rounded-full" title="Melewati batas H+3 hari. Hanya Superadmin yang dapat meralat.">
                                                Terkunci (&gt;H+3)
                                            </span>
                                        @endif
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="9" class="px-4 py-8 text-center text-gray-500">Belum ada mutasi transaksi.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                <div class="p-4 border-t border-gray-200">
                    {{ $transactions->links() }}
                </div>
            </div>
        </div>
    </div>

    {{-- Modal Ralat Transaksi --}}
    <div id="modalRalatTrx" class="fixed inset-0 z-50 hidden bg-gray-900 bg-opacity-50 flex items-center justify-center p-4">
        <div class="w-full max-w-md bg-white rounded-xl shadow-xl">
            <div class="flex items-center justify-between px-6 py-4 border-b border-gray-200">
                <h3 class="text-base font-semibold text-gray-800">Ralat Transaksi Simpanan</h3>
                <button type="button" onclick="document.getElementById('modalRalatTrx').classList.add('hidden')" class="text-gray-400">&times;</button>
            </div>
            <form id="formRalatTrx" method="POST" class="p-6 space-y-3" onsubmit="return confirmRalatSubmit()">
                @csrf
                @method('PUT')
                <input type="hidden" name="confirm_override" id="ralat_confirm_override" value="0">
                <p id="ralatInfo" class="text-xs text-amber-900 bg-amber-50 p-3 rounded-lg border border-amber-200"></p>
                <p id="ralatOverrideWarning" class="hidden text-xs font-medium text-rose-800 bg-rose-50 p-3 rounded-lg border border-rose-200">
                    PERHATIAN (SUPERADMIN): Transaksi ini sudah melewati batas H+3 hari. Anda akan diminta konfirmasi sebelum perubahan disimpan.
                </p>

                <div>
                    <label class="block text-xs font-medium text-gray-600 mb-1">Tanggal *</label>
                    <input type="date" name="tanggal" id="ralat_tanggal" required class="w-full px-3 py-2 text-sm border border-gray-300 rounded-lg">
                </div>

                <div class="grid grid-cols-3 gap-2">
                    <div>
                        <label class="block text-xs font-medium text-gray-600 mb-1">Pokok (Rp)</label>
                        <input type="number" name="amount_pokok" id="ralat_pokok" step="1" required class="w-full px-3 py-2 text-sm border border-gray-300 rounded-lg">
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-gray-600 mb-1">Wajib (Rp)</label>
                        <input type="number" name="amount_wajib" id="ralat_wajib" step="1" required class="w-full px-3 py-2 text-sm border border-gray-300 rounded-lg">
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-gray-600 mb-1">Sukarela (Rp)</label>
                        <input type="number" name="amount_sukarela" id="ralat_sukarela" step="1" required class="w-full px-3 py-2 text-sm border border-gray-300 rounded-lg">
                    </div>
                </div>

                <div>
                    <label class="block text-xs font-medium text-gray-600 mb-1">Keterangan</label>
                    <input type="text" name="keterangan" id="ralat_keterangan" class="w-full px-3 py-2 text-sm border border-gray-300 rounded-lg">
                </div>

                <div class="flex justify-end gap-2 pt-2">
                    <button type="button" onclick="document.getElementById('modalRalatTrx').classList.add('hidden')"
                        class="px-4 py-2 text-sm text-gray-700 bg-gray-100 rounded-lg">Batal</button>
                    <button type="submit" class="px-4 py-2 text-sm font-semibold text-white bg-amber-600 rounded-lg hover:bg-amber-700">
                        Simpan Ralat
                    </button>
                </div>
            </form>
        </div>
    </div>

    <script>
        const sisaPokokAkun = {{ (float) $sisaPokok }};
        const targetWajibBulanan = {{ (float) $setting->nominal_wajib }};
        const wajibPaidByMonth = @json($wajibPaidByMonth);

        function refreshManualTargetOptions() {
            const tglInput = document.getElementById('manual_tanggal');
            const select = document.getElementById('manual_target_simpanan');
            if (!tglInput || !select) return;

            const currentVal = select.value;
            const ym = (tglInput.value || '').slice(0, 7);
            const paidWajib = Number(wajibPaidByMonth[ym] || 0);
            const sisaWajib = Math.max(0, targetWajibBulanan - paidWajib);

            const options = [];
            options.push({ value: 'sukarela', label: 'Simpanan Sukarela', max: null });

            if (sisaWajib > 0) {
                options.push({
                    value: 'wajib',
                    label: `Simpanan Wajib (Sisa bln ini: Rp ${sisaWajib.toLocaleString('id-ID')})`,
                    max: sisaWajib
                });
            }

            if (sisaPokokAkun > 0) {
                options.push({
                    value: 'pokok',
                    label: `Simpanan Pokok (Sisa: Rp ${sisaPokokAkun.toLocaleString('id-ID')})`,
                    max: sisaPokokAkun
                });
            }

            select.innerHTML = '';
            options.forEach(opt => {
                const el = document.createElement('option');
                el.value = opt.value;
                el.textContent = opt.label;
                if (opt.max !== null) el.dataset.max = opt.max;
                select.appendChild(el);
            });

            if (options.some(o => o.value === currentVal)) {
                select.value = currentVal;
            }
            syncManualNominalHint();
        }

        function syncManualNominalHint() {
            const select = document.getElementById('manual_target_simpanan');
            const jumlahInput = document.getElementById('manual_jumlah');
            if (!select || !jumlahInput) return;

            const selected = select.options[select.selectedIndex];
            const maxVal = selected && selected.dataset.max ? Number(selected.dataset.max) : null;

            if (maxVal !== null) {
                jumlahInput.value = maxVal;
                jumlahInput.readOnly = true;
                jumlahInput.min = maxVal;
                jumlahInput.max = maxVal;
                jumlahInput.classList.add('bg-gray-100', 'text-gray-600', 'cursor-not-allowed');
            } else {
                jumlahInput.readOnly = false;
                jumlahInput.min = 1;
                jumlahInput.removeAttribute('max');
                jumlahInput.classList.remove('bg-gray-100', 'text-gray-600', 'cursor-not-allowed');
                if (jumlahInput.value == targetWajibBulanan || jumlahInput.value == sisaPokokAkun) {
                    jumlahInput.value = '';
                }
            }
        }

        document.addEventListener('DOMContentLoaded', refreshManualTargetOptions);

        let ralatIsPastWindow = false;

        function openRalatModal(data) {
            ralatIsPastWindow = Boolean(data.is_past_window);
            document.getElementById('formRalatTrx').action = data.action;
            document.getElementById('ralatInfo').innerText = `Ralat ${data.type_label} untuk ${data.nama}. Saldo akun & riwayat akan otomatis dihitung ulang setelah disimpan.`;
            document.getElementById('ralat_tanggal').value = data.tanggal || '';
            document.getElementById('ralat_pokok').value = data.amount_pokok;
            document.getElementById('ralat_wajib').value = data.amount_wajib;
            document.getElementById('ralat_sukarela').value = data.amount_sukarela;
            document.getElementById('ralat_keterangan').value = data.keterangan || '';
            document.getElementById('ralat_confirm_override').value = ralatIsPastWindow ? '1' : '0';
            document.getElementById('ralatOverrideWarning').classList.toggle('hidden', !ralatIsPastWindow);
            document.getElementById('modalRalatTrx').classList.remove('hidden');
        }

        function confirmRalatSubmit() {
            if (ralatIsPastWindow) {
                return confirm('PERHATIAN (SUPERADMIN): Transaksi ini sudah melewati batas H+3 hari. Apakah Anda yakin ingin tetap menyimpan ralat ini?');
            }
            return true;
        }
    </script>
</x-app-layout>
