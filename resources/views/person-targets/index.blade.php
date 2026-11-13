<x-app-layout>
    <x-slot name="header">
        <h2 class="text-xl font-semibold text-gray-800">🎯 Target per Orang</h2>
        <p class="mt-1 text-sm text-gray-500">
            Upload data hasil kerja dan target untuk {{ $kinds[$kind] }} yang menjadi tanggung jawab Anda.
        </p>
    </x-slot>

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

            <form method="GET" action="{{ route('person-targets.index') }}"
                class="flex flex-wrap items-end gap-3 p-4 bg-white rounded-lg shadow-sm">
                @if (count($kinds) > 1)
                    <div>
                        <label class="block mb-1 text-xs font-medium text-gray-500">Jabatan</label>
                        <select name="kind" onchange="this.form.submit()"
                            class="px-3 py-2 text-sm border border-gray-300 rounded-lg">
                            @foreach ($kinds as $key => $label)
                                <option value="{{ $key }}" {{ $kind === $key ? 'selected' : '' }}>
                                    {{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                @else
                    <input type="hidden" name="kind" value="{{ $kind }}">
                @endif
                <div>
                    <label class="block mb-1 text-xs font-medium text-gray-500">Bulan</label>
                    <input type="month" name="month" value="{{ $month->format('Y-m') }}"
                        onchange="this.form.submit()" class="px-3 py-2 text-sm border border-gray-300 rounded-lg">
                </div>
            </form>

            <div class="overflow-hidden bg-white rounded-lg shadow-sm">
                <div class="px-5 py-4 border-b border-gray-100">
                    <h3 class="font-semibold text-gray-800">Kelengkapan data</h3>
                    <p class="text-xs text-gray-400 mt-0.5">
                        Kolom dibentuk dari item template aktif tiap orang. Satuan sama dengan satuan input, contoh
                        batas 10% ditulis 10.
                    </p>
                </div>
                <table class="w-full text-sm">
                    <thead class="text-xs text-gray-500 uppercase bg-gray-50">
                        <tr>
                            <th class="px-4 py-3 text-left">Nama</th>
                            <th class="px-4 py-3 text-left">Terisi</th>
                            <th class="px-4 py-3 text-left">Yang belum</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @forelse ($subjects as $s)
                            @php $c = $completeness[$s->id] ?? null; @endphp
                            <tr>
                                <td class="px-4 py-3">
                                    <p class="font-medium text-gray-800">{{ $s->name }}</p>
                                    <p class="text-xs text-gray-400">{{ $s->username }} ·
                                        {{ $s->division?->name ?? 'tanpa divisi' }}</p>
                                </td>
                                @if ($c)
                                    <td class="px-4 py-3 text-xs text-gray-600">{{ $c['filled'] }} /
                                        {{ $c['total'] }} kolom</td>
                                    <td class="px-4 py-3 text-xs text-yellow-700">
                                        @foreach ($c['missing'] as $m)
                                            <code class="block">{{ $m }}</code>
                                        @endforeach
                                    </td>
                                @else
                                    <td class="px-4 py-3 text-xs text-gray-400" colspan="2">Tidak ada yang perlu
                                        diupload di template bulan ini.</td>
                                @endif
                            </tr>
                        @empty
                            <tr>
                                <td colspan="3" class="p-8 text-center text-gray-400">Tidak ada orang yang menjadi
                                    tanggung jawab Anda.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            @if (!empty($headers))
                <div class="p-5 bg-white rounded-lg shadow-sm">
                    <div class="flex flex-wrap items-center justify-between gap-3 mb-4">
                        <div>
                            <h3 class="font-semibold text-gray-800">Upload</h3>
                            <p class="text-xs text-gray-400">
                                File memuat kolom bulan ({{ $month->format('Y-m') }}) dan nilai yang sudah tersimpan.
                                Sel kosong tidak mengubah apa pun. Mengisi kolom yang tidak berlaku untuk seseorang
                                menolak baris itu.
                            </p>
                        </div>
                        <a href="{{ route('person-targets.template', ['kind' => $kind, 'month' => $month->format('Y-m')]) }}"
                            class="px-4 py-2 text-sm text-gray-700 bg-gray-100 rounded-lg hover:bg-gray-200">📥 Unduh
                            template</a>
                    </div>

                    @if ($editable)
                        <form method="POST" action="{{ route('person-targets.import') }}"
                            enctype="multipart/form-data" class="flex flex-wrap items-center gap-3">
                            @csrf
                            <input type="hidden" name="kind" value="{{ $kind }}">
                            <input type="hidden" name="month" value="{{ $month->format('Y-m') }}">
                            <input type="file" name="file" accept=".xlsx,.xls,.csv" required
                                class="text-sm text-gray-500 file:mr-3 file:py-2 file:px-4 file:rounded-lg file:border-0 file:text-sm file:font-semibold file:bg-teal-50 file:text-teal-700">
                            <button type="submit"
                                class="px-5 py-2 text-sm text-white bg-teal-600 rounded-lg hover:bg-teal-700">📤
                                Upload</button>
                        </form>
                    @else
                        <p class="text-sm font-semibold text-red-600">Bulan sudah lewat. Hanya superadmin yang bisa
                            mengubah target.</p>
                    @endif
                </div>
            @endif

            @if (session('importResults') && count(session('importResults')) > 0)
                <div class="p-5 bg-white rounded-lg shadow-sm">
                    <h3 class="mb-3 font-semibold text-gray-700">⚠️ Baris yang gagal
                        ({{ count(session('importResults')) }})</h3>
                    <table class="w-full text-sm">
                        <tbody class="divide-y divide-gray-100">
                            @foreach (session('importResults') as $result)
                                <tr>
                                    <td class="px-3 py-2 font-medium text-gray-700 whitespace-nowrap">Baris
                                        {{ $result['row'] }}</td>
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
