<x-app-layout>
    <x-slot name="visualTheme">elearning</x-slot>
    <x-slot name="pageClass">elearning-ui</x-slot>

    <x-slot name="header">
        <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
            <div>
                <p class="text-xs font-semibold tracking-wider uppercase text-[#0B6B2E]">Pusat Pembelajaran Karyawan</p>
                <h1 class="mt-0.5 text-xl font-bold tracking-tight text-slate-900 sm:text-2xl">Belajar Saya</h1>
                <p class="mt-1 text-sm text-slate-600">
                    Daftar modul materi dan Event Besar lintas divisi yang ditugaskan kepada Anda.
                </p>
            </div>
            <a href="{{ route('e-learning-karyawan.certificates.index') }}" class="el-btn el-btn-secondary shrink-0">
                <svg class="w-4 h-4 text-[#A9803A]" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75 11.25 15 15 9.75M7.5 3.75h9a2.25 2.25 0 0 1 2.25 2.25v14.25l-6.75-3-6.75 3V6A2.25 2.25 0 0 1 7.5 3.75z"/>
                </svg>
                Riwayat &amp; Sertifikat Saya
            </a>
        </div>
    </x-slot>

    @php
        $activeStatus = $filters['status'] ?? '';
    @endphp

    <div
        class="px-4 py-6 mx-auto space-y-5 max-w-7xl sm:px-6"
        x-data="{
            search: '',
            kind: 'all',
            matches(title, division, itemKind) {
                if (this.kind !== 'all' && this.kind !== itemKind) return false;
                const q = this.search.trim().toLowerCase();
                if (!q) return true;
                return title.includes(q) || division.includes(q);
            }
        }"
    >
        @include('e-learning.components.ui-shell')

        @if (session('success'))
            <div class="p-4 text-sm font-medium border rounded-xl border-emerald-200 bg-emerald-50 text-[#0B6B2E]" role="status">
                {{ session('success') }}
            </div>
        @endif

        {{-- Controls Bar: Server Status Tabs + Alpine Category Pills + Instant Search --}}
        <section class="p-4 space-y-3 el-card sm:p-5">
            <div class="flex flex-col gap-3 lg:flex-row lg:items-center lg:justify-between">
                <div class="flex flex-wrap gap-2">
                    @foreach ([
                        '' => 'Semua',
                        'active' => 'Belum Selesai',
                        'passed' => 'Selesai (Lulus)',
                        'overdue' => 'Terlambat',
                    ] as $key => $label)
                        <a
                            href="{{ route('e-learning-karyawan.learn.index', $key !== '' ? ['status' => $key] : []) }}"
                            class="px-3.5 py-2 text-xs font-semibold border rounded-xl min-h-[40px] inline-flex items-center transition {{ $activeStatus === $key ? 'bg-[#0B6B2E] text-white border-[#0B6B2E]' : 'bg-white text-slate-700 border-slate-200 hover:bg-slate-50' }}"
                        >
                            {{ $label }}
                        </a>
                    @endforeach
                </div>

                <div class="flex flex-col gap-2 sm:flex-row sm:items-center">
                    <div class="inline-flex p-1 border rounded-xl border-slate-200 bg-slate-50">
                        <button
                            type="button"
                            @click="kind = 'all'"
                            :class="kind === 'all' ? 'bg-white text-slate-900 shadow-sm' : 'text-slate-600 hover:text-slate-900'"
                            class="px-3 py-1.5 text-xs font-semibold rounded-lg transition"
                        >
                            Semua Tipe
                        </button>
                        <button
                            type="button"
                            @click="kind = 'course'"
                            :class="kind === 'course' ? 'bg-white text-[#0B6B2E] shadow-sm' : 'text-slate-600 hover:text-slate-900'"
                            class="px-3 py-1.5 text-xs font-semibold rounded-lg transition"
                        >
                            Event Besar
                        </button>
                        <button
                            type="button"
                            @click="kind = 'module'"
                            :class="kind === 'module' ? 'bg-white text-[#0D9488] shadow-sm' : 'text-slate-600 hover:text-slate-900'"
                            class="px-3 py-1.5 text-xs font-semibold rounded-lg transition"
                        >
                            Modul Satuan
                        </button>
                    </div>

                    <div class="relative min-w-[230px]">
                        <svg class="w-4 h-4 text-slate-400 pointer-events-none absolute left-3 top-1/2 -translate-y-1/2" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="m21 21-4.35-4.35m0 0A7.5 7.5 0 1 0 6.04 6.04a7.5 7.5 0 0 0 10.61 10.61z"/>
                        </svg>
                        <input
                            type="search"
                            x-model.debounce.150ms="search"
                            placeholder="Cari judul materi atau divisi..."
                            class="w-full pl-9 pr-3 el-input !min-h-[40px]"
                            aria-label="Cari materi pembelajaran"
                        >
                    </div>
                </div>
            </div>
        </section>

        @if ($assignments->isEmpty())
            <div class="p-10 text-center el-card">
                <p class="text-base font-semibold text-slate-800">Belum ada materi yang ditugaskan</p>
                <p class="mt-1 text-sm text-slate-500">Penugasan modul maupun Event Besar untuk Anda akan tampil di sini.</p>
            </div>
        @else
            <div class="grid grid-cols-1 gap-4 md:grid-cols-2 lg:grid-cols-3">
                @foreach ($assignments as $assignment)
                    @php
                        $isCourse = $assignment->assignable_type === \App\Models\ELearning\ELearningCourse::class;
                        $assignable = $assignment->assignable;
                        $branchTz = $timezoneResolver->resolveForAssignment($assignment);
                        $tzShort = $timezoneResolver->shortLabel($branchTz);
                        $nowInBranch = now()->setTimezone($branchTz);

                        $isExhausted = $assignment->status === 'failed';
                        $isExpired = $assignment->status !== 'passed' && $assignment->is_overdue;
                        $isLocked = $isExhausted || $isExpired;
                        $assignerName = $assignment->assigned_by_name_snapshot ?: 'Supervisor';

                        $isDueSoon = ! $isExpired
                            && $assignment->status !== 'passed'
                            && $assignment->due_date !== null
                            && $assignment->due_date->copy()->setTimezone($branchTz)->between($nowInBranch, $nowInBranch->copy()->addHours(48));

                        $priorityBorderClass = match (true) {
                            $isExhausted || $isExpired => 'border-l-4 border-l-rose-600',
                            $isDueSoon || $assignment->status === 'remedial' => 'border-l-4 border-l-amber-500',
                            $assignment->status === 'passed' => 'border-l-4 border-l-[#0B6B2E]',
                            $assignment->status === 'in_progress' || $assignment->status === 'post_test_pending' => 'border-l-4 border-l-[#0D9488]',
                            default => '',
                        };

                        if ($isCourse) {
                            $passedMods = $assignment->children->where('status', 'passed')->count();
                            $totalMods = $assignment->children->count();
                            $progressPct = $totalMods > 0 ? (int) round(($passedMods / $totalMods) * 100) : 0;
                            $typeLabel = 'Event Besar';
                            $typeClass = 'border-emerald-200 bg-emerald-50 text-[#0B6B2E]';
                            $eyebrow = 'PROGRAM TERPADU • LINTAS DIVISI';
                            $targetRoute = route('e-learning-karyawan.learn.course', $assignment);
                            $ctaLabel = $assignment->status === 'passed' ? 'Lihat Event' : 'Buka Event Besar';
                        } else {
                            $typeMap = [
                                'youtube' => ['YouTube', 'border-rose-200 bg-rose-50 text-rose-700'],
                                'pdf' => ['PDF', 'border-sky-200 bg-sky-50 text-sky-700'],
                                'canva' => ['Canva', 'border-indigo-200 bg-indigo-50 text-indigo-700'],
                                'zoom' => ['Zoom', 'border-blue-200 bg-blue-50 text-blue-700'],
                                'assessment_only' => ['Tugas Tanpa Materi', 'border-amber-200 bg-amber-50 text-amber-800'],
                            ];
                            [$typeLabel, $typeClass] = $typeMap[$assignable?->content_type ?? ''] ?? ['Modul', 'border-slate-200 bg-slate-100 text-slate-700'];
                            $eyebrow = 'MODUL SATUAN';
                            $targetRoute = route('e-learning-karyawan.learn.module', $assignment);
                            $ctaLabel = match ($assignment->status) {
                                'assigned' => 'Mulai Belajar',
                                'pre_test_pending' => 'Kerjakan Pre-Test',
                                'in_progress' => 'Lanjutkan Belajar',
                                'post_test_pending', 'remedial' => 'Kerjakan Post-Test',
                                'passed', 'waiting_essay_review' => 'Lihat Detail',
                                default => 'Buka Materi',
                            };
                            $progressPct = match ($assignment->status) {
                                'passed' => 100,
                                'waiting_essay_review' => 85,
                                'post_test_pending', 'remedial' => 65,
                                'in_progress' => 35,
                                'pre_test_pending' => 15,
                                default => 0,
                            };
                        }

                        $titleSearch = mb_strtolower((string) ($assignable?->title ?? 'Materi E-Learning'));
                        $divisionSearch = mb_strtolower((string) ($assignable?->division?->name ?? ''));
                        $itemKind = $isCourse ? 'course' : 'module';
                    @endphp

                    <article
                        x-show="matches(@js($titleSearch), @js($divisionSearch), @js($itemKind))"
                        x-transition.opacity.duration.150ms
                        class="flex flex-col justify-between p-5 el-card el-hover-lift {{ $priorityBorderClass }}"
                    >
                        <div>
                            <div class="flex items-center justify-between gap-2">
                                <span class="text-[11px] font-bold tracking-wider uppercase {{ $isCourse ? 'text-[#0B6B2E]' : 'text-[#0D9488]' }}">
                                    {{ $eyebrow }}
                                </span>
                                @if ($isExpired)
                                    <span class="px-2 py-0.5 text-[11px] font-semibold border rounded-md border-rose-200 bg-rose-50 text-rose-700">
                                        Terlambat
                                    </span>
                                @elseif ($isDueSoon)
                                    <span class="px-2 py-0.5 text-[11px] font-semibold border rounded-md border-amber-200 bg-amber-50 text-amber-800">
                                        Segera Berakhir
                                    </span>
                                @endif
                            </div>

                            <div class="flex flex-wrap items-center gap-1.5 mt-2.5">
                                <span class="px-2.5 py-1 text-xs font-semibold border rounded-lg {{ $typeClass }}">
                                    {{ $typeLabel }}
                                </span>
                                @include('e-learning.components.status-badge', ['status' => $assignment->status])
                                @if (!$isCourse && $assignment->assignment_sequence > 1)
                                    <span class="px-2.5 py-1 text-xs font-semibold border rounded-lg border-amber-200 bg-amber-50 text-amber-800 tabular-nums">
                                        Penugasan #{{ $assignment->assignment_sequence }} — Ulang
                                    </span>
                                @endif
                            </div>

                            <h2 class="mt-3 text-base font-bold leading-snug text-slate-900">
                                @if ($isLocked && !$isCourse)
                                    <span class="text-slate-800">{{ $assignable?->title ?? 'Materi E-Learning' }}</span>
                                @else
                                    <a href="{{ $targetRoute }}" class="transition hover:text-[#0B6B2E]">
                                        {{ $assignable?->title ?? 'Materi E-Learning' }}
                                    </a>
                                @endif
                            </h2>

                            @if (!$isCourse && $assignable?->division?->name)
                                <p class="mt-1 text-xs font-medium text-slate-500">
                                    Divisi {{ $assignable->division->name }} &bull; <span class="tabular-nums">v{{ $assignment->module_version }}</span>
                                </p>
                            @elseif ($isCourse)
                                <p class="mt-1 text-xs font-medium text-slate-600 tabular-nums">
                                    {{ $passedMods }} / {{ $totalMods }} modul selesai ({{ $progressPct }}%)
                                </p>
                            @endif

                            {{-- Progress Bar for Course or In-Progress / Remedial Modules --}}
                            @if ($isCourse || in_array($assignment->status, ['in_progress', 'post_test_pending', 'remedial', 'waiting_essay_review'], true))
                                <div class="mt-3">
                                    <div class="w-full h-1.5 overflow-hidden rounded-full bg-slate-100">
                                        <div
                                            class="h-full transition-all duration-300 rounded-full {{ $assignment->status === 'remedial' ? 'bg-amber-500' : ($assignment->status === 'passed' ? 'bg-[#0B6B2E]' : 'bg-[#0D9488]') }}"
                                            style="width: {{ $progressPct }}%"
                                        ></div>
                                    </div>
                                </div>
                            @endif

                            <dl class="grid grid-cols-2 gap-3 pt-3 mt-4 text-xs border-t border-slate-100 tabular-nums">
                                <div>
                                    <dt class="text-slate-500">Tenggat</dt>
                                    <dd class="mt-0.5 font-semibold {{ $isExpired ? 'text-rose-700' : 'text-slate-800' }}">
                                        @if ($assignment->due_date)
                                            {{ $assignment->due_date->copy()->setTimezone($branchTz)->format('d/m/Y H:i') }}
                                            <span class="block text-[11px] font-normal text-slate-500">{{ $tzShort }} ({{ $branchTz }})</span>
                                        @else
                                            Tanpa Batas
                                        @endif
                                    </dd>
                                </div>
                                <div>
                                    <dt class="text-slate-500">Nilai Akhir</dt>
                                    <dd class="mt-0.5 font-semibold text-slate-800">
                                        {{ $assignment->final_score !== null ? number_format($assignment->final_score, 1).'%' : '-' }}
                                    </dd>
                                </div>
                            </dl>
                        </div>

                        <div class="pt-4 mt-4 space-y-2 border-t border-slate-100">
                            @if ($isLocked)
                                <button
                                    type="button"
                                    disabled
                                    class="w-full el-btn border border-slate-200 bg-slate-100 text-slate-500 cursor-not-allowed"
                                >
                                    {{ $isExhausted ? 'Kuota Percobaan Habis' : 'Tenggat Berakhir' }}
                                </button>
                                <p class="text-[11px] leading-4 text-rose-700">
                                    Hubungi <strong>{{ $assignerName }}</strong> atau HR untuk {{ $isExhausted ? 'meminta tambahan percobaan' : 'perpanjangan / penugasan ulang' }}.
                                </p>
                            @else
                                <a
                                    href="{{ $targetRoute }}"
                                    class="w-full el-btn {{ $assignment->status === 'passed' ? 'el-btn-secondary' : 'el-btn-primary' }}"
                                >
                                    {{ $ctaLabel }}
                                </a>
                            @endif
                        </div>
                    </article>
                @endforeach
            </div>

            <div class="pt-2">
                {{ $assignments->links() }}
            </div>
        @endif
    </div>
</x-app-layout>
