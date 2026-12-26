<section class="mb-6" aria-label="Rincian KPI Tugas">
    @php $showTaskWeights = $showTaskWeights ?? app(\App\Services\TaskWeightVisibilityService::class)->canView(auth()->user()); @endphp
    <h4 class="mb-3 text-sm font-semibold text-gray-800">KPI Tugas</h4>
    @if (!isset($row['task_details']))
        <p class="text-xs text-gray-500">{{ $mode === 'final' ? 'Rincian tugas belum tersimpan pada finalisasi ini' : 'Rincian tugas belum tersedia.' }}</p>
    @elseif ($row['task_details']['mode'] === 'legacy')
        <p class="text-xs text-gray-500">Periode ini belum menggunakan komposisi Tugas dan Hasil. Rekonsiliasi mengikuti perhitungan Hasil lama; nilai Tugas tidak ditambahkan ke total ini. Pemantauan tugas tetap tersedia di KPI Tugas Tim.</p>
    @else
        <div class="space-y-4">
            @foreach ($row['task_details']['divisions'] as $division)
                <div class="p-4 bg-white border border-gray-200 rounded-xl">
                    <h5 class="text-sm font-semibold text-gray-800">{{ $division['label'] }}</h5>
                    <div class="flex flex-wrap gap-x-6 gap-y-1 mt-2 text-xs text-gray-600">
                        @if($showTaskWeights)<p>Target total bobot: <strong>{{ $division['expected_weight'] === null ? 'Belum diatur' : $num($division['expected_weight']).'%' }}</strong></p>
                        <p>Bobot terpasang: <strong>{{ $num($division['actual_weight']) }}%</strong></p>@endif
                        <p>Skor Tugas divisi: <strong>{{ $showTaskWeights && ($division['expected_weight'] === 0.0 || $division['expected_weight'] === 0) ? 'Tidak dialokasikan' : ($division['score'] === null ? 'Belum lengkap' : $num($division['score']).'%') }}</strong></p>
                    </div>
                    @if ($division['issues'])
                        <ul class="mt-2 space-y-1 text-xs text-amber-800">
                            @foreach ($division['issues'] as $issue)
                                @if($showTaskWeights || (!str_contains(mb_strtolower($issue), 'bobot') && !str_contains(mb_strtolower($issue), 'porsi tugas')))<li>{{ $issue }}</li>@endif
                            @endforeach
                        </ul>
                    @endif
                    @if ($division['tasks'])
                        <div class="mt-3 overflow-x-auto">
                            <table class="w-full text-xs min-w-[720px]">
                                <thead class="text-gray-500 border-b border-gray-100">
                                    <tr>
                                        <th class="py-2 pr-3 text-left">Tugas / Periode</th>
                                        <th class="p-2 text-left">Jenis / Mode</th>
                                        <th class="p-2 text-left">Target personal</th>
                                        @if($showTaskWeights)<th class="p-2 text-right">Bobot asli</th>@endif
                                        <th class="p-2 text-right">Progres</th>
                                        @if($showTaskWeights)<th class="p-2 text-right">Poin dalam divisi</th>@endif
                                        <th class="py-2 pl-3 text-left">Status</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-gray-100">
                                    @foreach ($division['tasks'] as $taskDetail)
                                        <tr class="align-top">
                                            <td class="py-3 pr-3">
                                                <p class="font-medium text-gray-800 break-words">{{ $taskDetail['title'] }}</p>
                                                <p class="mt-1 text-gray-500">{{ $taskDetail['period_start'] ?? '-' }} — {{ $taskDetail['period_end'] ?? '-' }}</p>
                                            </td>
                                            <td class="p-2">{{ $taskDetail['tracking'] }} / {{ $taskDetail['mode'] }}</td>
                                            <td class="p-2">{{ $taskDetail['target'] }}</td>
                                            @if($showTaskWeights)<td class="p-2 text-right">{{ $taskDetail['weight'] === null ? 'Belum diatur' : $num($taskDetail['weight']).'%' }}</td>@endif
                                            <td class="p-2 text-right">{{ $taskDetail['progress'] === null ? '-' : $num($taskDetail['progress']).'%' }}</td>
                                            @if($showTaskWeights)<td class="p-2 text-right">{{ $taskDetail['points'] === null ? '-' : $num($taskDetail['points']) }}</td>@endif
                                            <td class="py-3 pl-3">
                                                <p class="font-medium {{ $taskDetail['progress'] === null ? 'text-amber-800' : ($taskDetail['progress'] >= 100 ? 'text-green-700' : 'text-gray-700') }}">{{ $taskDetail['status'] }}</p>
                                                @if($taskDetail['impact_note'] ?? null)<p class="mt-1 text-gray-500">{{ $taskDetail['impact_note'] }}</p>@endif
                                                @if ($taskDetail['note'])<p class="mt-1 text-gray-500">{{ $taskDetail['note'] }}</p>@endif
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif
                </div>
            @endforeach
        </div>
        @if($showTaskWeights)<p class="mt-3 text-xs text-gray-500">Poin dalam divisi = progres ÷ 100 × bobot asli. Poin ini belum dikonversi menjadi kontribusi pada KPI akhir. Tugas mengikuti bulan tanggal selesai; penerima yang dinonaktifkan/dibekukan dan tugas tidak aktif tidak dihitung.</p>@endif
    @endif
</section>
