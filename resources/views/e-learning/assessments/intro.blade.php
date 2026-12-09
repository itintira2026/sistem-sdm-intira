<x-app-layout>
    <x-slot name="visualTheme">elearning</x-slot>
    <x-slot name="pageClass">elearning-ui</x-slot>

    @php
        $isPostTest = $type === 'post_test';
        $baseMaxAttempts = $isPostTest ? (int) ($assessment->max_attempts ?? 0) : 1;
        $extraAttempts = $isPostTest ? (int) ($assignment->reset_count ?? 0) : 0;
        $effectiveMaxAttempts = $isPostTest ? $assignment->effectiveMaxAttempts($assessment) : 1;
        $attemptUsed = $isPostTest ? (int) ($assignment->attempt_count ?? 0) : ($latestAttempt ? 1 : 0);

        $hasSubmittedAttempt = $isPostTest
            ? ($attemptUsed > 0 && (
                $assignment->pg_score !== null
                || $assignment->essay_score !== null
                || $assignment->final_score !== null
            ))
            : ($latestAttempt !== null && $latestAttempt->status !== 'in_progress');

        $pgScore = $isPostTest
            ? ($hasSubmittedAttempt ? $assignment->pg_score : null)
            : ($hasSubmittedAttempt ? $latestAttempt?->pg_score : null);
        $essayScore = $isPostTest && $hasSubmittedAttempt
            ? $assignment->essay_score
            : null;
        $finalScore = $isPostTest
            ? ($hasSubmittedAttempt ? $assignment->final_score : null)
            : ($hasSubmittedAttempt ? $latestAttempt?->total_score : null);

        $assignerName = $assignment->assigned_by_name_snapshot ?: ($assignment->assignedBy?->name ?? 'Supervisor');
        $isExhausted = $assignment->status === 'failed'
            || ($isPostTest && $effectiveMaxAttempts > 0 && $attemptUsed >= $effectiveMaxAttempts && (! $latestAttempt || $latestAttempt->status !== 'in_progress'));
        $isExpired = $assignment->status !== 'passed' && $assignment->is_overdue;
        $isLocked = $isExhausted || $isExpired;
    @endphp

    <x-slot name="header">
        <div class="w-full max-w-4xl px-4 mx-auto sm:px-6">
            <p class="text-xs font-bold tracking-wider uppercase text-[#0D9488]">{{ $type === 'pre_test' ? 'Pre-Test • Baseline' : 'Post-Test • Evaluasi Akhir' }}</p>
            <h1 class="mt-0.5 text-xl font-bold tracking-tight text-slate-900 sm:text-2xl">{{ $assignment->assignable->title }}</h1>
        </div>
    </x-slot>

    <main class="max-w-4xl px-4 py-6 mx-auto space-y-5 sm:px-6">
        @include('e-learning.components.ui-shell')

        @if (session('success'))
            <div class="p-4 text-sm font-medium border rounded-xl border-emerald-200 bg-emerald-50 text-[#0B6B2E]" role="status">{{ session('success') }}</div>
        @endif
        @if ($errors->any())
            <div class="p-4 text-sm border rounded-xl border-rose-200 bg-rose-50 text-rose-800" role="alert">{{ $errors->first() }}</div>
        @endif

        {{-- Score & Additive Quota Summary Card --}}
        <section class="p-5 space-y-4 el-card sm:p-6">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <div>
                    <h2 class="text-sm font-bold tracking-wide uppercase text-slate-500">Ringkasan Nilai &amp; Kuota Percobaan</h2>
                    <p class="mt-0.5 text-sm font-semibold text-slate-900 tabular-nums">
                        @if ($isPostTest && $effectiveMaxAttempts === 0)
                            Percobaan ke-{{ $attemptUsed }} (Tanpa Batas)
                        @else
                            Percobaan ke-{{ $attemptUsed }} dari Maks. {{ $effectiveMaxAttempts }}
                        @endif
                    </p>
                </div>
                <div class="flex flex-wrap items-center gap-2">
                    @include('e-learning.components.status-badge', ['status' => $assignment->status])
                    @if ($isPostTest && $extraAttempts > 0 && $baseMaxAttempts > 0)
                        <span class="px-2.5 py-1 text-xs font-semibold border rounded-lg border-emerald-200 bg-emerald-50 text-[#0B6B2E] tabular-nums">
                            ({{ $baseMaxAttempts }} Standar + {{ $extraAttempts }} Tambahan)
                        </span>
                    @endif
                </div>
            </div>

            <dl class="grid grid-cols-2 gap-3 p-4 border rounded-xl sm:grid-cols-4 border-slate-200/80 bg-slate-50 tabular-nums">
                <div>
                    <dt class="text-xs font-medium text-slate-500">Skor PG</dt>
                    <dd class="mt-1 text-base font-bold text-slate-900">{{ $pgScore !== null ? number_format((float) $pgScore, 1).'%' : '—' }}</dd>
                </div>
                <div>
                    <dt class="text-xs font-medium text-slate-500">Skor Esai / Berkas</dt>
                    <dd class="mt-1 text-base font-bold text-slate-900">{{ $essayScore !== null ? number_format((float) $essayScore, 1).'%' : '—' }}</dd>
                </div>
                <div>
                    <dt class="text-xs font-medium text-slate-500">Total Nilai Akhir</dt>
                    <dd class="mt-1 text-base font-bold {{ $assignment->status === 'passed' ? 'text-[#0B6B2E]' : 'text-slate-900' }}">{{ $finalScore !== null ? number_format((float) $finalScore, 1).'%' : '—' }}</dd>
                </div>
                <div>
                    <dt class="text-xs font-medium text-slate-500">Passing Grade (KKM)</dt>
                    <dd class="mt-1 text-base font-bold text-[#0B6B2E]">{{ $isPostTest && $assessment->passing_grade !== null ? number_format((float) $assessment->passing_grade, 0).'%' : 'Tanpa KKM' }}</dd>
                </div>
            </dl>
        </section>

        <section class="p-5 space-y-5 el-card sm:p-7">
            <div class="flex flex-wrap gap-2">
                <span class="px-3 py-1 text-xs font-semibold border rounded-lg border-sky-200 bg-sky-50 text-sky-800">
                    {{ $type === 'pre_test' ? 'Baseline · 1 kali pengerjaan' : 'Penilaian akhir' }}
                </span>
                @if ($assessment->time_limit_minutes)
                    <span class="px-3 py-1 text-xs font-semibold border rounded-lg border-slate-200 bg-slate-50 text-slate-700 tabular-nums">
                        Batas waktu: {{ $assessment->time_limit_minutes }} menit
                    </span>
                @endif
                @if ($type === 'post_test' && $assessment->passing_grade !== null)
                    <span class="px-3 py-1 text-xs font-semibold border rounded-lg border-emerald-200 bg-emerald-50 text-[#0B6B2E] tabular-nums">
                        Nilai minimum lulus: {{ number_format((float) $assessment->passing_grade, 0) }}%
                    </span>
                @endif
            </div>

            <div>
                <h2 class="text-lg font-bold text-slate-900">Petunjuk Pengerjaan</h2>
                <p class="mt-2 text-sm leading-6 text-slate-600 tabular-nums">
                    Tes terdiri atas <strong>{{ $questions->count() }} soal</strong>. Setiap jawaban Anda akan tersimpan otomatis ketika diisi atau dipilih. Pastikan seluruh soal telah terisi sebelum menekan tombol kumpulkan.
                </p>
            </div>

            <dl class="grid grid-cols-1 gap-3 p-4 text-sm border rounded-xl sm:grid-cols-3 border-slate-200/80 bg-slate-50 tabular-nums">
                <div>
                    <dt class="text-xs font-medium text-slate-500">Pilihan Ganda</dt>
                    <dd class="mt-1 text-base font-bold text-slate-900">{{ $questions->where('question_type', 'multiple_choice')->count() }} soal</dd>
                </div>
                <div>
                    <dt class="text-xs font-medium text-slate-500">Esai</dt>
                    <dd class="mt-1 text-base font-bold text-slate-900">{{ $questions->where('question_type', 'essay')->count() }} soal</dd>
                </div>
                <div>
                    <dt class="text-xs font-medium text-slate-500">Unggah File</dt>
                    <dd class="mt-1 text-base font-bold text-slate-900">{{ $questions->where('question_type', 'file_upload')->count() }} soal</dd>
                </div>
            </dl>

            <div class="pt-1 space-y-3">
                @if ($latestAttempt && $latestAttempt->status !== 'in_progress' && $type === 'pre_test')
                    <div class="p-4 text-sm border rounded-xl border-slate-200 bg-slate-50 text-slate-700">
                        Tes telah dikumpulkan.
                        <a class="font-semibold text-[#0B6B2E] underline" href="{{ route('e-learning-karyawan.assessments.result', $latestAttempt) }}">Lihat hasil tes</a>
                    </div>
                @elseif ($isLocked)
                    <div class="p-4 space-y-3 border rounded-xl border-rose-200 bg-rose-50/70">
                        <p class="text-sm font-bold text-rose-900">
                            {{ $isExhausted ? 'Kuota Percobaan Habis' : 'Tenggat Waktu Berakhir' }}
                        </p>
                        <p class="text-sm text-rose-800">
                            Anda tidak dapat memulai tes lagi pada penugasan ini. Silakan hubungi <strong>{{ $assignerName }}</strong> atau HR untuk meminta {{ $isExhausted ? 'tambahan percobaan (+ Tambah Percobaan)' : 'perpanjangan atau penugasan ulang' }}.
                        </p>
                        <button type="button" disabled class="w-full el-btn border border-slate-200 bg-slate-100 text-slate-500 cursor-not-allowed">
                            {{ $isExhausted ? 'Kuota Percobaan Habis' : 'Tenggat Berakhir' }}
                        </button>
                    </div>
                @elseif ($latestAttempt && $latestAttempt->status === 'in_progress')
                    <a class="w-full el-btn el-btn-primary" href="{{ route('e-learning-karyawan.assessments.attempt', $latestAttempt) }}">Lanjutkan Tes</a>
                @else
                    <form method="POST" action="{{ route('e-learning-karyawan.assessments.start', [$assignment, $type]) }}">
                        @csrf
                        <button class="w-full el-btn el-btn-primary" type="submit">Mulai {{ $type === 'pre_test' ? 'Pre-Test' : 'Post-Test' }}</button>
                    </form>
                @endif

                <a class="block min-h-[44px] text-center text-sm font-semibold leading-[44px] text-slate-600 hover:text-slate-900" href="{{ route('e-learning-karyawan.learn.module', $assignment) }}">
                    Kembali ke Modul
                </a>
            </div>
        </section>
    </main>
</x-app-layout>
