<x-app-layout>
    <x-slot name="header">
        <h2 class="text-xl font-semibold text-gray-800">🎯 Target KPI</h2>
        <p class="mt-1 text-sm text-gray-500">
            Upload target untuk bagian divisi <strong>{{ $divisions[$divisionKey] }}</strong>
        </p>
    </x-slot>

    @php
        $ctx = [
            'role' => $role,
            'month' => $month->format('Y-m'),
            'level' => $level,
            'division' => $divisionKey,
        ];
    @endphp

    <div class="py-8">
        <div class="max-w-5xl mx-auto space-y-4 sm:px-6 lg:px-8">

            @if (session('success'))
                <div class="p-4 text-green-700 bg-green-100 rounded-lg">{{ session('success') }}</div>
            @endif
            @if (session('error'))
                <div class="p-4 text-red-700 bg-red-100 rounded-lg">{{ session('error') }}</div>
            @endif
            @if ($errors->any())
                <div class="p-4 text-red-700 bg-red-100 rounded-lg">
                    <ul class="ml-4 list-disc">
                        @foreach ($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            {{-- Filter --}}
            <form method="GET" action="{{ route('report-targets.index') }}"
                class="flex flex-wrap items-end gap-3 p-4 bg-white rounded-lg shadow-sm">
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
                    <label class="block mb-1 text-xs font-medium text-gray-500">Level</label>
                    <select name="level" onchange="this.form.submit()"
                        class="px-3 py-2 text-sm border border-gray-300 rounded-lg">
                        @foreach ($levels as $key => $label)
                            <option value="{{ $key }}" {{ $level === $key ? 'selected' : '' }}>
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
                @if ($isSuperadmin)
                    <div>
                        <label class="block mb-1 text-xs font-medium text-gray-500">Divisi</label>
                        <select name="division" onchange="this.form.submit()"
                            class="px-3 py-2 text-sm border border-gray-300 rounded-lg">
                            @foreach ($divisions as $key => $label)
                                <option value="{{ $key }}" {{ $divisionKey === $key ? 'selected' : '' }}>
                                    {{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                @endif
            </form>

            @if ($items->isEmpty())
                <div class="p-10 text-center text-gray-500 bg-white rounded-lg shadow-sm">
                    <p class="mb-2 text-3xl">🧩</p>
                    <p>Belum ada field KPI di template <strong>{{ $roles[$role] }}</strong>
                        bulan {{ $month->translatedFormat('F Y') }} untuk pilihan ini
                        ({{ $levels[$level] }}, divisi {{ $divisions[$divisionKey] }}).</p>
                    <a href="{{ route('report-templates.index', ['role' => $role, 'month' => $month->format('Y-m'), 'division' => $divisionKey]) }}"
                        class="inline-block mt-3 text-sm text-teal-700 underline">Atur template dulu</a>
                </div>
            @else
                {{-- Kelengkapan --}}
                <div class="overflow-hidden bg-white rounded-lg shadow-sm">
                    <div class="px-5 py-4 border-b border-gray-100">
                        <h3 class="font-semibold text-gray-800">Field KPI dan kelengkapan target</h3>
                        <p class="text-xs text-gray-400 mt-0.5">
                            Satuan target dan ambang sama dengan satuan input field. Contoh ambang 10% ditulis 10,
                            bukan 10%.
                        </p>
                    </div>
                    <table class="w-full text-sm">
                        <thead class="text-xs text-gray-500 uppercase bg-gray-50">
                            <tr>
                                <th class="px-4 py-3 text-left">Field</th>
                                <th class="px-4 py-3 text-left">Kolom di file</th>
                                <th class="px-4 py-3 text-left">Terisi</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100">
                            @foreach ($completeness as $row)
                                <tr>
                                    <td class="px-4 py-3">
                                        <p class="font-medium text-gray-800">{{ $row['item']->field->name }}</p>
                                        <p class="text-xs text-gray-400">
                                            {{ config('daily_report_fo.formulas')[$row['formula']] ?? 'nilai saja (bukan KPI)' }}
                                        </p>
                                        {{-- {{ config('daily_report_fo.formulas')[$row['formula']] ?? '-' }}</p> --}}
                                    </td>
                                    <td class="px-4 py-3">
                                        @foreach ($row['columns'] as $col)
                                            <code class="block text-xs text-gray-600">{{ $col['header'] }}</code>
                                        @endforeach
                                    </td>
                                    {{-- <td class="px-4 py-3 text-xs text-gray-600">
                                        @if ($row['formula'] === 'green_count')
                                            {{ $row['green_no'] }} bertarget 'tidak', sisanya 'ya'
                                            (dari {{ $row['total'] }})
                                        @elseif ($row['formula'] === 'cap_actual')
                                            target {{ $row['filled_target'] }}/{{ $row['total'] }} ·
                                            realisasi {{ $row['filled_actual'] }}/{{ $row['total'] }}
                                        @else
                                            {{ $row['filled_target'] }}/{{ $row['total'] }}
                                        @endif
                                    </td> --}}
                                    <td class="px-4 py-3 text-xs text-gray-600">
                                        @forelse ($row['columns'] as $col)
                                            <p>{{ $col['header'] }}: {{ $col['filled'] }}/{{ $row['total'] }}</p>
                                        @empty
                                            <span class="text-gray-400">Tidak ada yang diupload (batas diatur di
                                                template)</span>
                                        @endforelse
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                {{-- Template + upload --}}
                <div class="p-5 bg-white rounded-lg shadow-sm">
                    <div class="flex flex-wrap items-center justify-between gap-3 mb-4">
                        <div>
                            <h3 class="font-semibold text-gray-800">Upload target</h3>
                            <p class="text-xs text-gray-400">
                                File yang diunduh memuat kolom bulan ({{ $month->format('Y-m') }}) dan nilai yang sudah
                                tersimpan. File untuk bulan lain ditolak. Sel kosong tidak mengubah apa pun.
                            </p>
                        </div>
                        <a href="{{ route('report-targets.template', $ctx) }}"
                            class="px-4 py-2 text-sm text-gray-700 bg-gray-100 rounded-lg hover:bg-gray-200">
                            📥 Unduh template
                        </a>
                    </div>

                    @if ($editable)
                        <form method="POST" action="{{ route('report-targets.import') }}"
                            enctype="multipart/form-data" class="flex flex-wrap items-center gap-3">
                            @csrf
                            @foreach ($ctx as $k => $v)
                                <input type="hidden" name="{{ $k }}" value="{{ $v }}">
                            @endforeach
                            <input type="file" name="file" accept=".xlsx,.xls,.csv" required
                                class="text-sm text-gray-500 file:mr-3 file:py-2 file:px-4 file:rounded-lg file:border-0 file:text-sm file:font-semibold file:bg-teal-50 file:text-teal-700">
                            <button type="submit"
                                class="px-5 py-2 text-sm text-white bg-teal-600 rounded-lg hover:bg-teal-700">
                                📤 Upload
                            </button>
                        </form>
                    @else
                        <p class="text-sm font-semibold text-red-600">
                            Bulan sudah lewat. Hanya superadmin yang bisa mengubah target.
                        </p>
                    @endif
                </div>
            @endif

            {{-- Hasil import --}}
            @if (session('importResults') && count(session('importResults')) > 0)
                <div class="p-5 bg-white rounded-lg shadow-sm">
                    <h3 class="mb-3 font-semibold text-gray-700">
                        ⚠️ Baris yang gagal ({{ count(session('importResults')) }})
                    </h3>
                    <table class="w-full text-sm">
                        <tbody class="divide-y divide-gray-100">
                            @foreach (session('importResults') as $result)
                                <tr>
                                    <td class="px-3 py-2 font-medium text-gray-700 whitespace-nowrap">
                                        Baris {{ $result['row'] }}</td>
                                    <td class="px-3 py-2 text-red-600">{{ $result['message'] }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif

        </div>
    </div>
</x-app-layout>
