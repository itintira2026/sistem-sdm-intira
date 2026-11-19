<x-app-layout>
<x-slot name="visualTheme">kpi</x-slot>
    <x-slot name="header"><div class="kpi-page-heading"><span class="kpi-heading-icon"><x-kpi.icon name="chart" /></span><div class="min-w-0 flex-1">
        <h2 class="text-xl font-semibold text-gray-800"> Rekonsiliasi KPI</h2>
        <p class="mt-1 text-sm text-gray-500">
            Hasil KPI per bulan dari template yang sudah aktif. Halaman ini hanya informasi, tidak mengubah data.
        </p>
    </div></div></x-slot>

    @php
        $tones = [
            'green' => 'text-green-700 bg-green-100',
            'yellow' => 'text-yellow-700 bg-yellow-100',
            'red' => 'text-red-700 bg-red-100',
            'gray' => 'text-gray-500 bg-gray-100',
        ];
        $num = fn($v) => $v === null ? '-' : rtrim(rtrim(number_format($v, 2, ',', '.'), '0'), ',');
        $divisionLabels = ($divisionNames ?? []) + config('daily_report_fo.score_divisions', []);
        $isFo = $role === 'fo';
        $ctx = ['role' => $role, 'month' => $month->format('Y-m'), 'branch_id' => $branchId, 'search' => request('search')];
        $stats = $report['stats'];
    @endphp

    <div class="py-8">
        <div class="mx-auto space-y-4 max-w-7xl sm:px-6 lg:px-8">

            @if (session('error'))
                <div class="p-4 text-red-700 bg-red-100 rounded-lg">{{ session('error') }}</div>
            @endif
            @php
                $banner = [
                    'running' => [
                        'bg-yellow-50 border-yellow-200 text-yellow-800',
                        '⏳ Sementara · bulan berjalan',
                        'Angka bisa berubah sampai laporan FO divalidasi dan data bulan ini diupload.',
                    ],
                    'unfinalized' => [
                        'bg-blue-50 border-blue-200 text-blue-800',
                        '🔄 Belum difinalkan',
                        'Dihitung ulang dari data saat ini. Hasil bisa berubah kalau data atau penugasan cabang berubah.',
                    ],
                    'final' => [
                        'bg-green-50 border-green-200 text-green-800',
                        '🔒 Final',
                        'Dibekukan' .
                        ($finalizedAt ? ' pada ' . $finalizedAt->format('d M Y H:i') : '') .
                        '. Tidak berubah walau data atau penugasan cabang berubah.',
                    ],
                ][$mode];
            @endphp
            <div class="flex flex-wrap items-center justify-between gap-3 p-4 border rounded-lg {{ $banner[0] }}">
                <div>
                    <p class="text-sm font-semibold">{{ $banner[1] }}</p>
                    <p class="text-xs">{{ $banner[2] }}</p>
                </div>
                @if ($isSuperadmin && $mode === 'unfinalized')
                    <form method="POST" action="{{ route('kpi-reconciliation.finalize') }}"
                        onsubmit="return confirm('Finalkan bulan ini untuk seluruh FO, AM, Korwil, Kadiv, dan Staff? Filter pencarian tidak membatasi penguncian. Hasilnya dibekukan.')">
                        @csrf
                        <input type="hidden" name="role" value="{{ $role }}">
                        <input type="hidden" name="month" value="{{ $month->format('Y-m') }}">
                        <button type="submit"
                            class="px-4 py-2 text-sm text-white bg-blue-600 rounded-lg hover:bg-blue-700">
                            🔒 Finalkan bulan
                        </button>
                    </form>
                @elseif ($isSuperadmin && $mode === 'final')
                    <form method="POST" action="{{ route('kpi-reconciliation.reopen') }}"
                        onsubmit="return confirm('Buka final? Simpanan bulan ini dihapus dan hasil dihitung ulang dari data saat ini.')">
                        @csrf
                        <input type="hidden" name="role" value="{{ $role }}">
                        <input type="hidden" name="month" value="{{ $month->format('Y-m') }}">
                        <button type="submit"
                            class="px-4 py-2 text-sm text-red-700 border border-red-300 rounded-lg hover:bg-red-50">
                            🔓 Buka final
                        </button>
                    </form>
                @endif
            </div>
            @if (!empty($multiBranch))
                <div class="p-4 text-sm text-yellow-800 border border-yellow-200 rounded-lg bg-yellow-50">
                    <p class="font-semibold">⚠️ {{ count($multiBranch) }} FO punya lebih dari satu penugasan cabang
                        aktif</p>
                    <p class="text-xs">Data mereka masuk ke AM dan Korwil cabang yang penugasannya paling baru. Periksa
                        sebelum memfinalkan.</p>
                    <ul class="mt-2 ml-4 text-xs list-disc">
                        @foreach ($multiBranch as $m)
                            <li>{{ $m['name'] }}: {{ implode(', ', $m['branches']) }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            @if ($scoped)
                <div class="p-3 text-xs text-blue-700 rounded-lg bg-blue-50">
                    ℹ️ Anda hanya melihat data yang menjadi tanggung jawab Anda.
                </div>
            @endif

            {{-- Filter --}}
            <form method="GET" action="{{ route('kpi-reconciliation.index') }}"
                class="flex flex-wrap items-end gap-3 p-4 bg-white rounded-lg shadow-sm">
                <div class="min-w-0"><label class="block mb-1 text-xs font-medium text-gray-500">Cari orang</label><input type="search" name="search" value="{{ request('search') }}" placeholder="Nama atau username" class="w-full border-gray-300 rounded-lg"></div>
                <div>
                    <label class="block mb-1 text-xs font-medium text-gray-500">Role</label>
                    <select name="role" onchange="this.form.submit()"
                        class="px-3 py-2 text-sm border border-gray-300 rounded-lg">
                        @foreach ($roles as $key => $label)
                            <option value="{{ $key }}" {{ $role === $key ? 'selected' : '' }}>
                                {{ $label }}
                            </option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="block mb-1 text-xs font-medium text-gray-500">Bulan</label>
                    <input type="month" name="month" value="{{ $month->format('Y-m') }}"
                        onchange="this.form.submit()" class="px-3 py-2 text-sm border border-gray-300 rounded-lg">
                </div>
                @if ($isFo)
                    <div>
                        <label class="block mb-1 text-xs font-medium text-gray-500">Cabang</label>
                        <select name="branch_id" onchange="this.form.submit()"
                            class="px-3 py-2 text-sm border border-gray-300 rounded-lg">
                            <option value="">🌐 Semua Cabang</option>
                            @foreach ($branches as $branch)
                                <option value="{{ $branch->id }}" {{ $branchId == $branch->id ? 'selected' : '' }}>
                                    {{ $branch->name }}</option>
                            @endforeach
                        </select>
                    </div>
                @endif
                <div class="ml-auto">
                    <button type="submit" class="px-4 py-2 text-sm text-teal-800 border border-teal-200 rounded-lg">Cari</button>
                    <a href="{{ route('kpi-reconciliation.export', $ctx) }}"
                        class="px-4 py-2 text-sm text-white bg-teal-600 rounded-lg hover:bg-teal-700">
                        📥 Export Excel
                    </a>
                </div>
            </form>

            @if (empty($report['rows']))
                <div class="p-10 text-center text-gray-500 bg-white rounded-lg shadow-sm">
                    <p class="mb-2 text-3xl">🧩</p>
                    <p>Belum ada item KPI yang aktif di template <strong>{{ $roles[$role] }}</strong> bulan
                        {{ $month->translatedFormat('F Y') }}.</p>
                    <p class="mt-1 text-xs text-gray-400">Template harus disimpan lalu diaktifkan oleh Kadiv.</p>
                </div>
            @else
                {{-- Ringkasan --}}
                <div class="grid grid-cols-1 gap-3 md:grid-cols-3">
                    <div class="p-4 border border-gray-200 bg-gray-50 rounded-xl">
                        <p class="text-[10px] font-semibold tracking-wider text-gray-500 uppercase">Jumlah
                            {{ $roles[$role] }}</p>
                        <p class="text-2xl font-medium text-gray-800">{{ $stats['users'] }}</p>
                    </div>
                    <div class="p-4 border border-green-200 bg-green-50 rounded-xl">
                        <p class="text-[10px] font-semibold tracking-wider text-green-800 uppercase">Rata-rata total</p>
                        <p class="text-2xl font-medium text-green-800">
                            {{ $stats['average'] !== null ? $stats['average'] . '%' : '-' }}
                        </p>
                        <p class="text-[11px] text-green-700">dari {{ $stats['scored'] }} yang bisa dinilai</p>
                    </div>
                    <div class="p-4 border border-yellow-200 bg-yellow-50 rounded-xl">
                        <p class="text-[10px] font-semibold tracking-wider text-yellow-800 uppercase">Perlu perhatian
                        </p>
                        <p class="text-2xl font-medium text-yellow-800">{{ $stats['attention'] }}</p>
                        <p class="text-[11px] text-yellow-700">ada item belum bisa dinilai atau data belum lengkap</p>
                    </div>
                </div>

                {{-- Tabel --}}
                <div class="overflow-hidden bg-white rounded-lg shadow-sm">
                    <div class="kpi-table-scroll overflow-x-auto">
                        <table class="w-full text-sm">
                            <thead class="text-xs text-gray-500 uppercase border-b bg-gray-50">
                                <tr>
                                    <th class="px-4 py-3 text-left">Nama</th>
                                    <th class="px-4 py-3 text-left">Cabang</th>
                                    @if ($isFo)
                                        <th class="px-4 py-3 text-left">AM</th>
                                        <th class="px-4 py-3 text-left">Korwil</th>
                                    @elseif (!in_array($role, ['staff', 'kadiv']))
                                        <th class="px-4 py-3 text-center">FO</th>
                                    @endif
                                    @foreach ($report['divisionKeys'] as $key)
                                        <th class="px-4 py-3 text-center">{{ $divisionLabels[$key] ?? $key }}</th>
                                    @endforeach
                                    <th class="px-4 py-3 text-center">KPI Tugas</th><th class="px-4 py-3 text-center">KPI Hasil</th><th class="px-4 py-3 text-center">Grand Total</th>
                                    <th class="px-4 py-3 text-left">Catatan</th>
                                </tr>
                            </thead>

                            @forelse ($report['rows'] as $row)
                                <tbody x-data="{ open: false }" class="border-b border-gray-100">
                                    <tr @click="open = !open" class="cursor-pointer hover:bg-gray-50">
                                        <td class="px-4 py-3">
                                            <p class="font-medium text-gray-800">{{ $row['user']->name }}</p>
                                            <p class="text-xs text-gray-400">{{ $row['user']->username }}</p>
                                        </td>
                                        <td class="px-4 py-3 text-xs text-gray-600">{{ $row['branch'] }}</td>
                                        @if ($isFo)
                                            <td class="px-4 py-3 text-xs text-gray-600">{{ $row['am'] }}</td>
                                            <td class="px-4 py-3 text-xs text-gray-600">{{ $row['korwil'] }}</td>
                                        @elseif (!in_array($role, ['staff', 'kadiv']))
                                            <td class="px-4 py-3 text-center text-gray-600">{{ $row['fo_count'] }}</td>
                                        @endif
                                        @foreach ($report['divisionKeys'] as $key)
                                            @php $d = $row['divisions'][$key] ?? null; @endphp
                                            <td class="px-4 py-3 text-center">
                                                @if ($d)
                                                    <span
                                                        class="px-2 py-0.5 text-xs font-semibold rounded-full {{ $tones[$d['tone']] }}">{{ $d['label'] }}</span>
                                                @else
                                                    <span class="text-gray-300">-</span>
                                                @endif
                                            </td>
                                        @endforeach
                                        @foreach(['task','result'] as $basket)
                                        <td class="px-4 py-3 text-center text-xs">
                                            {{ isset($row['composition'][$basket]) ? number_format($row['composition'][$basket]*100,3,',','.') . '%' : '-' }}
                                            @if(isset($row['composition']))<p class="text-gray-400">Bobot {{ number_format($row['composition'][$basket.'_weight']*100,2,',','.') }}%</p>@endif
                                        </td>
                                        @endforeach
                                        <td class="px-4 py-3 text-center">
                                            <span
                                                class="px-2 py-1 text-sm font-bold rounded-full {{ $tones[$row['total']['tone']] }}">{{ $row['total']['label'] }}</span>
                                        </td>
                                        <td class="px-4 py-3 text-xs text-yellow-700">
                                            @if ($row['excluded'] > 0)
                                                <p>⚠️ {{ $row['excluded'] }} item belum bisa dinilai</p>
                                            @endif
                                            @if ($row['coverage'])
                                                <p>⚠️ {{ $row['coverage'] }}</p>
                                            @endif
                                            @foreach ($row['moves'] ?? [] as $m)
                                                <p class="text-blue-700">🔀 {{ $m }}</p>
                                            @endforeach
                                            @foreach ($row['notes'] ?? [] as $n)
                                                <p class="text-gray-600">📝 {{ $n }}</p>
                                            @endforeach
                                        </td>
                                    </tr>
                                    <tr x-show="open" x-cloak class="bg-gray-50">
                                        <td colspan="20" class="px-6 py-3">
                                            @include('kpi-reconciliation.partials.task-details')
                                            <h4 class="mb-3 text-sm font-semibold text-gray-800">KPI Hasil</h4>
                                            <table class="w-full text-xs">
                                                <thead class="text-gray-400 uppercase">
                                                    <tr>
                                                        <th class="py-1 text-left">Divisi</th>
                                                        <th class="py-1 text-left">Item</th>
                                                        <th class="py-1 text-right">Bobot</th>
                                                        <th class="py-1 text-right">Nilai</th>
                                                        <th class="py-1 text-right">Batas / target</th>
                                                        <th class="py-1 text-center">Status</th>
                                                        <th class="py-1 text-right">Poin</th>
                                                    </tr>
                                                </thead>
                                                <tbody class="divide-y divide-gray-100">
                                                    @foreach ($row['items'] as $item)
                                                        <tr>
                                                            <td class="py-1 text-gray-500">
                                                                {{ $divisionLabels[$item['division']] ?? $item['division'] }}
                                                            </td>
                                                            <td class="py-1 font-medium text-gray-700">
                                                                {{ $item['name'] }}</td>
                                                            <td class="py-1 text-right text-gray-500">
                                                                {{ $item['weight'] !== null ? $num($item['weight']) . '%' : '-' }}
                                                            </td>
                                                            <td class="py-1 text-right text-gray-700">
                                                                {{ $num($item['value']) }}</td>
                                                            <td class="py-1 text-right text-gray-700">
                                                                {{ $num($item['limit']) }}</td>
                                                            <td class="py-1 text-center">
                                                                <span
                                                                    class="px-2 py-0.5 rounded-full {{ $tones[$item['tone']] }}">{{ $item['label'] }}</span>
                                                            </td>
                                                            <td class="py-1 text-right text-gray-700">
                                                                {{ $item['points'] !== null ? $num($item['points']) : '-' }}
                                                            </td>
                                                        </tr>
                                                    @endforeach
                                                </tbody>
                                            </table>
                                            <p class="mt-2 text-[11px] text-gray-400">
                                                Poin = skor × bobot. Kalau ada item yang tidak dihitung, bobot sisanya
                                                dinormalisasi, jadi jumlah poin bisa berbeda dari total.
                                            </p>
                                        </td>
                                    </tr>
                                </tbody>
                            @empty
                                <tbody>
                                    <tr>
                                        <td colspan="20" class="p-10 text-center text-gray-400">Tidak ada data untuk
                                            filter ini.</td>
                                    </tr>
                                </tbody>
                            @endforelse
                        </table>
                    </div>
                </div>
            @endif

        </div>
    </div>
</x-app-layout>
