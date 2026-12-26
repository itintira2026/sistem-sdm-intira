<x-app-layout>
    <x-slot name="visualTheme">elearning</x-slot>
    <x-slot name="pageClass">elearning-ui</x-slot>
    <x-slot name="header">
        <div class="w-full max-w-4xl px-4 mx-auto sm:px-6">
            <p class="text-xs font-bold tracking-wider uppercase text-[#0D9488]">Hasil Evaluasi</p>
            <h1 class="mt-0.5 text-xl font-bold tracking-tight text-slate-900 sm:text-2xl">{{ $attempt->assessment->module->title }}</h1>
        </div>
    </x-slot>

    <main class="max-w-4xl px-4 py-6 mx-auto space-y-5 sm:px-6">
        @include('e-learning.components.ui-shell')

        @php
            $assignment = $attempt->assignment;
            $assessment = $attempt->assessment;
            $isPostTest = $assessment->type === 'post_test';
            $baseMax = (int) ($assessment->max_attempts ?? 0);
            $extraAttempts = (int) ($assignment?->reset_count ?? 0);
            $effectiveMax = $assignment ? $assignment->effectiveMaxAttempts($assessment) : $baseMax;
            $attemptUsed = (int) ($assignment?->attempt_count ?? $attempt->attempt_number);
            $assignerName = $assignment?->assigned_by_name_snapshot ?: ($assignment?->assignedBy?->name ?? 'Supervisor');

            $assignmentStatus = $assignment?->status ?? $attempt->status;
            $isPassed = $assignmentStatus === 'passed' || $attempt->status === 'passed';
            $isQuotaExhausted = ! $isPassed && (
                $assignmentStatus === 'failed'
                || ($baseMax > 0 && $attemptUsed >= $effectiveMax)
            );
            $isRemedialAvailable = ! $isPassed && ! $isQuotaExhausted;
        @endphp

        <section class="p-5 space-y-5 el-card sm:p-7">
            @if (!$isPostTest)
                <div class="p-4 border rounded-xl border-emerald-200 bg-emerald-50 text-[#0B6B2E]">
                    <h2 class="font-bold">Pre-Test Selesai</h2>
                    <p class="mt-1 text-sm">Anda telah menyelesaikan Pre-Test baseline dan dapat melanjutkan ke materi pembelajaran.</p>
                </div>
                @if ($attempt->pg_score !== null)
                    <div class="p-4 border rounded-xl border-slate-200/80 bg-slate-50">
                        <p class="text-xs font-medium text-slate-500">Skor Pilihan Ganda Pre-Test</p>
                        <p class="mt-1 text-2xl font-bold tabular-nums text-slate-900">{{ number_format($attempt->pg_score, 1) }}%</p>
                    </div>
                @endif
                <a class="w-full el-btn el-btn-primary" href="{{ route('e-learning-karyawan.learn.module', $assignment) }}">Lanjut ke Materi</a>
            @elseif ($attempt->status === 'waiting_review')
                <div class="p-4 border rounded-xl border-amber-200 bg-amber-50/70 text-amber-900">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <h2 class="font-bold">Menunggu Penilaian Esai / Berkas</h2>
                        @include('e-learning.components.status-badge', [
                            'status' => 'waiting_essay_review',
                            'label' => 'Menunggu Koreksi (Under Review)',
                            'size' => 'xs',
                        ])
                    </div>
                    <p class="mt-1 text-sm">Skor Pilihan Ganda telah tercatat. Nilai akhir akan terbit setelah seluruh jawaban esai dan berkas selesai diperiksa.</p>
                </div>
                @if ($attempt->pg_score !== null)
                    <div class="p-4 border rounded-xl border-slate-200/80 bg-slate-50">
                        <p class="text-xs font-medium text-slate-500">Skor Pilihan Ganda</p>
                        <p class="mt-1 text-2xl font-bold tabular-nums text-slate-900">{{ number_format($attempt->pg_score, 1) }}%</p>
                    </div>
                @endif
            @else
                @php
                    $statusLabel = $isPassed
                        ? 'Lulus Evaluasi'
                        : ($isQuotaExhausted ? 'Tidak Lulus — Kuota Percobaan Habis' : 'Belum Mencapai KKM (Remedial)');
                    $bannerStyle = $isPassed
                        ? 'border-emerald-200 bg-emerald-50 text-[#0B6B2E]'
                        : ($isQuotaExhausted ? 'border-rose-200 bg-rose-50 text-rose-900' : 'border-amber-200 bg-amber-50 text-amber-900');
                @endphp
                <div class="p-4 border rounded-xl {{ $bannerStyle }}">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <h2 class="text-base font-bold">{{ $statusLabel }}</h2>
                        <div class="flex flex-wrap items-center gap-1.5 tabular-nums">
                            <span class="px-2.5 py-0.5 text-xs font-semibold border rounded-md bg-white/85 border-slate-200/80 text-slate-800">
                                Hasil Percobaan #{{ $attempt->attempt_number }}
                            </span>
                            <span class="px-2.5 py-0.5 text-xs font-semibold border rounded-md bg-white/85 border-slate-200/80 text-slate-800">
                                @if ($effectiveMax === 0)
                                    Total Terpakai: {{ $attemptUsed }} (Tanpa Batas)
                                @else
                                    Total Terpakai: {{ $attemptUsed }} dari Maks. {{ $effectiveMax }}
                                @endif
                            </span>
                            @if ($extraAttempts > 0 && $baseMax > 0)
                                <span class="px-2.5 py-0.5 text-xs font-semibold border rounded-md border-emerald-200 bg-emerald-50 text-[#0B6B2E]">
                                    ({{ $baseMax }} Standar + {{ $extraAttempts }} Tambahan)
                                </span>
                            @endif
                        </div>
                    </div>
                    <p class="mt-1.5 text-sm">
                        @if ($isPassed)
                            Selamat, Anda memenuhi standar kelulusan Post-Test modul ini.
                        @elseif ($isRemedialAvailable)
                            Nilai akhir pada percobaan ini belum mencapai passing grade. Anda masih memiliki kesempatan mengulang Post-Test.
                        @else
                            Kuota percobaan telah habis. Hubungi <strong>{{ $assignerName }}</strong> atau HR untuk meminta <strong>+ Tambah Percobaan</strong>.
                        @endif
                    </p>
                </div>

                <dl class="grid grid-cols-1 gap-3 p-4 border rounded-xl sm:grid-cols-3 border-slate-200/80 bg-slate-50 tabular-nums">
                    <div>
                        <dt class="text-xs font-medium text-slate-500">Skor Pilihan Ganda</dt>
                        <dd class="mt-1 text-xl font-bold text-slate-900">{{ $attempt->pg_score !== null ? number_format($attempt->pg_score, 1).'%' : '—' }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs font-medium text-slate-500">Skor Esai / Berkas</dt>
                        <dd class="mt-1 text-xl font-bold text-slate-900">{{ $attempt->essay_score !== null ? number_format($attempt->essay_score, 1).'%' : '—' }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs font-medium text-slate-500">Nilai Akhir</dt>
                        <dd class="mt-1 text-xl font-bold {{ $isPassed ? 'text-[#0B6B2E]' : 'text-slate-900' }}">
                            {{ $attempt->total_score !== null ? number_format($attempt->total_score, 1).'%' : '—' }}
                        </dd>
                    </div>
                </dl>

                @if ($isPassed)
                    <div class="p-4 space-y-3 rounded-xl el-card-gold">
                        <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                            <div>
                                <p class="text-xs font-bold tracking-wider uppercase text-[#A9803A]">Pencapaian Kelulusan</p>
                                @if ($assignment?->certificate_code)
                                    <p class="mt-0.5 text-sm text-slate-700">
                                        Kode Sertifikat: <strong class="font-mono text-slate-900">{{ $assignment->certificate_code }}</strong>
                                    </p>
                                @endif
                            </div>
                            <div class="flex flex-wrap gap-2">
                                @if ($assignment?->certificate_code)
                                    <a href="{{ route('e-learning-karyawan.certificates.download', $assignment) }}" class="el-btn el-btn-primary">
                                        Unduh Sertifikat PDF
                                    </a>
                                @endif
                                <a href="{{ route('e-learning-karyawan.certificates.index', ['highlight' => $attempt->assignment_id]) }}" class="el-btn el-btn-gold">
                                    Lihat Halaman Sertifikat
                                </a>
                                @if (!empty($nextEventModule))
                                    <a href="{{ route('e-learning-karyawan.learn.module', $nextEventModule) }}" class="el-btn el-btn-teal">
                                        Modul Berikutnya di Event
                                    </a>
                                @endif
                            </div>
                        </div>
                    </div>
                @elseif ($isRemedialAvailable)
                    <a class="w-full el-btn el-btn-primary" href="{{ route('e-learning-karyawan.assessments.intro', [$attempt->assignment, 'post_test']) }}">
                        Coba Post-Test Lagi
                    </a>
                @else
                    <button type="button" disabled class="w-full el-btn border border-slate-200 bg-slate-100 text-slate-500 cursor-not-allowed">
                        Kuota Percobaan Habis
                    </button>
                @endif
            @endif

            <div class="flex flex-wrap items-center justify-between gap-3 pt-3 border-t border-slate-100">
                <a
                    href="{{ route('e-learning-karyawan.learn.attempt-review', $attempt) }}"
                    class="w-full sm:w-auto el-btn el-btn-secondary"
                >
                    Lihat Jawaban Saya
                </a>

                <div class="flex flex-wrap items-center justify-center gap-4">
                    @if ($assignment?->parent)
                        <a class="min-h-[44px] inline-flex items-center text-sm font-semibold text-[#0B6B2E] hover:underline" href="{{ route('e-learning-karyawan.learn.course', $assignment->parent) }}">
                            Kembali ke Event Besar
                        </a>
                    @endif
                    <a class="min-h-[44px] inline-flex items-center text-sm font-semibold text-slate-600 hover:text-slate-900" href="{{ route('e-learning-karyawan.learn.index') }}">
                        Kembali ke Belajar Saya
                    </a>
                </div>
            </div>
        </section>
    </main>
</x-app-layout>
