<x-app-layout>
    <x-slot name="visualTheme">elearning</x-slot>
    <x-slot name="pageClass">elearning-ui</x-slot>

    @php
        $assessment = $attempt->assessment;
        $module = $assessment?->module;
        $isPostTest = $assessment?->type === 'post_test';
        $branchTz = $timezoneResolver->resolveForAssignment($assignment);
        $tzShort = $timezoneResolver->shortLabel($branchTz);

        $statusBadgeKey = match (true) {
            $isUnderReview => 'waiting_essay_review',
            $assignment->status === 'passed' => 'passed',
            $assignment->status === 'failed' => 'failed',
            $assignment->status === 'remedial' => 'remedial',
            default => $attempt->status,
        };
        $statusBadgeLabel = match (true) {
            $isUnderReview => 'Menunggu Koreksi (Under Review)',
            $assignment->status === 'passed' => 'Lulus',
            $assignment->status === 'failed' => 'Kuota Habis',
            $assignment->status === 'remedial' => 'Remedial',
            default => null,
        };
    @endphp

    <x-slot name="header">
        <div class="flex flex-col gap-3 w-full max-w-5xl px-4 mx-auto sm:flex-row sm:items-center sm:justify-between sm:px-6">
            <div>
                <p class="text-xs font-bold tracking-wider uppercase text-[#0D9488]">
                    Tinjauan Jawaban &bull; {{ $isPostTest ? 'Post-Test' : 'Pre-Test' }} #{{ $attempt->attempt_number }}
                </p>
                <h1 class="mt-0.5 text-xl font-bold tracking-tight text-slate-900 sm:text-2xl">
                    {{ $module?->title ?? ($assignment->assignable?->title ?? 'Evaluasi E-Learning') }}
                </h1>
                <p class="mt-1 text-xs text-slate-600 tabular-nums">
                    Dikumpulkan: {{ $attempt->submitted_at ? $attempt->submitted_at->copy()->setTimezone($branchTz)->format('d/m/Y H:i').' '.$tzShort : '—' }}
                    @if ($attempt->graded_at)
                        &bull; Dinilai: {{ $attempt->graded_at->copy()->setTimezone($branchTz)->format('d/m/Y H:i').' '.$tzShort }}
                    @endif
                </p>
            </div>
            <div class="flex flex-wrap gap-2 shrink-0">
                <a href="{{ route('e-learning-karyawan.assessments.result', $attempt) }}" class="el-btn el-btn-secondary">
                    Hasil Evaluasi
                </a>
                <a href="{{ route('e-learning-karyawan.learn.index') }}" class="el-btn el-btn-secondary">
                    Belajar Saya
                </a>
            </div>
        </div>
    </x-slot>

    <main class="max-w-5xl px-4 py-6 mx-auto space-y-5 sm:px-6">
        @include('e-learning.components.ui-shell')

        {{-- Attempt Context Summary --}}
        <section class="p-5 space-y-4 el-card sm:p-6">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <div class="flex flex-wrap items-center gap-2">
                    @include('e-learning.components.status-badge', [
                        'status' => $statusBadgeKey,
                        'label' => $statusBadgeLabel,
                    ])
                    <span class="px-2.5 py-1 text-xs font-semibold border rounded-lg border-slate-200 bg-slate-50 text-slate-700 tabular-nums">
                        Percobaan #{{ $attempt->attempt_number }}
                    </span>
                </div>

                @if (! $canRevealCorrectAnswers)
                    <span class="px-2.5 py-1 text-xs font-medium border rounded-lg border-amber-200 bg-amber-50 text-amber-800">
                        Kunci jawaban disembunyikan selama masih dalam proses / remedial
                    </span>
                @endif
            </div>

            <dl class="grid grid-cols-1 gap-3 pt-3 border-t sm:grid-cols-3 border-slate-100 tabular-nums">
                <div class="p-3.5 border rounded-xl border-slate-200/80 bg-slate-50">
                    <dt class="text-xs font-medium text-slate-500">Skor Pilihan Ganda</dt>
                    <dd class="mt-1 text-xl font-bold text-slate-900">
                        {{ $attempt->pg_score !== null ? number_format($attempt->pg_score, 1).'%' : '—' }}
                    </dd>
                </div>
                <div class="p-3.5 border rounded-xl border-slate-200/80 bg-slate-50">
                    <dt class="text-xs font-medium text-slate-500">Skor Esai / Berkas</dt>
                    <dd class="mt-1 text-xl font-bold text-slate-900">
                        {{ $attempt->essay_score !== null ? number_format($attempt->essay_score, 1).'%' : ($isUnderReview ? 'Menunggu Koreksi' : '—') }}
                    </dd>
                </div>
                <div class="p-3.5 border rounded-xl border-slate-200/80 bg-slate-50">
                    <dt class="text-xs font-medium text-slate-500">Nilai Akhir</dt>
                    <dd class="mt-1 text-xl font-bold {{ $assignment->status === 'passed' ? 'text-[#0B6B2E]' : 'text-slate-900' }}">
                        {{ $attempt->total_score !== null ? number_format($attempt->total_score, 1).'%' : ($isUnderReview ? 'Menunggu Koreksi' : '—') }}
                    </dd>
                </div>
            </dl>
        </section>

        {{-- Question-by-Question Recorded Answer Breakdown --}}
        @if ($answers->isEmpty())
            <section class="p-8 text-center el-card">
                <p class="text-sm font-medium text-slate-600">Tidak ada rincian jawaban yang tercatat pada percobaan ini.</p>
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
                                    Menunggu Koreksi (Maks. {{ number_format($maxPts, 1) }} poin)
                                @endif
                            </span>
                        </div>

                        @if ($qType === 'multiple_choice')
                            <div class="space-y-2 pt-1">
                                @foreach (($question?->options ?? collect())->sortBy('sort_order') as $option)
                                    @php
                                        $isSelected = (int) $answer->selected_option_id === (int) $option->id;
                                        $isKeyVisible = $canRevealCorrectAnswers && (bool) $option->is_correct;

                                        if ($isKeyVisible) {
                                            $optClass = 'border-emerald-300 bg-emerald-50 text-[#0B6B2E]';
                                        } elseif ($isSelected && $canRevealCorrectAnswers && ! $option->is_correct) {
                                            $optClass = 'border-rose-300 bg-rose-50 text-rose-800';
                                        } elseif ($isSelected) {
                                            $optClass = 'border-teal-300 bg-teal-50/70 text-slate-900';
                                        } else {
                                            $optClass = 'border-slate-200 bg-white text-slate-700';
                                        }
                                    @endphp
                                    <div class="flex flex-wrap items-center justify-between gap-2 px-3.5 py-2.5 text-sm border rounded-xl {{ $optClass }}">
                                        <span class="{{ $isSelected ? 'font-semibold' : 'font-normal' }}">
                                            {{ $option->option_text }}
                                        </span>
                                        <div class="flex flex-wrap items-center gap-1.5">
                                            @if ($isSelected)
                                                <span class="px-2 py-0.5 text-[11px] font-bold border rounded-md border-slate-300 bg-white/90 text-slate-800">
                                                    Jawaban Anda
                                                </span>
                                            @endif
                                            @if ($isKeyVisible)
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
                                <p class="text-xs font-semibold text-slate-500">Jawaban Esai Anda</p>
                                <p class="mt-1.5 text-sm leading-relaxed whitespace-pre-line text-slate-800">
                                    {{ $answer->essay_answer ?: '— (Tidak ada jawaban tertulis)' }}
                                </p>
                            </div>
                        @elseif ($qType === 'file_upload')
                            <div class="p-3.5 border rounded-xl border-slate-200 bg-slate-50/70 flex flex-wrap items-center justify-between gap-2">
                                <div>
                                    <p class="text-xs font-semibold text-slate-500">Berkas Jawaban Anda</p>
                                    <p class="mt-0.5 text-sm font-medium text-slate-800">
                                        {{ $answer->file_path ? basename($answer->file_path) : '— (Tidak ada berkas)' }}
                                    </p>
                                </div>
                                @if ($answer->file_path)
                                    <a
                                        href="{{ route('e-learning-karyawan.learn.attempt-answer-file', [$attempt, $answer]) }}"
                                        class="el-btn el-btn-secondary !min-h-[38px] !py-1.5 !px-3.5 !text-xs"
                                    >
                                        Unduh Berkas Saya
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
