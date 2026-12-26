@php
    $hasComposition = isset($composition);
    $total = $hasComposition ? ($composition['total'] === null ? null : $composition['total']*100) : ($isFinal ? ($finalRow['total']['percent'] ?? null) : ($monthlyKpi->total_percentage ?? null));
@endphp
<section class="kpi-personal-total" aria-label="Nilai KPI bulanan" data-kpi-summary>
    <div><p class="text-sm font-semibold text-teal-800">{{ $hasComposition ? 'Grand Total KPI Tugas & Hasil' : ($isFinal ? 'Nilai KPI tersimpan' : 'KPI Tugas · periode lama') }}</p><p class="mt-2 text-4xl font-bold text-teal-800">{{ $percent($total, 3) }}</p><p class="mt-2 text-xs text-teal-800">{{ $isFinal ? 'Periode final · nilai mengikuti snapshot tersimpan.' : 'Nilai berjalan · mengikuti penilaian dan kelengkapan data bulan ini.' }}</p></div>
    <x-kpi.badge :tone="$isFinal ? 'neutral' : 'info'" :icon="$isFinal ? 'check' : 'clock'">{{ $isFinal ? 'Final' : 'Berjalan' }}</x-kpi.badge>
</section>
@if($hasComposition)
    <div class="grid gap-4 sm:grid-cols-2">
        @foreach(['task'=>['Tugas','task'], 'result'=>['Hasil','chart']] as $key=>[$label,$icon])
        <section class="p-5 bg-white border border-gray-200 rounded-2xl">
            <x-kpi.section-heading :title="'KPI '.$label" :icon="$icon" />
            <p class="text-2xl font-bold text-gray-800">{{ ($composition[$key.'_weight'] ?? 0)==0 ? 'Tidak dialokasikan' : $percent($composition[$key] === null ? null : $composition[$key]*100, 3) }}</p>
            <p class="mt-2 text-sm text-gray-500">Porsi {{ number_format($composition[$key.'_weight']*100,2) }}% dari KPI akhir</p>
            <p class="mt-1 text-xs text-gray-500">Kontribusi: {{ $composition[$key] === null ? '—' : number_format($composition[$key]*$composition[$key.'_weight']*100,3).' poin' }}</p>
        </section>
        @endforeach
    </div>
    @if(!empty($composition['issue']))<p class="p-4 text-sm text-amber-800 border border-amber-200 bg-amber-50 rounded-xl">{{ $composition['issue'] }}. Belum lengkap berbeda dengan nilai 0%.</p>@endif
    @if(!empty($composition['divisions']))
    <section class="p-5 bg-white border border-gray-200 rounded-2xl">
        <x-kpi.section-heading title="Ringkasan per Divisi" icon="chart" description="Skor divisi sebelum dikonversi menjadi bagian dari nilai akhir." />
        <div class="grid gap-3 sm:grid-cols-2">@foreach($composition['divisions'] as $key=>$score)
            <div class="p-4 border border-gray-100 rounded-xl"><p class="text-sm text-gray-600">{{ config('daily_report_fo.score_divisions.'.$key, $key) }}</p><p class="mt-1 text-xl font-bold text-teal-800">{{ $percent($score === null ? null : $score*100) }}</p></div>
        @endforeach</div>
    </section>
    @endif
@endif
<section class="p-5 bg-white border border-gray-200 rounded-2xl" data-kpi-task-details>
    <x-kpi.section-heading title="Rincian Penilaian Tugas" icon="task" :description="$showTaskWeights ? 'Bobot, progres, dan status tugas yang membentuk nilai.' : 'Progres dan status tugas yang membentuk nilai. Status laporan tersedia pada tab Riwayat Tugas.'" />
    @if($taskDetails && ($taskDetails['mode'] ?? '')==='composed')
        <div class="space-y-4">@foreach($taskDetails['divisions'] as $division)
            <details class="kpi-personal-division"><summary><span>{{ $division['label'] }}</span><strong>{{ $showTaskWeights && $division['expected_weight']==0 && $division['expected_weight']!==null ? 'Tidak dialokasikan' : $percent($division['score']) }}</strong></summary>
                <div class="p-4 space-y-4">
                    @if($showTaskWeights)<p class="text-xs text-gray-500">Bobot terpasang {{ number_format($division['actual_weight'],2) }}% · Porsi Tugas {{ $division['expected_weight'] === null ? 'belum diatur' : number_format($division['expected_weight'],2).'%' }}</p>@endif
                    @foreach($division['issues'] as $issue)
                        @if($showTaskWeights || (!str_contains(mb_strtolower($issue), 'bobot') && !str_contains(mb_strtolower($issue), 'porsi tugas')))<p class="text-xs text-amber-800">{{ $issue }}</p>@endif
                    @endforeach
                    @forelse($division['tasks'] as $detail)
                        <article class="kpi-personal-task"><p class="font-semibold text-sm text-gray-800">{{ $detail['title'] }}</p><p class="mt-1 text-xs text-gray-500">{{ $detail['period_start'] }} – {{ $detail['period_end'] }} · {{ $detail['mode'] }}</p>
                            <p class="mt-1 text-xs text-gray-500">Target: {{ $detail['target'] }}</p>
                            <dl class="kpi-personal-metrics">@if($showTaskWeights)<div><dt>Bobot asli</dt><dd>{{ $detail['weight']===null ? 'Belum diatur' : number_format($detail['weight'],2).'%' }}</dd></div>@endif<div><dt>Progres tugas</dt><dd>{{ $detail['progress']===null ? '—' : $percent($detail['progress']) }}</dd></div>@if($showTaskWeights)<div><dt>Poin dalam divisi</dt><dd>{{ $detail['points']===null ? '—' : number_format($detail['points'],2) }}</dd></div>@endif</dl>
                            <p class="mt-2 text-xs {{ $detail['progress']===null ? 'text-amber-800' : 'text-gray-600' }}">{{ $detail['pending'] ? 'Menunggu keputusan' : $detail['status'] }}</p>
                            @if($detail['impact_note'] ?? null)<p class="mt-1 text-xs text-gray-600">{{ $detail['impact_note'] }}</p>@endif
                            @if($detail['note'])<p class="mt-1 text-xs text-gray-500">{{ $detail['note'] }}</p>@endif
                        </article>
                    @empty<p class="text-sm text-gray-500">Tidak ada tugas yang dihitung pada divisi ini.</p>@endforelse
                    @if($showTaskWeights)<p class="text-xs text-gray-500">Poin dalam divisi = capaian ÷ 100 × bobot asli; bukan kontribusi langsung pada KPI akhir.</p>@endif
                </div>
            </details>
        @endforeach</div>
    @elseif($isFinal)
        <p class="text-sm text-gray-500">Rincian tugas belum tersimpan pada finalisasi ini. Nilai final tetap mengikuti snapshot, bukan perhitungan ulang.</p>
    @elseif($hasComposition)
        <p class="text-sm text-gray-500">Rincian tugas belum tersedia pada komposisi ini.</p>
    @else
        <p class="mb-4 text-sm text-gray-500">Periode tanpa komposisi menggunakan perhitungan KPI Tugas lama.</p>
        <div class="space-y-3">@forelse($breakdown as $row)
            <article class="kpi-personal-task"><p class="text-sm font-semibold">{{ $row['task']->title }}</p><p class="mt-1 text-xs text-gray-500">{{ $row['task']->period_start?->format('d M Y') }} – {{ $row['task']->period_end?->format('d M Y') }}</p><dl class="kpi-personal-metrics">@if($showTaskWeights)<div><dt>Bobot</dt><dd>{{ number_format($row['weight'],2) }}%</dd></div>@endif<div><dt>Progres tugas</dt><dd>{{ $percent($row['percentage']) }}</dd></div>@if($showTaskWeights)<div><dt>Kontribusi lama</dt><dd>{{ number_format($row['contribution'],2) }} poin</dd></div>@endif</dl></article>
        @empty<p class="text-sm text-gray-500">Rincian penilaian tugas belum tersedia pada bulan ini.</p>@endforelse</div>
    @endif
    <a class="inline-flex mt-5 text-sm font-semibold text-teal-700" href="{{ $historyUrl ?? route('tasks.my-kpi', $period + ['tab'=>'history']) }}">Lihat Riwayat Tugas →</a>
</section>
