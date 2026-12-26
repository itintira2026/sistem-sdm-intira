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

        $buildCardMeta = function ($assignment) use ($timezoneResolver): array {
            $isCourse = $assignment->assignable_type === \App\Models\ELearning\ELearningCourse::class;
            $assignable = $assignment->assignable;
            $branchTz = $timezoneResolver->resolveForAssignment($assignment);
            $tzShort = $timezoneResolver->shortLabel($branchTz);
            $nowInBranch = now()->setTimezone($branchTz);

            $isPassed = $assignment->status === 'passed';
            $isExcused = $assignment->status === 'excused';
            $isExhausted = $assignment->status === 'failed';
            $isExpired = ! $isPassed && ! $isExcused && $assignment->is_overdue;
            $isLocked = $isExhausted || $isExpired || $isExcused;
            $isUnderReview = $assignment->status === 'waiting_essay_review';
            $assignerName = $assignment->assigned_by_name_snapshot ?: 'Supervisor';

            $dueInBranch = $assignment->due_date?->copy()->setTimezone($branchTz);
            $isDueSoon = ! $isExpired
                && ! $isPassed
                && ! $isExcused
                && $dueInBranch !== null
                && $dueInBranch->between($nowInBranch, $nowInBranch->copy()->addHours(48));

            // Single clear primary status badge (never render duplicate status/overdue pills)
            if ($isPassed) {
                $primaryStatusKey = 'passed';
                $primaryStatusLabel = 'Lulus';
            } elseif ($isExcused) {
                $primaryStatusKey = 'excused';
                $primaryStatusLabel = 'Dikecualikan — Kendala Materi';
            } elseif ($isExhausted) {
                $primaryStatusKey = 'failed';
                $primaryStatusLabel = 'Kuota Habis';
            } elseif ($isExpired) {
                $primaryStatusKey = 'failed';
                $primaryStatusLabel = 'Terlambat';
            } elseif ($isUnderReview) {
                $primaryStatusKey = 'waiting_essay_review';
                $primaryStatusLabel = 'Menunggu Koreksi (Under Review)';
            } elseif ($assignment->status === 'remedial') {
                $primaryStatusKey = 'remedial';
                $primaryStatusLabel = 'Remedial';
            } else {
                $primaryStatusKey = 'in_progress';
                $primaryStatusLabel = 'Sedang Berjalan';
            }

            // Human-readable branch-timezone countdown cue
            if ($dueInBranch === null) {
                $countdownCue = 'Tanpa batas waktu';
            } elseif ($isPassed) {
                $countdownCue = 'Selesai';
            } elseif ($isExcused) {
                $countdownCue = 'Dikecualikan';
            } elseif ($isExpired) {
                $countdownCue = 'Melewati tenggat '.$dueInBranch->format('d/m/Y H:i').' '.$tzShort;
            } elseif ($dueInBranch->isSameDay($nowInBranch)) {
                $countdownCue = 'Berakhir hari ini pukul '.$dueInBranch->format('H:i').' '.$tzShort;
            } elseif ($dueInBranch->isSameDay($nowInBranch->copy()->addDay())) {
                $countdownCue = 'Berakhir besok pukul '.$dueInBranch->format('H:i').' '.$tzShort;
            } else {
                $daysLeft = max(1, (int) $nowInBranch->copy()->startOfDay()->diffInDays($dueInBranch->copy()->startOfDay()));
                $countdownCue = 'Sisa '.$daysLeft.' hari lagi ('.$dueInBranch->format('d/m/Y H:i').' '.$tzShort.')';
            }

            if ($isCourse) {
                $passedMods = $assignment->children->where('status', 'passed')->count();
                $totalMods = $assignment->children->count();
                $progressPct = $totalMods > 0 ? (int) round(($passedMods / $totalMods) * 100) : ($isPassed ? 100 : 0);
                $typeLabel = 'Event Besar';
                $typeClass = 'border-emerald-200 bg-emerald-50 text-[#0B6B2E]';
                $eyebrow = 'PROGRAM TERPADU • LINTAS DIVISI';
                $targetRoute = route('e-learning-karyawan.learn.course', $assignment);
                $ctaLabel = $isPassed ? 'Lihat Event' : 'Buka Event Besar';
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
                $passedMods = 0;
                $totalMods = 0;
            }

            $latestSubmittedAttempt = $assignment->relationLoaded('attempts')
                ? $assignment->attempts->first()
                : null;

            return [
                'isCourse' => $isCourse,
                'assignable' => $assignable,
                'branchTz' => $branchTz,
                'tzShort' => $tzShort,
                'dueInBranch' => $dueInBranch,
                'isPassed' => $isPassed,
                'isExcused' => $isExcused,
                'isExhausted' => $isExhausted,
                'isExpired' => $isExpired,
                'isLocked' => $isLocked,
                'isUnderReview' => $isUnderReview,
                'isDueSoon' => $isDueSoon,
                'assignerName' => $assignerName,
                'primaryStatusKey' => $primaryStatusKey,
                'primaryStatusLabel' => $primaryStatusLabel,
                'countdownCue' => $countdownCue,
                'passedMods' => $passedMods,
                'totalMods' => $totalMods,
                'progressPct' => $progressPct,
                'typeLabel' => $typeLabel,
                'typeClass' => $typeClass,
                'eyebrow' => $eyebrow,
                'targetRoute' => $targetRoute,
                'ctaLabel' => $ctaLabel,
                'latestSubmittedAttempt' => $latestSubmittedAttempt,
                'titleSearch' => mb_strtolower((string) ($assignable?->title ?? 'Materi E-Learning')),
                'divisionSearch' => mb_strtolower((string) ($assignable?->division?->name ?? '')),
                'itemKind' => $isCourse ? 'course' : 'module',
            ];
        };

        $stickyMeta = $stickyActiveTask ? $buildCardMeta($stickyActiveTask) : null;
    @endphp

    <div
        class="px-4 py-6 mx-auto space-y-6 max-w-7xl sm:px-6 {{ $stickyMeta ? 'pb-24 md:pb-6' : '' }}"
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
            {{-- ================================================================= --}}
            {{-- ZONE 1: Sorotan Tugas Aktif & Terbaru (Full-Width Highlight Grid) --}}
            {{-- ================================================================= --}}
            @if ($zoneActive->isNotEmpty())
                <section class="space-y-3" aria-labelledby="zone-active-heading">
                    <div class="flex items-center justify-between">
                        <div>
                            <h2 id="zone-active-heading" class="text-sm font-bold tracking-wide uppercase text-[#0B6B2E]">
                                Sorotan Tugas Aktif &amp; Terbaru
                            </h2>
                            <p class="text-xs text-slate-500">Prioritas tugas yang sedang berjalan atau perlu segera diselesaikan.</p>
                        </div>
                        <span class="px-2.5 py-1 text-xs font-bold rounded-full bg-emerald-50 text-[#0B6B2E] border border-emerald-200 tabular-nums">
                            {{ $zoneActive->count() }} Aktif
                        </span>
                    </div>

                    <div class="grid grid-cols-1 gap-4 xl:grid-cols-4">
                        @foreach ($zoneActive as $assignment)
                            @php
                                $m = $buildCardMeta($assignment);
                                $borderAccent = ($m['isDueSoon'] || $assignment->status === 'remedial')
                                    ? 'border-l-4 border-l-amber-500'
                                    : 'border-l-4 border-l-[#0B6B2E]';
                            @endphp
                            <article
                                x-show="matches(@js($m['titleSearch']), @js($m['divisionSearch']), @js($m['itemKind']))"
                                x-transition.opacity.duration.150ms
                                class="col-span-full p-5 el-card el-hover-lift {{ $borderAccent }}"
                            >
                                <div class="flex flex-col gap-4 lg:flex-row lg:items-center lg:justify-between">
                                    <div class="flex-1 min-w-0 space-y-2.5">
                                        <div class="flex flex-wrap items-center gap-2">
                                            <span class="text-[11px] font-bold tracking-wider uppercase {{ $m['isCourse'] ? 'text-[#0B6B2E]' : 'text-[#0D9488]' }}">
                                                {{ $m['eyebrow'] }}
                                            </span>
                                            <span class="px-2 py-0.5 text-[11px] font-semibold border rounded-md {{ $m['typeClass'] }}">
                                                {{ $m['typeLabel'] }}
                                            </span>
                                            @include('e-learning.components.status-badge', [
                                                'status' => $m['primaryStatusKey'],
                                                'label' => $m['primaryStatusLabel'],
                                                'size' => 'xs',
                                            ])
                                            @if (!$m['isCourse'] && $assignment->is_replacement)
                                                <span class="px-2 py-0.5 text-[11px] font-semibold border rounded-md border-sky-200 bg-sky-50 text-sky-800">
                                                    Pengganti Materi
                                                </span>
                                            @elseif (!$m['isCourse'] && $assignment->assignment_sequence > 1)
                                                <span class="px-2 py-0.5 text-[11px] font-semibold border rounded-md border-amber-200 bg-amber-50 text-amber-800 tabular-nums">
                                                    Penugasan #{{ $assignment->assignment_sequence }} — Ulang
                                                </span>
                                            @endif
                                        </div>

                                        <div>
                                            <h3 class="text-base font-bold leading-snug text-slate-900 sm:text-lg">
                                                <a href="{{ $m['targetRoute'] }}" class="transition hover:text-[#0B6B2E]">
                                                    {{ $m['assignable']?->title ?? 'Materi E-Learning' }}
                                                </a>
                                            </h3>
                                            <p class="mt-0.5 text-xs text-slate-600 tabular-nums">
                                                @if (!$m['isCourse'] && $m['assignable']?->division?->name)
                                                    Divisi {{ $m['assignable']->division->name }} &bull; v{{ $assignment->module_version_label }} &bull;
                                                @elseif ($m['isCourse'])
                                                    {{ $m['passedMods'] }} / {{ $m['totalMods'] }} modul selesai ({{ $m['progressPct'] }}%) &bull;
                                                @endif
                                                <span class="font-semibold {{ $m['isDueSoon'] ? 'text-amber-700' : 'text-slate-700' }}">
                                                    {{ $m['countdownCue'] }}
                                                </span>
                                            </p>
                                        </div>

                                        <div class="max-w-xl space-y-1">
                                            <div class="flex items-center justify-between text-[11px] font-semibold text-slate-500 tabular-nums">
                                                <span>Progres Belajar</span>
                                                <span>{{ $m['progressPct'] }}%</span>
                                            </div>
                                            <div class="w-full h-2 overflow-hidden rounded-full bg-slate-100">
                                                <div
                                                    class="h-full transition-all duration-300 rounded-full {{ $assignment->status === 'remedial' ? 'bg-amber-500' : 'bg-[#0B6B2E]' }}"
                                                    style="width: {{ $m['progressPct'] }}%"
                                                ></div>
                                            </div>
                                        </div>
                                    </div>

                                    <div class="flex flex-col gap-2 pt-2 border-t border-slate-100 lg:pt-0 lg:border-t-0 lg:items-end shrink-0">
                                        <a
                                            href="{{ $m['targetRoute'] }}"
                                            class="w-full lg:w-auto min-h-[44px] el-btn el-btn-primary !px-6"
                                        >
                                            {{ $m['ctaLabel'] }}
                                        </a>
                                        @if ($assignment->due_date)
                                            <span class="text-[11px] text-slate-500 tabular-nums text-center lg:text-right">
                                                Tenggat: {{ $m['dueInBranch']->format('d/m/Y H:i') }} ({{ $m['branchTz'] }})
                                            </span>
                                        @endif
                                    </div>
                                </div>
                            </article>
                        @endforeach
                    </div>
                </section>
            @endif

            {{-- ================================================================= --}}
            {{-- ZONE 2: Menunggu Koreksi (Under Review)                           --}}
            {{-- ================================================================= --}}
            @if ($zoneUnderReview->isNotEmpty())
                <section class="space-y-3" aria-labelledby="zone-review-heading">
                    <div class="flex items-center justify-between">
                        <div>
                            <h2 id="zone-review-heading" class="text-sm font-bold tracking-wide uppercase text-amber-800">
                                Menunggu Koreksi (Under Review)
                            </h2>
                            <p class="text-xs text-slate-500">Jawaban esai atau berkas Anda sedang dalam pemeriksaan supervisor.</p>
                        </div>
                        <span class="px-2.5 py-1 text-xs font-bold border rounded-full border-amber-200 bg-amber-50 text-amber-800 tabular-nums">
                            {{ $zoneUnderReview->count() }} Menunggu
                        </span>
                    </div>

                    <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
                        @foreach ($zoneUnderReview as $assignment)
                            @php
                                $m = $buildCardMeta($assignment);
                                $submittedAt = $m['latestSubmittedAttempt']?->submitted_at ?? $assignment->updated_at;
                            @endphp
                            <article
                                x-show="matches(@js($m['titleSearch']), @js($m['divisionSearch']), @js($m['itemKind']))"
                                x-transition.opacity.duration.150ms
                                class="flex flex-col justify-between p-5 space-y-4 el-card border-l-4 border-l-amber-500"
                            >
                                <div class="space-y-2.5">
                                    <div class="flex flex-wrap items-center justify-between gap-2">
                                        <span class="px-2 py-0.5 text-[11px] font-semibold border rounded-md {{ $m['typeClass'] }}">
                                            {{ $m['typeLabel'] }}
                                        </span>
                                        @include('e-learning.components.status-badge', [
                                            'status' => $m['primaryStatusKey'],
                                            'label' => $m['primaryStatusLabel'],
                                            'size' => 'xs',
                                        ])
                                    </div>

                                    <h3 class="text-base font-bold text-slate-900">
                                        <a href="{{ $m['targetRoute'] }}" class="transition hover:text-[#0B6B2E]">
                                            {{ $m['assignable']?->title ?? 'Materi E-Learning' }}
                                        </a>
                                    </h3>

                                    <dl class="grid grid-cols-2 gap-3 pt-3 text-xs border-t border-slate-100 tabular-nums">
                                        <div>
                                            <dt class="text-slate-500">Skor PG Sementara</dt>
                                            <dd class="mt-0.5 font-semibold text-slate-900">
                                                {{ $assignment->pg_score !== null ? number_format($assignment->pg_score, 1).'%' : '—' }}
                                            </dd>
                                        </div>
                                        <div>
                                            <dt class="text-slate-500">Dikumpulkan</dt>
                                            <dd class="mt-0.5 font-semibold text-slate-800">
                                                {{ $submittedAt ? $submittedAt->copy()->setTimezone($m['branchTz'])->format('d/m/Y H:i').' '.$m['tzShort'] : '—' }}
                                            </dd>
                                        </div>
                                    </dl>
                                </div>

                                <div class="flex flex-col gap-2 pt-3 border-t border-slate-100 sm:flex-row">
                                    @if ($m['latestSubmittedAttempt'])
                                        <a
                                            href="{{ route('e-learning-karyawan.learn.attempt-review', $m['latestSubmittedAttempt']) }}"
                                            class="flex-1 min-h-[44px] el-btn el-btn-primary"
                                        >
                                            Lihat Jawaban Saya
                                        </a>
                                    @endif
                                    <a
                                        href="{{ $m['targetRoute'] }}"
                                        class="flex-1 min-h-[44px] el-btn el-btn-secondary"
                                    >
                                        Lihat Detail
                                    </a>
                                </div>
                            </article>
                        @endforeach
                    </div>
                </section>
            @endif

            {{-- ================================================================= --}}
            {{-- ZONE 3: Arsip Selesai (Lulus) & Berakhir (4-Col Desktop Grid)     --}}
            {{-- ================================================================= --}}
            @if ($zoneArchive->isNotEmpty())
                <section class="space-y-3" aria-labelledby="zone-archive-heading">
                    <div class="flex items-center justify-between">
                        <div>
                            <h2 id="zone-archive-heading" class="text-sm font-bold tracking-wide uppercase text-slate-600">
                                Arsip Selesai (Lulus) &amp; Berakhir
                            </h2>
                            <p class="text-xs text-slate-500">Riwayat modul/event yang telah lulus atau melewati batas pengerjaan.</p>
                        </div>
                        <span class="px-2.5 py-1 text-xs font-semibold border rounded-full border-slate-200 bg-white text-slate-600 tabular-nums">
                            {{ $zoneArchive->count() }} Arsip
                        </span>
                    </div>

                    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4">
                        @foreach ($zoneArchive as $assignment)
                            @php
                                $m = $buildCardMeta($assignment);
                                $archiveBorder = $m['isPassed']
                                    ? 'border-l-4 border-l-[#0B6B2E]'
                                    : ($m['isExcused'] ? 'border-l-4 border-l-amber-500' : 'border-l-4 border-l-rose-600');
                            @endphp
                            <article
                                x-show="matches(@js($m['titleSearch']), @js($m['divisionSearch']), @js($m['itemKind']))"
                                x-transition.opacity.duration.150ms
                                class="flex flex-col justify-between p-4 space-y-3 el-card el-hover-lift {{ $archiveBorder }}"
                            >
                                <div class="space-y-2">
                                    <div class="flex flex-wrap items-center justify-between gap-1.5">
                                        <span class="px-2 py-0.5 text-[11px] font-semibold border rounded-md {{ $m['typeClass'] }}">
                                            {{ $m['typeLabel'] }}
                                        </span>
                                        @include('e-learning.components.status-badge', [
                                            'status' => $m['primaryStatusKey'],
                                            'label' => $m['primaryStatusLabel'],
                                            'size' => 'xs',
                                        ])
                                    </div>

                                    <h3 class="text-sm font-bold leading-snug text-slate-900 line-clamp-2">
                                        @if ($m['isLocked'] && !$m['isCourse'])
                                            <span>{{ $m['assignable']?->title ?? 'Materi E-Learning' }}</span>
                                        @else
                                            <a href="{{ $m['targetRoute'] }}" class="transition hover:text-[#0B6B2E]">
                                                {{ $m['assignable']?->title ?? 'Materi E-Learning' }}
                                            </a>
                                        @endif
                                    </h3>

                                    <dl class="grid grid-cols-2 gap-2 pt-2 text-xs border-t border-slate-100 tabular-nums">
                                        <div>
                                            <dt class="text-slate-500">Tenggat</dt>
                                            <dd class="mt-0.5 font-semibold {{ $m['isExpired'] ? 'text-rose-700' : 'text-slate-700' }}">
                                                @if ($m['dueInBranch'])
                                                    {{ $m['dueInBranch']->format('d/m/Y H:i') }}
                                                    <span class="block text-[10px] font-normal text-slate-500">{{ $m['tzShort'] }} ({{ $m['branchTz'] }})</span>
                                                @else
                                                    Tanpa Batas
                                                @endif
                                            </dd>
                                        </div>
                                        <div>
                                            <dt class="text-slate-500">Nilai Akhir</dt>
                                            <dd class="mt-0.5 font-semibold {{ $m['isPassed'] ? 'text-[#0B6B2E]' : 'text-slate-800' }}">
                                                {{ $assignment->final_score !== null ? number_format($assignment->final_score, 1).'%' : '—' }}
                                            </dd>
                                        </div>
                                    </dl>
                                    @if ($m['isExcused'] && $assignment->excused_reason)
                                        <p class="p-2 text-[11px] rounded-lg border border-amber-200 bg-amber-50/80 text-amber-900">
                                            {{ $assignment->excused_reason }}
                                        </p>
                                    @endif
                                </div>

                                <div class="pt-3 space-y-2 border-t border-slate-100">
                                    @if ($m['isLocked'])
                                        <button
                                            type="button"
                                            disabled
                                            class="w-full min-h-[44px] el-btn border border-slate-200 bg-slate-100 text-slate-500 cursor-not-allowed !text-xs"
                                        >
                                            {{ $m['isExhausted'] ? 'Kuota Percobaan Habis' : 'Tenggat Berakhir' }}
                                        </button>
                                        <p class="text-[11px] leading-4 text-rose-700">
                                            Hubungi <strong>{{ $m['assignerName'] }}</strong> atau HR untuk {{ $m['isExhausted'] ? 'meminta tambahan percobaan' : 'perpanjangan / penugasan ulang' }}.
                                        </p>
                                    @else
                                        <a
                                            href="{{ $m['targetRoute'] }}"
                                            class="w-full min-h-[44px] el-btn el-btn-secondary !text-xs"
                                        >
                                            {{ $m['ctaLabel'] }}
                                        </a>
                                    @endif
                                </div>
                            </article>
                        @endforeach
                    </div>
                </section>
            @endif

            <div class="pt-2">
                {{ $assignments->links() }}
            </div>
        @endif
    </div>

    {{-- Mobile Sticky Thumb-Zone Quick-Action Bar --}}
    @if ($stickyMeta)
        <div
            id="mobile-sticky-thumb-bar"
            class="fixed inset-x-0 bottom-0 z-40 px-4 py-3 border-t shadow-lg md:hidden border-slate-200 bg-white/95 backdrop-blur-md"
        >
            <div class="flex items-center justify-between gap-3 mx-auto max-w-7xl">
                <div class="min-w-0">
                    <p class="text-[10px] font-bold tracking-wider uppercase text-[#0B6B2E]">Tugas Aktif</p>
                    <p class="text-sm font-bold truncate text-slate-900">
                        {{ $stickyMeta['assignable']?->title ?? 'Materi E-Learning' }}
                    </p>
                </div>
                <a
                    href="{{ $stickyMeta['targetRoute'] }}"
                    class="el-btn el-btn-primary min-h-[44px] !px-5 shrink-0"
                >
                    Lanjutkan
                </a>
            </div>
        </div>
    @endif
</x-app-layout>
