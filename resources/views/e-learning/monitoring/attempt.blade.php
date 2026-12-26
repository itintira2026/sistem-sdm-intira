<x-app-layout>
    <x-slot name="visualTheme">elearning</x-slot>
    <x-slot name="pageClass">elearning-ui</x-slot>

    @php
        $assessment = $attempt->assessment;
        $module = $assessment?->module;
        $learner = $assignment->user;
        $learnerName = $learner?->name ?: $assignment->participant_name_snapshot;
        $learnerRole = $learner?->roles?->first()?->name ?: $assignment->participant_role_snapshot;
        $learnerBranch = $assignment->participant_branch_snapshot ?: $assignment->assignedBranch?->name ?: 'Head Office';
        $branchTz = $timezoneResolver->resolveForAssignment($assignment);
        $tzShort = $timezoneResolver->shortLabel($branchTz);
        $isPostTest = $assessment?->type === 'post_test';

        $formatDuration = function (?int $seconds): string {
            if ($seconds === null) {
                return '—';
            }
            $s = max(0, $seconds);
            $h = intdiv($s, 3600);
            $m = intdiv($s % 3600, 60);
            $rem = $s % 60;
            return sprintf('%02d:%02d:%02d', $h, $m, $rem);
        };
    @endphp

    <x-slot name="header">
        <div class="flex flex-col gap-3 w-full max-w-5xl px-4 mx-auto sm:flex-row sm:items-center sm:justify-between sm:px-6">
            <div>
                <p class="text-xs font-bold tracking-wider uppercase text-[#0D9488]">
                    Inspeksi Jawaban Supervisor &bull; {{ $isPostTest ? 'Post-Test' : 'Pre-Test' }} &bull; Percobaan #{{ $attempt->attempt_number }}
                </p>
                <h1 class="mt-0.5 text-xl font-bold tracking-tight text-slate-900 sm:text-2xl">
                    {{ $module?->title ?? ($assignment->assignable?->title ?? 'Evaluasi E-Learning') }}
                </h1>
                <p class="mt-1 text-sm text-slate-600">
                    Peserta: <strong class="text-slate-900">{{ $learnerName }}</strong>
                    ({{ strtoupper(str_replace('_', ' ', (string) $learnerRole)) }} &bull; {{ $learnerBranch }})
                </p>
            </div>
            <div class="flex flex-wrap gap-2 shrink-0">
                @if ($learner)
                    <a href="{{ route('e-learning-karyawan.monitoring.profile', $learner) }}" class="el-btn el-btn-secondary">
                        Profil Belajar
                    </a>
                @endif
                <a href="{{ route('e-learning-karyawan.assignments.show', $assignment) }}" class="el-btn el-btn-secondary">
                    Detail Batch
                </a>
            </div>
        </div>
    </x-slot>

    <main class="max-w-5xl px-4 py-6 mx-auto space-y-5 sm:px-6">
        @include('e-learning.components.ui-shell')

        {{-- Top Context Summary Bar --}}
        <section class="p-5 space-y-4 el-card sm:p-6">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <div class="flex flex-wrap items-center gap-2">
                    @include('e-learning.components.status-badge', ['status' => $attempt->status])
                    <span class="px-2.5 py-1 text-xs font-semibold border rounded-lg border-slate-200 bg-slate-50 text-slate-700 tabular-nums">
                        Percobaan #{{ $attempt->attempt_number }}
                    </span>
                </div>
                @if ($attempt->status === 'waiting_review' && $permissions->canGradeAssignment(auth()->user(), $assignment))
                    <a href="{{ route('e-learning-karyawan.grading.show', $attempt) }}" class="el-btn el-btn-primary !min-h-[38px] !py-1.5 !px-4 !text-xs">
                        Koreksi Esai Sekarang
                    </a>
                @endif
                @if (!in_array($assignment->status, ['passed', 'excused'], true) && $permissions->canExcuseAssignment(auth()->user(), $assignment))
                    <button
                        type="button"
                        @click="window.dispatchEvent(new CustomEvent('el-excuse', { detail: { action: @js(route('e-learning-karyawan.assignments.excuse', $assignment)), participant: @js($learnerName) } }))"
                        class="el-btn !min-h-[38px] !py-1.5 !px-4 !text-xs border border-amber-300 bg-amber-50 text-amber-900 hover:bg-amber-100"
                    >
                        Tandai Kendala / Kecualikan
                    </button>
                @endif
            </div>

            @if ($assignment->last_video_error_at)
                <p class="text-xs font-medium text-rose-700 tabular-nums">
                    Kendala video tercatat {{ $assignment->last_video_error_at->copy()->setTimezone($branchTz)->format('d M Y H:i') }}
                    @if ($assignment->due_date)
                        — {{ $assignment->last_video_error_at->lt($assignment->due_date) ? 'sebelum tenggat' : 'setelah tenggat' }} {{ $assignment->due_date->copy()->setTimezone($branchTz)->format('d M Y') }}
                    @endif
                </p>
            @endif

            <dl class="grid grid-cols-1 gap-3 pt-3 border-t sm:grid-cols-2 lg:grid-cols-4 border-slate-100 tabular-nums">
                <div class="p-3.5 border rounded-xl border-slate-200/80 bg-slate-50">
                    <dt class="text-xs font-medium text-slate-500">Log Tontonan / Baca Materi</dt>
                    <dd class="mt-1 text-base font-bold text-slate-900">
                        {{ $formatDuration($watchSummary['total_seconds']) }}
                    </dd>
                    <p class="mt-0.5 text-[11px] text-slate-500">
                        {{ $watchSummary['completed_sessions'] }} sesi selesai &bull; {{ $watchSummary['total_sessions'] }} total log &bull; Replay {{ $watchSummary['replay_count'] }}
                    </p>
                </div>

                <div class="p-3.5 border rounded-xl border-slate-200/80 bg-slate-50">
                    <dt class="text-xs font-medium text-slate-500">Durasi Pengerjaan Tes</dt>
                    <dd class="mt-1 text-base font-bold text-slate-900">
                        {{ $formatDuration($assessmentDurationSeconds) }}
                    </dd>
                    <p class="mt-0.5 text-[11px] text-slate-500">
                        {{ $attempt->started_at ? $attempt->started_at->copy()->setTimezone($branchTz)->format('d/m H:i') : '—' }}
                        &rarr;
                        {{ $attempt->submitted_at ? $attempt->submitted_at->copy()->setTimezone($branchTz)->format('d/m H:i').' '.$tzShort : 'Belum selesai' }}
                    </p>
                </div>

                <div class="p-3.5 border rounded-xl border-slate-200/80 bg-slate-50">
                    <dt class="text-xs font-medium text-slate-500">Rincian Skor (PG / Esai)</dt>
                    <dd class="mt-1 text-base font-bold text-slate-900">
                        {{ $attempt->pg_score !== null ? number_format($attempt->pg_score, 1).'%' : '—' }}
                        <span class="text-slate-400">/</span>
                        {{ $attempt->essay_score !== null ? number_format($attempt->essay_score, 1).'%' : '—' }}
                    </dd>
                    <p class="mt-0.5 text-[11px] text-slate-500">Pilihan Ganda / Esai &amp; Berkas</p>
                </div>

                <div class="p-3.5 border rounded-xl border-slate-200/80 bg-slate-50">
                    <dt class="text-xs font-medium text-slate-500">Nilai Akhir Percobaan</dt>
                    <dd class="mt-1 text-xl font-bold {{ $attempt->status === 'passed' ? 'text-[#0B6B2E]' : 'text-slate-900' }}">
                        {{ $attempt->total_score !== null ? number_format($attempt->total_score, 1).'%' : '—' }}
                    </dd>
                    @if ($attempt->gradedBy)
                        <p class="mt-0.5 text-[11px] text-slate-500">Penilai: {{ $attempt->gradedBy->name }}</p>
                    @endif
                </div>
            </dl>
        </section>

        {{-- Question-by-Question Breakdown --}}
        @if ($answers->isEmpty())
            <section class="p-8 text-center el-card">
                <p class="text-sm font-medium text-slate-600">Tidak ada jawaban yang tercatat pada percobaan ini.</p>
            </section>
        @else
            <div class="space-y-4">
                @foreach ($answers as $index => $answer)
                    @php
                        $question = $answer->question;
                        $qType = $question?->question_type ?? 'multiple_choice';
                        $maxPts = (float) ($question?->points ?? 0);
                        $earnedPts = $answer->earned_points;
                    @endphp
                    <article class="p-5 space-y-3.5 el-card sm:p-6">
                        <div class="flex flex-wrap items-start justify-between gap-2">
                            <div class="space-y-1">
                                <span class="text-xs font-bold tracking-wide uppercase text-[#0D9488] tabular-nums">
                                    Soal #{{ $index + 1 }} &bull; {{ ['multiple_choice' => 'Pilihan Ganda', 'essay' => 'Esai', 'file_upload' => 'Unggah Berkas'][$qType] ?? strtoupper($qType) }}
                                </span>
                                <h2 class="text-sm font-bold leading-relaxed text-slate-900 sm:text-base">
                                    {{ $question?->question_text ?? 'Pertanyaan tidak tersedia' }}
                                </h2>
                            </div>

                            <span class="px-2.5 py-1 text-xs font-bold border rounded-lg border-slate-200 bg-slate-50 text-slate-800 tabular-nums shrink-0">
                                @if ($earnedPts !== null)
                                    {{ number_format($earnedPts, 1) }} / {{ number_format($maxPts, 1) }} poin
                                @else
                                    Belum Dinilai (Maks. {{ number_format($maxPts, 1) }} poin)
                                @endif
                            </span>
                        </div>

                        @if ($qType === 'multiple_choice')
                            <div class="space-y-2 pt-1">
                                @foreach (($question?->options ?? collect())->sortBy('sort_order') as $option)
                                    @php
                                        $isSelected = (int) $answer->selected_option_id === (int) $option->id;
                                        $isCorrect = (bool) $option->is_correct;

                                        if ($isCorrect) {
                                            $optClass = 'border-emerald-300 bg-emerald-50 text-[#0B6B2E]';
                                        } elseif ($isSelected && ! $isCorrect) {
                                            $optClass = 'border-rose-300 bg-rose-50 text-rose-800';
                                        } else {
                                            $optClass = 'border-slate-200 bg-white text-slate-700';
                                        }
                                    @endphp
                                    <div class="flex flex-wrap items-center justify-between gap-2 px-3.5 py-2.5 text-sm border rounded-xl {{ $optClass }}">
                                        <span class="{{ $isSelected || $isCorrect ? 'font-semibold' : 'font-normal' }}">
                                            {{ $option->option_text }}
                                        </span>
                                        <div class="flex flex-wrap items-center gap-1.5">
                                            @if ($isSelected)
                                                <span class="px-2 py-0.5 text-[11px] font-bold border rounded-md border-slate-300 bg-white text-slate-800">
                                                    Pilihan Peserta
                                                </span>
                                            @endif
                                            @if ($isCorrect)
                                                <span class="px-2 py-0.5 text-[11px] font-bold border rounded-md border-emerald-300 bg-white text-[#0B6B2E]">
                                                    Kunci Jawaban
                                                </span>
                                            @endif
                                        </div>
                                    </div>
                                @endforeach
                            </div>
                        @elseif ($qType === 'essay')
                            <div class="p-3.5 border rounded-xl border-slate-200 bg-slate-50/70">
                                <p class="text-xs font-semibold text-slate-500">Jawaban Esai Peserta</p>
                                <p class="mt-1.5 text-sm leading-relaxed whitespace-pre-line text-slate-800">
                                    {{ $answer->essay_answer ?: '— (Tidak ada jawaban tertulis)' }}
                                </p>
                            </div>
                        @elseif ($qType === 'file_upload')
                            <div class="p-3.5 border rounded-xl border-slate-200 bg-slate-50/70 flex flex-wrap items-center justify-between gap-2">
                                <div>
                                    <p class="text-xs font-semibold text-slate-500">Berkas Jawaban Peserta</p>
                                    <p class="mt-0.5 text-sm font-medium text-slate-800">
                                        {{ $answer->file_path ? basename($answer->file_path) : '— (Tidak ada berkas)' }}
                                    </p>
                                </div>
                                @if ($answer->file_path)
                                    <a
                                        href="{{ route('e-learning-karyawan.monitoring.answer-file', $answer) }}"
                                        class="el-btn el-btn-secondary !min-h-[38px] !py-1.5 !px-3.5 !text-xs"
                                    >
                                        Unduh Berkas Jawaban
                                    </a>
                                @endif
                            </div>
                        @endif

                        @if ($answer->grader_note)
                            <div class="p-3.5 border rounded-xl border-amber-200 bg-amber-50/60">
                                <p class="text-xs font-bold text-amber-900">Catatan Penilai</p>
                                <p class="mt-1 text-sm text-amber-950 whitespace-pre-line">{{ $answer->grader_note }}</p>
                            </div>
                        @endif
                    </article>
                @endforeach
            </div>
        @endif
    </main>
</x-app-layout>
