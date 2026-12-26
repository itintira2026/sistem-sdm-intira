<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <h2 class="text-xl font-semibold leading-tight text-gray-800">
                    Sync Simpanan dari Payroll
                </h2>
                <p class="mt-1 text-sm text-gray-500">
                    Tarik potongan simpanan dari data Gaji Pokok per periode secara terkontrol (anti double-sync).
                </p>
            </div>
            <a href="{{ route('simpanan.index') }}"
                class="px-3.5 py-2 text-sm font-medium text-gray-700 bg-gray-100 rounded-lg hover:bg-gray-200">
                &larr; Kembali ke Saldo Karyawan
            </a>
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

            {{-- Form Pilih Periode Preview --}}
            <div class="p-6 bg-white border border-gray-200 rounded-xl shadow-sm">
                <form method="GET" action="{{ route('simpanan.sync.index') }}" class="flex flex-wrap items-end gap-4">
                    <div>
                        <label class="block text-xs font-medium text-gray-600 mb-1">Bulan Payroll Acuan</label>
                        <select name="bulan" class="px-3 py-2 text-sm border border-gray-300 rounded-lg">
                            @foreach ($namaBulan as $num => $label)
                                <option value="{{ $num }}" {{ $bulan === $num ? 'selected' : '' }}>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-gray-600 mb-1">Tahun</label>
                        <input type="number" name="tahun" value="{{ $tahun }}" min="2020" max="2100"
                            class="w-28 px-3 py-2 text-sm border border-gray-300 rounded-lg">
                    </div>
                    <button type="submit" class="px-4 py-2 text-sm font-medium text-white bg-gray-800 rounded-lg hover:bg-gray-900">
                        Cek Preview Payroll
                    </button>
                    <div class="text-xs text-gray-500 ml-auto">
                        Aturan aktif: Pokok <strong>Rp {{ number_format($preview['setting']->nominal_pokok, 0, ',', '.') }}</strong>,
                        Wajib <strong>Rp {{ number_format($preview['setting']->nominal_wajib, 0, ',', '.') }}</strong>, sisanya Sukarela.
                    </div>
                </form>
            </div>

            {{-- Ringkasan Preview & Tombol Eksekusi --}}
            <div class="bg-white border border-gray-200 rounded-xl shadow-sm">
                <div class="p-6 border-b border-gray-200 flex flex-wrap items-center justify-between gap-4">
                    <div>
                        <h3 class="text-base font-semibold text-gray-800">
                            Preview Sync Periode {{ $namaBulan[$bulan] }} {{ $tahun }}
                        </h3>
                        <p class="text-xs text-gray-500 mt-0.5">
                            Siap diproses: <strong>{{ $preview['total_karyawan'] }}</strong> karyawan
                            (Sudah ter-sync sebelumnya: <strong>{{ $preview['already_synced_count'] }}</strong>)
                            &middot; Total Setoran: <strong class="text-teal-700">Rp {{ number_format($preview['total_setoran'], 0, ',', '.') }}</strong>
                        </p>
                    </div>

                    @if ($preview['total_karyawan'] > 0)
                        <form method="POST" action="{{ route('simpanan.sync.store') }}" class="flex flex-wrap items-center gap-3"
                            onsubmit="return confirm('Proses Sync Simpanan untuk {{ $preview['total_karyawan'] }} karyawan periode {{ $namaBulan[$bulan] }} {{ $tahun }}?')">
                            @csrf
                            <input type="hidden" name="bulan" value="{{ $bulan }}">
                            <input type="hidden" name="tahun" value="{{ $tahun }}">

                            <div class="flex items-center gap-2">
                                <label class="text-xs text-gray-600">Periode Status:</label>
                                <input type="text" name="periode_status" value="{{ $defaultPeriodeStatus }}" placeholder="YYYY-MM"
                                    class="w-24 px-2 py-1.5 text-xs border border-gray-300 rounded-lg">
                            </div>

                            <label class="inline-flex items-center gap-1.5 text-xs text-gray-700">
                                <input type="checkbox" name="update_status" value="1" checked class="rounded border-gray-300 text-teal-600">
                                Update status AKTIF/NON AKTIF
                            </label>

                            <button type="submit"
                                class="px-4 py-2 text-sm font-semibold text-white bg-teal-600 rounded-lg hover:bg-teal-700">
                                Proses Sync Sekarang
                            </button>
                        </form>
                    @endif
                </div>

                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-gray-200 text-sm">
                        <thead class="bg-gray-50 text-xs font-semibold text-gray-600 uppercase">
                            <tr>
                                <th class="px-4 py-3 text-left">Kode</th>
                                <th class="px-4 py-3 text-left">Nama Karyawan</th>
                                <th class="px-4 py-3 text-left">Wilayah</th>
                                <th class="px-4 py-3 text-right">Potongan Payroll</th>
                                <th class="px-4 py-3 text-right">Alokasi Pokok</th>
                                <th class="px-4 py-3 text-right">Alokasi Wajib</th>
                                <th class="px-4 py-3 text-right">Alokasi Sukarela</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100">
                            @forelse ($preview['items'] as $item)
                                <tr class="hover:bg-gray-50">
                                    <td class="px-4 py-2.5 font-mono text-xs">
                                        @if ($item['is_new_account'])
                                            <span class="px-2 py-0.5 text-xs font-sans font-medium text-blue-700 bg-blue-100 rounded-full">BARU (Auto KRY)</span>
                                        @else
                                            {{ $item['kode_karyawan'] }}
                                        @endif
                                    </td>
                                    <td class="px-4 py-2.5 font-medium text-gray-900">{{ $item['nama'] }}</td>
                                    <td class="px-4 py-2.5 text-gray-600">{{ $item['wilayah'] }}</td>
                                    <td class="px-4 py-2.5 text-right font-semibold">{{ number_format($item['setoran'], 0, ',', '.') }}</td>
                                    <td class="px-4 py-2.5 text-right">{{ number_format($item['pokok'], 0, ',', '.') }}</td>
                                    <td class="px-4 py-2.5 text-right">{{ number_format($item['wajib'], 0, ',', '.') }}</td>
                                    <td class="px-4 py-2.5 text-right text-blue-700">{{ number_format($item['sukarela'], 0, ',', '.') }}</td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="7" class="px-4 py-8 text-center text-gray-500">
                                        Tidak ada data potongan simpanan baru untuk periode {{ $namaBulan[$bulan] }} {{ $tahun }}.
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                        @if ($preview['total_karyawan'] > 0)
                            <tfoot class="bg-gray-50 font-semibold text-gray-800">
                                <tr>
                                    <td colspan="3" class="px-4 py-3">TOTAL PREVIEW ({{ $preview['total_karyawan'] }} karyawan)</td>
                                    <td class="px-4 py-3 text-right">{{ number_format($preview['total_setoran'], 0, ',', '.') }}</td>
                                    <td class="px-4 py-3 text-right">{{ number_format($preview['total_pokok'], 0, ',', '.') }}</td>
                                    <td class="px-4 py-3 text-right">{{ number_format($preview['total_wajib'], 0, ',', '.') }}</td>
                                    <td class="px-4 py-3 text-right text-blue-700">{{ number_format($preview['total_sukarela'], 0, ',', '.') }}</td>
                                </tr>
                            </tfoot>
                        @endif
                    </table>
                </div>
            </div>

            {{-- Riwayat Sync --}}
            <div class="bg-white border border-gray-200 rounded-xl shadow-sm">
                <div class="px-6 py-4 border-b border-gray-200">
                    <h3 class="text-base font-semibold text-gray-800">Riwayat Sync Payroll</h3>
                </div>
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-gray-200 text-sm">
                        <thead class="bg-gray-50 text-xs font-semibold text-gray-600 uppercase">
                            <tr>
                                <th class="px-4 py-3 text-left">Waktu Sync</th>
                                <th class="px-4 py-3 text-left">Aktivitas Acuan</th>
                                <th class="px-4 py-3 text-left">Periode Status</th>
                                <th class="px-4 py-3 text-right">Jumlah Karyawan</th>
                                <th class="px-4 py-3 text-right">Total Setoran</th>
                                <th class="px-4 py-3 text-left">Aturan Dipakai</th>
                                <th class="px-4 py-3 text-left">Diproses Oleh</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100">
                            @forelse ($syncLogs as $log)
                                <tr>
                                    <td class="px-4 py-3 whitespace-nowrap text-gray-700">{{ $log->synced_at?->format('d/m/Y H:i') }}</td>
                                    <td class="px-4 py-3 font-mono text-xs font-semibold">{{ $log->periode_aktivitas }}</td>
                                    <td class="px-4 py-3 font-mono text-xs">{{ $log->periode_status }}</td>
                                    <td class="px-4 py-3 text-right">{{ $log->jumlah_karyawan }}</td>
                                    <td class="px-4 py-3 text-right font-semibold text-teal-700">Rp {{ number_format($log->total_setoran, 0, ',', '.') }}</td>
                                    <td class="px-4 py-3 text-xs text-gray-600">
                                        Pokok {{ number_format($log->nominal_pokok_used, 0, ',', '.') }} / Wajib {{ number_format($log->nominal_wajib_used, 0, ',', '.') }}
                                    </td>
                                    <td class="px-4 py-3 text-gray-700">{{ $log->syncedBy?->name ?? '-' }}</td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="7" class="px-4 py-6 text-center text-gray-500">Belum pernah menjalankan Sync Payroll.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                <div class="p-4 border-t border-gray-200">
                    {{ $syncLogs->links() }}
                </div>
            </div>
        </div>
    </div>
</x-app-layout>
