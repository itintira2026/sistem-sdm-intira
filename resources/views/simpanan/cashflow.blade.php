<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <h2 class="text-xl font-semibold leading-tight text-gray-800">
                    Arus Kas Simpanan
                </h2>
                <p class="mt-1 text-sm text-gray-500">
                    Pantau seluruh uang masuk &amp; uang keluar simpanan karyawan, serta ralat transaksi jika ada kesalahan input.
                </p>
            </div>
        </div>
    </x-slot>

    @php
        $namaBulan = [
            1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
            5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
            9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember',
        ];
    @endphp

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

            {{-- Kartu Ringkasan Arus Kas --}}
            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
                <div class="p-5 bg-white border border-gray-200 rounded-xl shadow-sm">
                    <p class="text-xs font-semibold text-gray-500 uppercase">Total Uang Masuk</p>
                    <p class="mt-2 text-2xl font-bold text-green-700">
                        +Rp {{ number_format((float) $totals->total_masuk, 0, ',', '.') }}
                    </p>
                </div>

                <div class="p-5 bg-white border border-gray-200 rounded-xl shadow-sm">
                    <p class="text-xs font-semibold text-gray-500 uppercase">Total Uang Keluar</p>
                    <p class="mt-2 text-2xl font-bold text-rose-600">
                        -Rp {{ number_format((float) $totals->total_keluar, 0, ',', '.') }}
                    </p>
                </div>

                <div class="p-5 bg-teal-50 border border-teal-200 rounded-xl shadow-sm">
                    <p class="text-xs font-semibold text-teal-800 uppercase">Arus Kas Bersih (Neto)</p>
                    <p class="mt-2 text-2xl font-bold text-teal-800">
                        Rp {{ number_format((float) $totals->arus_bersih, 0, ',', '.') }}
                    </p>
                </div>

                <div class="p-5 bg-white border border-gray-200 rounded-xl shadow-sm">
                    <p class="text-xs font-semibold text-gray-500 uppercase">Jumlah Transaksi</p>
                    <p class="mt-2 text-2xl font-bold text-gray-800">
                        {{ number_format((int) $totals->jumlah_transaksi, 0, ',', '.') }}
                    </p>
                </div>
            </div>

            {{-- Filter & Tabel Arus Kas --}}
            <div class="bg-white border border-gray-200 rounded-xl shadow-sm">
                <div class="p-5 border-b border-gray-200">
                    <form method="GET" action="{{ route('simpanan.cashflow') }}" class="flex flex-wrap items-center gap-3">
                        <input type="text" name="search" value="{{ request('search') }}"
                            placeholder="Cari nama, ID karyawan, atau keterangan..."
                            class="flex-1 min-w-[220px] px-3.5 py-2 text-sm border border-gray-300 rounded-lg">

                        <select name="arus" class="px-3 py-2 text-sm border border-gray-300 rounded-lg">
                            <option value="">Semua Arus</option>
                            <option value="masuk" {{ request('arus') === 'masuk' ? 'selected' : '' }}>Uang Masuk (+)</option>
                            <option value="keluar" {{ request('arus') === 'keluar' ? 'selected' : '' }}>Uang Keluar (-)</option>
                        </select>

                        <select name="bulan" class="px-3 py-2 text-sm border border-gray-300 rounded-lg">
                            <option value="">Semua Bulan</option>
                            @foreach ($namaBulan as $num => $label)
                                <option value="{{ $num }}" {{ (string) request('bulan') === (string) $num ? 'selected' : '' }}>
                                    {{ $label }}
                                </option>
                            @endforeach
                        </select>

                        <select name="tahun" class="px-3 py-2 text-sm border border-gray-300 rounded-lg">
                            <option value="">Semua Tahun</option>
                            @foreach ($availableYears as $yr)
                                <option value="{{ $yr }}" {{ (string) request('tahun') === (string) $yr ? 'selected' : '' }}>
                                    {{ $yr }}
                                </option>
                            @endforeach
                        </select>

                        <button type="submit" class="px-4 py-2 text-sm font-medium text-white bg-teal-600 rounded-lg hover:bg-teal-700">
                            Filter
                        </button>

                        @if (request()->hasAny(['search', 'arus', 'bulan', 'tahun', 'type']))
                            <a href="{{ route('simpanan.cashflow') }}"
                                class="px-3 py-2 text-sm text-gray-600 bg-gray-100 rounded-lg hover:bg-gray-200">Reset</a>
                        @endif
                    </form>
                </div>

                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-gray-200 text-sm">
                        <thead class="bg-gray-50 text-xs font-semibold text-gray-600 uppercase">
                            <tr>
                                <th class="px-4 py-3 text-left">Tanggal</th>
                                <th class="px-4 py-3 text-left">Karyawan</th>
                                <th class="px-4 py-3 text-left">Jenis</th>
                                <th class="px-4 py-3 text-right">Pokok</th>
                                <th class="px-4 py-3 text-right">Wajib</th>
                                <th class="px-4 py-3 text-right">Sukarela</th>
                                <th class="px-4 py-3 text-right">Masuk</th>
                                <th class="px-4 py-3 text-right">Keluar</th>
                                <th class="px-4 py-3 text-left">Keterangan</th>
                                <th class="px-4 py-3 text-center">Aksi</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100 bg-white">
                            @forelse ($transactions as $trx)
                                @php
                                    $isPastWindow = $trx->isPastEditWindow();
                                    $canEdit = $trx->canBeEditedBy(auth()->user());
                                    $ralatPayload = [
                                        'action' => route('simpanan.transactions.update', $trx),
                                        'nama' => $trx->account?->nama ?? '-',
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
                                        @if ($trx->account)
                                            <a href="{{ route('simpanan.show', $trx->account) }}" class="font-medium text-teal-700 hover:underline">
                                                {{ $trx->account->nama }}
                                            </a>
                                            <div class="text-xs font-mono text-gray-400">{{ $trx->account->kode_karyawan }}</div>
                                        @else
                                            -
                                        @endif
                                    </td>
                                    <td class="px-4 py-3 whitespace-nowrap">
                                        <span class="px-2 py-0.5 text-xs font-medium rounded-full {{ $trx->total_amount < 0 ? 'bg-rose-100 text-rose-700' : 'bg-teal-100 text-teal-700' }}">
                                            {{ $trx->type_label }}
                                        </span>
                                    </td>
                                    <td class="px-4 py-3 text-right whitespace-nowrap">{{ number_format($trx->amount_pokok, 0, ',', '.') }}</td>
                                    <td class="px-4 py-3 text-right whitespace-nowrap">{{ number_format($trx->amount_wajib, 0, ',', '.') }}</td>
                                    <td class="px-4 py-3 text-right whitespace-nowrap">{{ number_format($trx->amount_sukarela, 0, ',', '.') }}</td>
                                    <td class="px-4 py-3 text-right font-semibold text-green-700 whitespace-nowrap">
                                        {{ $trx->total_amount > 0 ? number_format($trx->total_amount, 0, ',', '.') : '-' }}
                                    </td>
                                    <td class="px-4 py-3 text-right font-semibold text-rose-600 whitespace-nowrap">
                                        {{ $trx->total_amount < 0 ? number_format(abs($trx->total_amount), 0, ',', '.') : '-' }}
                                    </td>
                                    <td class="px-4 py-3 text-xs text-gray-600 max-w-xs">{{ $trx->keterangan ?: '-' }}</td>
                                    <td class="px-4 py-3 text-center whitespace-nowrap">
                                        @if ($canEdit)
                                            <div class="inline-flex gap-1.5">
                                                <button type="button" onclick='openRalatModal(@json($ralatPayload))'
                                                    class="px-2.5 py-1 text-xs font-medium rounded-lg {{ $isPastWindow ? 'text-rose-800 bg-rose-100 hover:bg-rose-200' : 'text-amber-800 bg-amber-100 hover:bg-amber-200' }}">
                                                    {{ $isPastWindow ? 'Ralat (>H+3)' : 'Ralat' }}
                                                </button>
                                                <form method="POST" action="{{ route('simpanan.transactions.destroy', $trx) }}"
                                                    onsubmit="return confirm('{{ $isPastWindow ? 'PERHATIAN (SUPERADMIN): Transaksi ini sudah melewati batas H+3 hari. Yakin ingin tetap menghapus transaksi ini? Saldo karyawan akan dihitung ulang.' : 'Hapus transaksi ini? Saldo karyawan akan otomatis dihitung ulang.' }}')">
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
                                    <td colspan="10" class="px-4 py-10 text-center text-gray-500">
                                        Belum ada data arus kas transaksi simpanan.
                                    </td>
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
