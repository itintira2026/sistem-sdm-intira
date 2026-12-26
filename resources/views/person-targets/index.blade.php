<x-app-layout>
<x-slot name="visualTheme">kpi</x-slot>
    <x-slot name="header"><div class="kpi-page-heading"><span class="kpi-heading-icon"><x-kpi.icon name="chart" /></span><div class="min-w-0 flex-1">
        <h2 class="text-xl font-semibold text-gray-800">Target &amp; Nilai KPI Hasil per Orang</h2>
        <p class="mt-1 text-sm text-gray-500">
            Siapkan target dan nilai hasil kerja untuk {{ $kinds[$kind] }} yang menjadi tanggung jawab Anda.
        </p>
    </div></div></x-slot>

    @php
        $exportDivisions=$subjects->filter(fn($u)=>!empty($columns[$u->id]))->map(fn($u)=>$u->division?->name);
        $divisionLabels=$exportDivisions->map(fn($name)=>$name ?: 'Tanpa divisi')->unique()->values();
        $divisionLabel=$divisionLabels->count()>1 ? 'Lintas divisi' : ($divisionLabels->first() ?? 'Divisi penerima');
        $contextLabel=$kinds[$kind].' / Per orang';
        $firstSubject=$subjects->first();
        $stepLinks=[1=>route('kpi-compositions.index',['role'=>$kind,'user_id'=>$firstSubject?->id,'month'=>$month->format('Y-m')]),2=>route('user-templates.index',['kind'=>$kind,'user_id'=>$firstSubject?->id,'month'=>$month->format('Y-m')]),3=>route('person-targets.index',['kind'=>$kind,'month'=>$month->format('Y-m')])];
        $downloadName=\App\Support\KpiTemplateFilename::make($kind,$exportDivisions->all(),'user',$month);
    @endphp
    <div class="py-8">
        <div class="max-w-6xl mx-auto space-y-5 px-4 sm:px-6 lg:px-8">
            @include('kpi-settings.alerts')
            @include('kpi-settings.steps',['step'=>3])
            <form method="GET" action="{{ route('person-targets.index') }}"
                class="flex flex-wrap items-end gap-3 p-4 bg-white border border-gray-200 rounded-xl">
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
            @include('kpi-settings.import-guide')

            <div class="overflow-hidden bg-white border border-gray-200 rounded-xl">
                <div class="px-5 py-4 border-b border-gray-100">
                    <h3 class="font-semibold text-gray-800">Kelengkapan data</h3>
                    <p class="text-xs text-gray-500 mt-0.5">
                        Kolom mengikuti indikator pada template bulan ini untuk masing-masing orang. Satuan sama dengan satuan input, contoh
                        batas 10% ditulis 10.
                    </p>
                </div>
                <div class="kpi-table-scroll overflow-x-auto"><table class="w-full text-sm">
                    <thead class="text-xs text-gray-500 uppercase bg-gray-50">
                        <tr>
                            <th class="px-4 py-3 text-left">Nama</th>
                            <th class="px-4 py-3 text-left">Data terisi</th>
                            <th class="px-4 py-3 text-left">Kolom yang perlu dilengkapi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @forelse ($subjects as $s)
                            @php $c = $completeness[$s->id] ?? null; @endphp
                            <tr>
                                <td class="px-4 py-3">
                                    <p class="font-medium text-gray-800">{{ $s->name }}</p>
                                    <p class="text-xs text-gray-500">{{ $s->username }} ·
                                        {{ $s->division?->name ?? 'tanpa divisi' }}</p>
                                    @php($templateState=$templateStatuses[$s->id] ?? \App\Support\KpiTemplateStatus::counts(0,0))
                                    <div class="mt-2"><x-kpi.badge :tone="$templateState['tone']">{{ $templateState['label'] }}</x-kpi.badge></div>
                                    <p class="mt-1 text-xs text-gray-500">{{ $templateState['description'] }}</p>
                                    <a class="inline-flex mt-1 text-xs text-teal-700 underline" href="{{ route('user-templates.index',['kind'=>$kind,'month'=>$month->format('Y-m'),'user_id'=>$s->id]) }}">Buka indikator orang ini</a>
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
                                    <td class="px-4 py-3 text-xs text-gray-500" colspan="2">Tidak ada yang perlu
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
                </table></div>
            </div>

            @if (!empty($headers))
                <div class="p-5 bg-white border border-gray-200 rounded-xl">
                    <div class="flex flex-wrap items-center justify-between gap-3 mb-4">
                        <div>
                            <h3 class="font-semibold text-gray-800">Unduh dan unggah data</h3>
                            <p class="text-xs text-gray-500">
                                File memuat kolom bulan ({{ $month->format('Y-m') }}) dan nilai yang sudah tersimpan.
                                Sel kosong tidak mengubah apa pun. Mengisi kolom yang tidak berlaku untuk seseorang
                                menolak baris itu.
                            </p>
                        </div>
                        <a href="{{ route('person-targets.template', ['kind' => $kind, 'month' => $month->format('Y-m')]) }}"
                            class="px-4 py-2 text-sm text-gray-700 bg-gray-100 rounded-lg hover:bg-gray-200"> Unduh Template Target &amp; Nilai (.xlsx)</a>
                    </div>

                    <p class="mb-4 text-xs text-gray-500 break-all">File unduhan: <strong>{{ $downloadName }}</strong></p>
                    @if ($editable)
                        <form method="POST" action="{{ route('person-targets.import') }}"
                            enctype="multipart/form-data" x-data="{fileName: ''}" class="flex flex-wrap items-center gap-3">
                            @csrf
                            <input type="hidden" name="kind" value="{{ $kind }}">
                            <input type="hidden" name="month" value="{{ $month->format('Y-m') }}">
                            <input type="file" name="file" accept=".xlsx,.xls,.csv" required @change="fileName=$event.target.files[0]?.name || ''"
                                class="text-sm text-gray-500 file:mr-3 file:py-2 file:px-4 file:rounded-lg file:border-0 file:text-sm file:font-semibold file:bg-teal-50 file:text-teal-700">
                            <button type="submit"
                                class="px-5 py-2 text-sm text-white bg-teal-600 rounded-lg hover:bg-teal-700">Unggah file</button>
                            <p class="w-full text-xs text-gray-500">Excel (.xlsx/.xls) atau CSV, maksimal 5 MB. <span x-text="fileName"></span></p>
                        </form>
                    @else
                        <p class="text-sm font-semibold text-red-600">Bulan sudah lewat. Hanya superadmin yang bisa
                            mengubah target.</p>
                    @endif
                </div>
            @endif

            @if (session('importResults') && count(session('importResults')) > 0)
                <div class="p-5 bg-white border border-gray-200 rounded-xl">
                    <h3 class="mb-3 font-semibold text-gray-700"> Baris yang perlu diperbaiki
                        ({{ count(session('importResults')) }})</h3>
                    <div class="kpi-table-scroll overflow-x-auto"><table class="w-full text-sm">
                        <tbody class="divide-y divide-gray-100">
                            @foreach (session('importResults') as $result)
                                <tr>
                                    <td class="px-3 py-2 font-medium text-gray-700 whitespace-nowrap">Baris
                                        {{ $result['row'] }}</td>
                                    <td class="px-3 py-2 text-red-600">{{ $result['message'] }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table></div>
                </div>
            @endif
        </div>
    </div>
</x-app-layout>
