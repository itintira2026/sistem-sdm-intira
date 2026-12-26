<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <h2 class="text-xl font-semibold leading-tight text-gray-800">
                    Simpanan Karyawan
                </h2>
                <p class="mt-1 text-sm text-gray-500">
                    Periode Status: <span class="font-semibold text-gray-700">{{ $summary['periode_status'] }}</span>
                    &middot; Aktivitas Acuan: <span class="font-semibold text-gray-700">{{ $summary['aktivitas_acuan'] }}</span>
                    &middot; Aturan Aktif: Pokok Rp {{ number_format($setting->nominal_pokok, 0, ',', '.') }} / Wajib Rp {{ number_format($setting->nominal_wajib, 0, ',', '.') }}
                </p>
            </div>

            <div class="flex flex-wrap gap-2">
                @if ($karyawansWithoutAccount->count() > 0)
                    <form method="POST" action="{{ route('simpanan.sync-karyawan') }}"
                        onsubmit="return confirm('Tarik {{ $karyawansWithoutAccount->count() }} Data Karyawan yang belum memiliki rekening simpanan?')">
                        @csrf
                        <button type="submit"
                            class="inline-flex items-center gap-1.5 px-3.5 py-2 text-sm font-medium text-indigo-700 bg-indigo-100 rounded-lg hover:bg-indigo-200">
                            Tarik dari Karyawan
                            <span class="px-1.5 py-0.5 text-xs font-bold text-white bg-indigo-600 rounded-full">
                                {{ $karyawansWithoutAccount->count() }}
                            </span>
                        </button>
                    </form>
                @endif

                <button type="button" onclick="document.getElementById('modalBulkDeposit').classList.remove('hidden')"
                    class="inline-flex items-center gap-1.5 px-3.5 py-2 text-sm font-medium text-white bg-teal-600 rounded-lg hover:bg-teal-700">
                    + Setoran Massal
                </button>

                <button type="button" onclick="document.getElementById('modalImportSimpanan').classList.remove('hidden')"
                    class="inline-flex items-center gap-1.5 px-3.5 py-2 text-sm font-medium text-green-700 bg-green-100 rounded-lg hover:bg-green-200">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                            d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-8l-4-4m0 0L8 8m4-4v12" />
                    </svg>
                    Import Excel
                </button>

                <a href="{{ route('simpanan.export', request()->only(['status', 'wilayah', 'search'])) }}"
                    class="inline-flex items-center gap-1.5 px-3.5 py-2 text-sm font-medium text-blue-700 bg-blue-100 rounded-lg hover:bg-blue-200">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                            d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4" />
                    </svg>
                    Export Excel
                </a>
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

            {{-- Kartu Ringkasan (sesuai Sheet RINGKASAN) --}}
            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
                <div class="p-5 bg-white border border-gray-200 rounded-xl shadow-sm">
                    <p class="text-xs font-semibold tracking-wider text-gray-500 uppercase">Total Saldo</p>
                    <p class="mt-2 text-2xl font-bold text-teal-700">
                        Rp {{ number_format($summary['total_saldo'], 0, ',', '.') }}
                    </p>
                    <p class="mt-1 text-xs text-gray-500">
                        Aktif: <span class="font-semibold text-green-700">{{ $summary['karyawan_aktif'] }}</span>
                        &middot; Non Aktif: <span class="font-semibold text-gray-700">{{ $summary['karyawan_non_aktif'] }}</span>
                    </p>
                </div>

                <div class="p-5 bg-white border border-gray-200 rounded-xl shadow-sm">
                    <p class="text-xs font-semibold tracking-wider text-gray-500 uppercase">Simpanan Pokok (Ditahan)</p>
                    <p class="mt-2 text-2xl font-bold text-gray-800">
                        Rp {{ number_format($summary['simpanan_pokok'], 0, ',', '.') }}
                    </p>
                    <p class="mt-1 text-xs text-gray-500">Standar akta: Rp {{ number_format($setting->nominal_pokok, 0, ',', '.') }}</p>
                </div>

                <div class="p-5 bg-white border border-gray-200 rounded-xl shadow-sm">
                    <p class="text-xs font-semibold tracking-wider text-gray-500 uppercase">Simpanan Wajib & Sukarela</p>
                    <p class="mt-2 text-lg font-bold text-gray-800">
                        Wajib: Rp {{ number_format($summary['simpanan_wajib'], 0, ',', '.') }}
                    </p>
                    <p class="text-sm font-semibold text-blue-700">
                        Sukarela: Rp {{ number_format($summary['simpanan_sukarela'], 0, ',', '.') }}
                    </p>
                </div>

                <div class="p-5 bg-white border border-gray-200 rounded-xl shadow-sm">
                    <p class="text-xs font-semibold tracking-wider text-gray-500 uppercase">Total Penarikan</p>
                    <p class="mt-2 text-2xl font-bold text-rose-600">
                        Rp {{ number_format($summary['total_penarikan'], 0, ',', '.') }}
                    </p>
                    <p class="mt-1 text-xs text-gray-500">
                        Menunggu approval: <span class="font-semibold text-amber-700">{{ $summary['pending_withdrawals'] }}</span>
                    </p>
                </div>
            </div>

            {{-- Filter & Tabel SALDO KARYAWAN --}}
            <div class="bg-white border border-gray-200 rounded-xl shadow-sm">
                <div class="p-5 border-b border-gray-200">
                    <form method="GET" action="{{ route('simpanan.index') }}" class="flex flex-wrap items-center gap-3">
                        <input type="text" name="search" value="{{ request('search') }}"
                            placeholder="Cari ID Karyawan, NIK, Nama, No. Rekening..."
                            class="flex-1 min-w-[240px] px-3.5 py-2 text-sm border border-gray-300 rounded-lg focus:ring-teal-500 focus:border-teal-500">

                        <select name="status" class="px-3 py-2 text-sm border border-gray-300 rounded-lg focus:ring-teal-500 focus:border-teal-500">
                            <option value="">Semua Status</option>
                            <option value="AKTIF" {{ request('status') === 'AKTIF' ? 'selected' : '' }}>AKTIF</option>
                            <option value="NON AKTIF" {{ request('status') === 'NON AKTIF' ? 'selected' : '' }}>NON AKTIF</option>
                        </select>

                        <select name="wilayah" class="px-3 py-2 text-sm border border-gray-300 rounded-lg focus:ring-teal-500 focus:border-teal-500">
                            <option value="">Semua Wilayah</option>
                            @foreach ($wilayahList as $wil)
                                <option value="{{ $wil }}" {{ request('wilayah') === $wil ? 'selected' : '' }}>
                                    {{ $wil }}
                                </option>
                            @endforeach
                        </select>

                        <button type="submit"
                            class="px-4 py-2 text-sm font-medium text-white bg-teal-600 rounded-lg hover:bg-teal-700">
                            Filter
                        </button>

                        @if (request()->hasAny(['search', 'status', 'wilayah']))
                            <a href="{{ route('simpanan.index') }}"
                                class="px-3 py-2 text-sm font-medium text-gray-600 bg-gray-100 rounded-lg hover:bg-gray-200">
                                Reset
                            </a>
                        @endif
                    </form>
                </div>

                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-gray-200 text-sm">
                        <thead class="bg-gray-50 text-xs font-semibold text-gray-600 uppercase">
                            <tr>
                                <th class="px-4 py-3 text-left">ID Karyawan</th>
                                <th class="px-4 py-3 text-left">Nama & NIK</th>
                                <th class="px-4 py-3 text-left">Wilayah</th>
                                <th class="px-4 py-3 text-left">No. Rekening</th>
                                <th class="px-4 py-3 text-center">Status</th>
                                <th class="px-4 py-3 text-right">Pokok</th>
                                <th class="px-4 py-3 text-right">Wajib</th>
                                <th class="px-4 py-3 text-right">Sukarela</th>
                                <th class="px-4 py-3 text-right">Penarikan</th>
                                <th class="px-4 py-3 text-right">Total Saldo</th>
                                <th class="px-4 py-3 text-center">Aksi</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100 bg-white">
                            @forelse ($accounts as $acc)
                                <tr class="hover:bg-gray-50">
                                    <td class="px-4 py-3 font-mono text-xs font-semibold text-gray-800 whitespace-nowrap">
                                        {{ $acc->kode_karyawan }}
                                        @if ($acc->user_id)
                                            <span class="block text-[10px] font-sans font-normal text-teal-600">Terhubung User</span>
                                        @else
                                            <span class="block text-[10px] font-sans font-normal text-gray-400">Historis</span>
                                        @endif
                                    </td>
                                    <td class="px-4 py-3">
                                        <div class="font-medium text-gray-900">{{ $acc->nama }}</div>
                                        <div class="text-xs text-gray-500">{{ $acc->nik ?: '-' }}</div>
                                    </td>
                                    <td class="px-4 py-3 text-gray-700 whitespace-nowrap">{{ $acc->wilayah ?: '-' }}</td>
                                    <td class="px-4 py-3 font-mono text-xs text-gray-700 whitespace-nowrap">{{ $acc->no_rekening ?: '-' }}</td>
                                    <td class="px-4 py-3 text-center whitespace-nowrap">
                                        @if ($acc->status === 'AKTIF')
                                            <span class="px-2.5 py-0.5 text-xs font-semibold text-green-700 bg-green-100 rounded-full">AKTIF</span>
                                        @else
                                            <span class="px-2.5 py-0.5 text-xs font-semibold text-gray-600 bg-gray-100 rounded-full">NON AKTIF</span>
                                        @endif
                                    </td>
                                    <td class="px-4 py-3 text-right whitespace-nowrap">{{ number_format($acc->saldo_pokok, 0, ',', '.') }}</td>
                                    <td class="px-4 py-3 text-right whitespace-nowrap">{{ number_format($acc->saldo_wajib, 0, ',', '.') }}</td>
                                    <td class="px-4 py-3 text-right whitespace-nowrap">{{ number_format($acc->saldo_sukarela, 0, ',', '.') }}</td>
                                    <td class="px-4 py-3 text-right text-rose-600 whitespace-nowrap">{{ number_format($acc->total_penarikan, 0, ',', '.') }}</td>
                                    <td class="px-4 py-3 text-right font-bold text-teal-700 whitespace-nowrap">{{ number_format($acc->total_saldo, 0, ',', '.') }}</td>
                                    <td class="px-4 py-3 text-center whitespace-nowrap">
                                        <a href="{{ route('simpanan.show', $acc) }}"
                                            class="inline-flex items-center px-2.5 py-1 text-xs font-medium text-teal-700 bg-teal-50 rounded-lg hover:bg-teal-100">
                                            Detail
                                        </a>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="11" class="px-4 py-10 text-center text-gray-500">
                                        Belum ada data rekening simpanan. Gunakan tombol <strong>Tarik dari Karyawan</strong> atau <strong>Import Excel</strong>.
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>

                <div class="p-4 border-t border-gray-200">
                    {{ $accounts->links() }}
                </div>
            </div>
        </div>
    </div>

    {{-- Modal Setoran Massal (2 Tab: Nominal Sama Semua & Upload Excel per Karyawan) --}}
    <div id="modalBulkDeposit" x-data="{ bulkTab: 'excel' }" class="fixed inset-0 z-50 hidden overflow-y-auto bg-gray-900 bg-opacity-50 flex items-center justify-center p-4">
        <div class="w-full max-w-lg bg-white rounded-xl shadow-xl">
            <div class="flex items-center justify-between px-6 py-4 border-b border-gray-200">
                <h3 class="text-lg font-semibold text-gray-800">Input Setoran Massal</h3>
                <button type="button" onclick="document.getElementById('modalBulkDeposit').classList.add('hidden')"
                    class="text-gray-400 hover:text-gray-600">&times;</button>
            </div>

            {{-- Tabs --}}
            <div class="flex border-b border-gray-200 px-6 pt-3 gap-4">
                <button type="button" @click="bulkTab = 'excel'"
                    :class="bulkTab === 'excel' ? 'border-teal-600 text-teal-700 font-semibold' : 'border-transparent text-gray-500 hover:text-gray-700'"
                    class="pb-2.5 text-sm border-b-2 transition">
                    Upload Excel (Per Karyawan)
                </button>
                <button type="button" @click="bulkTab = 'flat'"
                    :class="bulkTab === 'flat' ? 'border-teal-600 text-teal-700 font-semibold' : 'border-transparent text-gray-500 hover:text-gray-700'"
                    class="pb-2.5 text-sm border-b-2 transition">
                    Nominal Sama Semua
                </button>
            </div>

            {{-- Tab 1: Upload Excel Setoran Bulanan --}}
            <form x-show="bulkTab === 'excel'" method="POST" action="{{ route('simpanan.bulk-deposit.import') }}" enctype="multipart/form-data" class="p-6 space-y-4">
                @csrf
                <div class="p-3.5 text-xs bg-teal-50 border border-teal-200 rounded-lg text-teal-900 space-y-2">
                    <p>
                        <strong>1.</strong> Tarik template daftar karyawan <strong>AKTIF</strong>, isi kolom <strong>Nominal Setoran</strong> masing-masing (isi <code>0</code> / kosongkan jika tidak setor).<br>
                        <strong>2.</strong> Upload kembali di bawah. Pokok &amp; Wajib (maks 1x/bulan) otomatis dipecah sistem.
                    </p>
                    <a href="{{ route('simpanan.bulk-deposit.template') }}"
                        class="inline-flex items-center gap-1.5 px-3 py-1.5 font-semibold text-white bg-teal-600 rounded-lg hover:bg-teal-700">
                        Download Template Setoran Bulanan
                    </a>
                </div>

                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-1">Tanggal Setoran *</label>
                        <input type="date" name="tanggal" value="{{ now()->toDateString() }}" required
                            class="w-full px-3 py-2 text-sm border border-gray-300 rounded-lg">
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-1">Keterangan Default</label>
                        <input type="text" name="keterangan" placeholder="Setoran Januari 2027"
                            class="w-full px-3 py-2 text-sm border border-gray-300 rounded-lg">
                    </div>
                </div>

                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">File Excel Setoran (.xlsx / .xls / .csv) *</label>
                    <input type="file" name="file" required accept=".xlsx,.xls,.csv"
                        class="w-full px-3 py-2 text-sm border border-gray-300 rounded-lg">
                </div>

                <label class="inline-flex items-center gap-2 text-xs text-gray-700">
                    <input type="checkbox" name="skip_already_deposited" value="1" checked class="rounded border-gray-300 text-teal-600">
                    Lewati karyawan yang sudah ada setoran di bulan tersebut (anti double-input)
                </label>

                <div class="flex justify-end gap-2 pt-2">
                    <button type="button" onclick="document.getElementById('modalBulkDeposit').classList.add('hidden')"
                        class="px-4 py-2 text-sm text-gray-700 bg-gray-100 rounded-lg hover:bg-gray-200">
                        Batal
                    </button>
                    <button type="submit" class="px-4 py-2 text-sm font-semibold text-white bg-teal-600 rounded-lg hover:bg-teal-700">
                        Proses Upload Setoran
                    </button>
                </div>
            </form>

            {{-- Tab 2: Nominal Sama Semua --}}
            <form x-show="bulkTab === 'flat'" method="POST" action="{{ route('simpanan.bulk-deposit') }}" class="p-6 space-y-4"
                onsubmit="return confirm('Proses setoran massal ke seluruh karyawan AKTIF sesuai filter?')">
                @csrf
                <div class="p-3 text-xs bg-teal-50 border border-teal-200 rounded-lg text-teal-900">
                    Nominal akan dimasukkan ke semua karyawan <strong>AKTIF</strong> sekaligus. Alokasi otomatis mengikuti akta (Pokok hingga Rp {{ number_format($setting->nominal_pokok, 0, ',', '.') }}, Wajib maks Rp {{ number_format($setting->nominal_wajib, 0, ',', '.') }}/bulan, sisanya Sukarela).
                </div>

                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-1">Tanggal Setoran *</label>
                        <input type="date" name="tanggal" value="{{ now()->toDateString() }}" required
                            class="w-full px-3 py-2 text-sm border border-gray-300 rounded-lg">
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-1">Nominal per Karyawan (Rp) *</label>
                        <input type="number" name="jumlah" min="1" step="1000" required placeholder="Contoh: 100000"
                            class="w-full px-3 py-2 text-sm border border-gray-300 rounded-lg">
                    </div>
                </div>

                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Target Wilayah (Karyawan AKTIF)</label>
                    <select name="wilayah" class="w-full px-3 py-2 text-sm border border-gray-300 rounded-lg">
                        <option value="">Semua Wilayah ({{ $summary['karyawan_aktif'] }} karyawan aktif)</option>
                        @foreach ($wilayahList as $wil)
                            <option value="{{ $wil }}">{{ $wil }}</option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Keterangan</label>
                    <input type="text" name="keterangan" placeholder="Contoh: Setoran Bulan Januari 2027"
                        class="w-full px-3 py-2 text-sm border border-gray-300 rounded-lg">
                </div>

                <label class="inline-flex items-center gap-2 text-xs text-gray-700">
                    <input type="checkbox" name="skip_already_deposited" value="1" checked class="rounded border-gray-300 text-teal-600">
                    Lewati karyawan yang sudah ada setoran di bulan tersebut (anti double-input)
                </label>

                <div class="flex justify-end gap-2 pt-2">
                    <button type="button" onclick="document.getElementById('modalBulkDeposit').classList.add('hidden')"
                        class="px-4 py-2 text-sm text-gray-700 bg-gray-100 rounded-lg hover:bg-gray-200">
                        Batal
                    </button>
                    <button type="submit" class="px-4 py-2 text-sm font-semibold text-white bg-teal-600 rounded-lg hover:bg-teal-700">
                        Proses Setoran Massal
                    </button>
                </div>
            </form>
        </div>
    </div>

    {{-- Modal Import Excel --}}
    <div id="modalImportSimpanan" class="fixed inset-0 z-50 hidden overflow-y-auto bg-gray-900 bg-opacity-50 flex items-center justify-center p-4">
        <div class="w-full max-w-lg bg-white rounded-xl shadow-xl">
            <div class="flex items-center justify-between px-6 py-4 border-b border-gray-200">
                <h3 class="text-lg font-semibold text-gray-800">Import Data Simpanan Karyawan</h3>
                <button type="button" onclick="document.getElementById('modalImportSimpanan').classList.add('hidden')"
                    class="text-gray-400 hover:text-gray-600">&times;</button>
            </div>
            <form method="POST" action="{{ route('simpanan.import') }}" enctype="multipart/form-data" class="p-6 space-y-4">
                @csrf
                <div class="p-3.5 text-sm bg-teal-50 border border-teal-200 rounded-lg text-teal-900">
                    <p class="font-medium">Langsung Upload File Excel Simpanan</p>
                    <p class="mt-1 text-xs text-teal-800">
                        Upload file hasil <strong>Export Excel</strong> (2 sheet) atau template Excel yang sudah diisi Pokok, Wajib, Sukarela, NIK, dan No. Rekening. Total Saldo otomatis dihitung sistem.
                    </p>
                    <div class="mt-2.5">
                        <a href="{{ route('simpanan.template', ['scope' => 'all']) }}"
                            class="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-semibold text-white bg-teal-600 rounded-lg hover:bg-teal-700">
                            Download Template Excel
                        </a>
                    </div>
                </div>

                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">File Excel (.xlsx / .xls / .csv)</label>
                    <input type="file" name="file" required accept=".xlsx,.xls,.csv"
                        class="w-full px-3 py-2 text-sm border border-gray-300 rounded-lg">
                </div>

                <div class="flex justify-end gap-2 pt-2">
                    <button type="button" onclick="document.getElementById('modalImportSimpanan').classList.add('hidden')"
                        class="px-4 py-2 text-sm text-gray-700 bg-gray-100 rounded-lg hover:bg-gray-200">
                        Batal
                    </button>
                    <button type="submit" class="px-4 py-2 text-sm font-medium text-white bg-green-600 rounded-lg hover:bg-green-700">
                        Proses Import
                    </button>
                </div>
            </form>
        </div>
    </div>
</x-app-layout>
