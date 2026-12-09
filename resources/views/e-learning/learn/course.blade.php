<x-app-layout>
    <x-slot name="visualTheme">elearning</x-slot>
    <x-slot name="pageClass">elearning-ui</x-slot>

    @php
        $progressPercent = $totalMandatory > 0 ? (int) round(($passedMandatory / $totalMandatory) * 100) : 0;
        $branchTz = $timezoneResolver->resolveForAssignment($courseAssignment);
        $tzShort = $timezoneResolver->shortLabel($branchTz);
        $dueEpoch = $courseAssignment->due_date ? $courseAssignment->due_date->getTimestamp() : null;
    @endphp

    <x-slot name="header">
        <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
            <div>
                <p class="text-xs font-bold tracking-wider uppercase text-[#0B6B2E]">PROGRAM TERPADU • LINTAS DIVISI</p>
                <h1 class="mt-0.5 text-xl font-bold tracking-tight text-slate-900 sm:text-2xl">{{ $course->title }}</h1>
                <p class="mt-1 text-sm text-slate-600 tabular-nums">
                    Periode: {{ $course->start_date?->format('d/m/Y') ?? '-' }} s/d {{ $course->end_date?->format('d/m/Y') ?? '-' }}
                    @if ($courseAssignment->due_date)
                        &bull; Tenggat: {{ $courseAssignment->due_date->copy()->setTimezone($branchTz)->format('d/m/Y H:i') }} ({{ $branchTz }})
                    @endif
                </p>
            </div>
            <a href="{{ route('e-learning-karyawan.learn.index') }}" class="el-btn el-btn-secondary shrink-0">
                Kembali ke Belajar Saya
            </a>
        </div>
    </x-slot>

    <div
        class="px-4 py-6 mx-auto max-w-7xl sm:px-6"
        x-data="{
            activeDiv: {{ $firstDivisionId }},
            loaded: { {{ $firstDivisionId }}: true },
            loading: {},
            loadError: {},
            async selectDivision(divId, forceOpen = false) {
                if (!forceOpen && this.activeDiv === divId && window.innerWidth < 1024) {
                    this.activeDiv = 0;
                    return;
                }
                this.activeDiv = divId;
                if (this.loaded[divId] || this.loading[divId]) {
                    return;
                }
                this.loading[divId] = true;
                this.loadError[divId] = null;
                try {
                    const url = '{{ route('e-learning-karyawan.learn.course-division', ['assignment' => $courseAssignment->id, 'divisionId' => '__DIV__']) }}'.replace('__DIV__', divId);
                    const res = await fetch(url, {
                        headers: {
                            'X-Requested-With': 'XMLHttpRequest',
                            'Accept': 'text/html'
                        }
                    });
                    if (!res.ok) {
                        throw new Error(`Gagal memuat modul divisi (HTTP ${res.status}).`);
                    }
                    const html = await res.text();
                    const container = document.getElementById('course-div-panel-' + divId);
                    if (container) {
                        container.innerHTML = html;
                    }
                    this.loaded[divId] = true;
                } catch (err) {
                    this.loadError[divId] = err.message || 'Gagal memuat modul divisi.';
                    if (window.elToast) {
                        window.elToast(this.loadError[divId], 'error');
                    }
                } finally {
                    this.loading[divId] = false;
                }
            }
        }"
    >
        @include('e-learning.components.ui-shell')

        <div class="grid grid-cols-1 gap-6 lg:grid-cols-12 lg:items-start">
            {{-- Left Column: Course Description + Lazy-Loaded Division Tabs & Module Cards --}}
            <div class="space-y-5 lg:col-span-8">
                <section class="p-5 el-card">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <h2 class="text-base font-bold text-slate-900">Ringkasan Event Besar</h2>
                        @include('e-learning.components.status-badge', ['status' => $courseAssignment->status])
                    </div>
                    <p class="mt-2 text-sm leading-6 text-slate-600">
                        {{ $course->description ?: 'Selesaikan seluruh modul wajib di setiap tab divisi untuk menyelesaikan Event Besar ini.' }}
                    </p>
                </section>

                <section class="p-5 space-y-4 el-card">
                    {{-- Desktop Division Tabs --}}
                    <div class="hidden gap-2 pb-3 overflow-x-auto border-b lg:flex border-slate-200/80">
                        @foreach ($divisions as $divInfo)
                            @php $divId = (int) $divInfo['division']->id; @endphp
                            <button
                                type="button"
                                @click="selectDivision({{ $divId }}, true)"
                                :class="activeDiv === {{ $divId }} ? 'bg-[#0B6B2E] text-white border-[#0B6B2E]' : 'bg-white text-slate-700 border-slate-200 hover:bg-slate-50'"
                                class="px-4 py-2 text-sm font-semibold border rounded-xl min-h-[44px] transition whitespace-nowrap tabular-nums"
                            >
                                {{ $divInfo['division']->name }}
                                <span class="ml-1.5 text-xs opacity-85">({{ $divInfo['passed_count'] }}/{{ $divInfo['items_count'] }})</span>
                            </button>
                        @endforeach
                    </div>

                    {{-- Panels / Mobile Accordions --}}
                    <div class="space-y-3">
                        @foreach ($divisions as $divInfo)
                            @php $divId = (int) $divInfo['division']->id; @endphp
                            <div class="border rounded-xl border-slate-200 lg:border-0" x-show="activeDiv === {{ $divId }} || window.innerWidth < 1024">
                                <button
                                    type="button"
                                    @click="selectDivision({{ $divId }})"
                                    class="flex items-center justify-between w-full p-4 text-left bg-slate-50 rounded-xl lg:hidden min-h-[44px]"
                                >
                                    <span class="font-bold text-slate-900 tabular-nums">
                                        {{ $divInfo['division']->name }} ({{ $divInfo['passed_count'] }}/{{ $divInfo['items_count'] }})
                                    </span>
                                    <span class="text-xs font-semibold text-[#0B6B2E]" x-text="activeDiv === {{ $divId }} ? 'Tutup' : 'Buka'"></span>
                                </button>

                                <div class="p-4 lg:p-0" x-show="activeDiv === {{ $divId }}" x-transition.opacity.duration.150ms>
                                    <div x-show="loading[{{ $divId }}]" x-cloak class="p-4 text-sm text-slate-500 border rounded-xl border-slate-200 bg-slate-50">
                                        Memuat modul divisi {{ $divInfo['division']->name }}...
                                    </div>
                                    <div x-show="loadError[{{ $divId }}]" x-cloak class="p-4 text-sm border rounded-xl border-rose-200 bg-rose-50 text-rose-700" x-text="loadError[{{ $divId }}]"></div>
                                    <div id="course-div-panel-{{ $divId }}">
                                        @if ($divId === $firstDivisionId)
                                            @include('e-learning.learn.partials.course-division-items', ['modules' => $initialModules, 'courseAssignment' => $courseAssignment])
                                        @endif
                                    </div>
                                </div>
                            </div>
                        @endforeach
                    </div>
                </section>
            </div>

            {{-- Right Sticky Sidebar: Overall Progress, Due Countdown, Division Checklist, Certificate CTA --}}
            <aside class="space-y-4 lg:col-span-4 lg:sticky lg:top-6">
                {{-- Overall Progress --}}
                <section class="p-5 space-y-3 el-card">
                    <div class="flex items-center justify-between">
                        <h2 class="text-sm font-bold tracking-wide uppercase text-slate-700">Progres Event Besar</h2>
                        <span class="text-lg font-bold text-[#0B6B2E] tabular-nums">{{ $progressPercent }}%</span>
                    </div>
                    <div class="w-full h-2.5 overflow-hidden rounded-full bg-slate-100">
                        <div class="h-full transition-all duration-300 rounded-full bg-[#0B6B2E]" style="width: {{ $progressPercent }}%"></div>
                    </div>
                    <p class="text-xs font-medium text-slate-600 tabular-nums">
                        {{ $passedMandatory }} / {{ $totalMandatory }} Modul Wajib Selesai
                    </p>
                </section>

                {{-- Due Countdown --}}
                @if ($courseAssignment->due_date)
                    <section
                        class="p-5 space-y-2 el-card"
                        x-data="{
                            dueEpoch: {{ (int) $dueEpoch }},
                            label: '',
                            urgent: false,
                            tick() {
                                const diff = this.dueEpoch - Math.floor(Date.now() / 1000);
                                if (diff <= 0) {
                                    this.label = 'Tenggat Telah Berakhir';
                                    this.urgent = true;
                                    return;
                                }
                                const days = Math.floor(diff / 86400);
                                const hours = Math.floor((diff % 86400) / 3600);
                                const mins = Math.floor((diff % 3600) / 60);
                                this.urgent = diff < 172800;
                                this.label = days > 0 ? `${days}h ${hours}j ${mins}m` : `${hours}j ${mins}m`;
                            }
                        }"
                        x-init="tick(); setInterval(() => tick(), 60000)"
                    >
                        <p class="text-xs font-bold tracking-wide uppercase text-slate-500">Batas Waktu Penyelesaian</p>
                        <p class="text-sm font-bold text-slate-900 tabular-nums">
                            {{ $courseAssignment->due_date->copy()->setTimezone($branchTz)->format('d/m/Y H:i') }}
                            <span class="text-xs font-normal text-slate-500">({{ $branchTz }})</span>
                        </p>
                        @if ($courseAssignment->status !== 'passed')
                            <p class="text-xs font-semibold tabular-nums" :class="urgent ? 'text-rose-700' : 'text-[#0D9488]'" x-text="'Sisa waktu: ' + label"></p>
                        @endif
                    </section>
                @endif

                {{-- Division Checklist --}}
                <section class="p-5 space-y-3 el-card">
                    <h2 class="text-sm font-bold tracking-wide uppercase text-slate-700">Checklist Divisi</h2>
                    <ul class="space-y-2">
                        @foreach ($divisions as $divInfo)
                            @php
                                $divId = (int) $divInfo['division']->id;
                                $isDone = $divInfo['items_count'] > 0 && $divInfo['passed_count'] >= $divInfo['items_count'];
                            @endphp
                            <li>
                                <button
                                    type="button"
                                    @click="selectDivision({{ $divId }}, true)"
                                    :class="activeDiv === {{ $divId }} ? 'border-[#0B6B2E] bg-emerald-50/60' : 'border-slate-200/80 bg-white hover:bg-slate-50'"
                                    class="flex items-center justify-between w-full px-3.5 py-2.5 text-left border rounded-xl transition"
                                >
                                    <span class="flex items-center gap-2.5 min-w-0">
                                        <span class="flex h-5 w-5 shrink-0 items-center justify-center rounded-full border {{ $isDone ? 'border-[#0B6B2E] bg-[#0B6B2E] text-white' : 'border-slate-300 bg-white text-transparent' }}">
                                            <svg class="w-3 h-3" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24" aria-hidden="true">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="m4.5 12.75 6 6 9-13.5"/>
                                            </svg>
                                        </span>
                                        <span class="text-sm font-semibold truncate text-slate-800">{{ $divInfo['division']->name }}</span>
                                    </span>
                                    <span class="text-xs font-semibold text-slate-600 tabular-nums shrink-0">
                                        {{ $divInfo['passed_count'] }}/{{ $divInfo['items_count'] }}
                                    </span>
                                </button>
                            </li>
                        @endforeach
                    </ul>
                </section>

                {{-- Certificate CTA --}}
                @if ($courseAssignment->status === 'passed' && $courseAssignment->certificate_code)
                    <section class="p-5 space-y-3 el-card el-card-gold">
                        <p class="text-xs font-bold tracking-wider uppercase text-[#A9803A]">Sertifikat Event Terbit</p>
                        <p class="text-sm font-bold text-slate-900">Event Besar Selesai &amp; Lulus</p>
                        <p class="font-mono text-xs break-all text-slate-600">{{ $courseAssignment->certificate_code }}</p>
                        <div class="flex flex-col gap-2 pt-1">
                            <a href="{{ route('e-learning-karyawan.certificates.download', $courseAssignment) }}" class="w-full el-btn el-btn-primary">
                                Unduh Sertifikat PDF
                            </a>
                            <a href="{{ route('e-learning-karyawan.certificates.index', ['highlight' => $courseAssignment->id]) }}" class="w-full el-btn el-btn-gold">
                                Lihat Detail Sertifikat
                            </a>
                        </div>
                    </section>
                @endif
            </aside>
        </div>
    </div>
</x-app-layout>
