@php
    $nested = $nested ?? false;
    $meta = $assignmentFilterMeta[$assignment->id] ?? [
        'type' => 'module',
        'is_passed' => $assignment->status === 'passed',
        'needs_action' => in_array($assignment->status, ['failed', 'remedial', 'waiting_essay_review'], true) || $assignment->is_overdue,
        'division_ids' => [],
        'division_name' => null,
    ];
    $title = $assignment->assignable?->title ?: $assignment->parent?->assignable?->title ?: 'Materi E-Learning';
    $standalone = $assignment->parent_assignment_key === 0 && $assignment->assignable_type !== \App\Models\ELearning\ELearningCourse::class;
    $isCourse = $assignment->assignable_type === \App\Models\ELearning\ELearningCourse::class;
    $sortedAttempts = $assignment->attempts
        ->sortByDesc(fn ($att) => sprintf('%06d-%010d-%010d', (int) $att->attempt_number, $att->submitted_at?->getTimestamp() ?? 0, (int) $att->id))
        ->values();
    $attemptCount = $sortedAttempts->count();
    $postTestAssessment = $assignment->assignable_type === \App\Models\ELearning\ELearningModule::class
        ? $assignment->assignable?->assessments?->firstWhere('type', 'post_test')
        : null;
    $basePostTestAttempts = $postTestAssessment ? (int) $postTestAssessment->max_attempts : null;
    $extraAttempts = (int) $assignment->reset_count;
    $effectiveMaxAttempts = $postTestAssessment ? $assignment->effectiveMaxAttempts($postTestAssessment) : null;
    $branchTz = $timezoneResolver->resolveForAssignment($assignment);
    $tzShort = $timezoneResolver->shortLabel($branchTz);
@endphp

<article
    @if (!empty($alpineShow)) x-show="{{ $alpineShow }}" x-cloak @endif
    class="{{ $nested ? 'p-4 rounded-xl border border-slate-200/90 bg-slate-50/40 space-y-3.5' : 'p-5 space-y-4 el-card sm:p-6' }} {{ $assignment->is_overdue ? 'border-l-4 border-l-rose-600' : '' }}">
    <div class="flex flex-col justify-between gap-3 sm:flex-row sm:items-start">
        <div class="space-y-2">
            <div class="flex flex-wrap items-center gap-1.5">
                @include('e-learning.components.status-badge', ['status' => $assignment->status])
                @if ($isCourse)
                    <span class="px-2.5 py-1 text-xs font-semibold border rounded-lg border-emerald-200 bg-emerald-50 text-[#0B6B2E]">
                        Event Besar
                    </span>
                @elseif ($assignment->is_replacement)
                    <span class="px-2.5 py-1 text-xs font-semibold border rounded-lg border-sky-200 bg-sky-50 text-sky-800">
                        Pengganti Materi
                    </span>
                @elseif ($standalone)
                    <span class="px-2.5 py-1 text-xs font-semibold border rounded-lg border-teal-200 bg-teal-50 text-[#0D9488] tabular-nums">
                        Penugasan #{{ $assignment->assignment_sequence }}{{ $assignment->assignment_sequence > 1 ? ' · Ulang' : '' }}
                    </span>
                @else
                    <span class="px-2.5 py-1 text-xs font-semibold border rounded-lg border-indigo-200 bg-indigo-50 text-indigo-800">
                        Bagian Course
                    </span>
                @endif
                @if (!$isCourse)
                    <span class="px-2.5 py-1 text-xs font-semibold border rounded-lg border-slate-200 bg-white text-slate-700 tabular-nums">
                        Materi v{{ $assignment->module_version_label }}
                    </span>
                @endif
                @if (!empty($meta['division_name']))
                    <span class="px-2.5 py-1 text-xs font-medium border rounded-lg border-slate-200 bg-white text-slate-700">
                        {{ $meta['division_name'] }}
                    </span>
                @endif
                @if ($extraAttempts > 0)
                    <span class="px-2.5 py-1 text-xs font-semibold border rounded-lg border-emerald-200 bg-emerald-50 text-[#0B6B2E] tabular-nums">
                        +{{ $extraAttempts }} Tambahan
                    </span>
                @endif
                @if ($assignment->is_overdue)
                    <span class="px-2.5 py-1 text-xs font-bold border rounded-lg border-rose-200 bg-rose-50 text-rose-700">
                        Overdue
                    </span>
                @endif
            </div>

            <h3 class="{{ $nested ? 'text-sm sm:text-base' : 'text-base' }} font-bold text-slate-900">{{ $title }}</h3>
            @if (!$nested && $assignment->parent?->assignable)
                <p class="text-sm text-slate-500">Course: {{ $assignment->parent->assignable->title }}</p>
            @endif
            <p class="text-xs text-slate-500 tabular-nums">
                Ditugaskan {{ $assignment->assigned_at?->format('d/m/Y') }} &bull;
                Tenggat {{ $assignment->due_date ? $assignment->due_date->copy()->setTimezone($branchTz)->format('d/m/Y H:i').' ('.$tzShort.')' : 'tanpa batas' }}
            </p>
            @if ($assignment->last_video_error_at)
                <p class="text-xs font-medium text-rose-700 tabular-nums">
                    Kendala video tercatat {{ $assignment->last_video_error_at->copy()->setTimezone($branchTz)->format('d M Y H:i') }}
                    @if ($assignment->due_date)
                        — {{ $assignment->last_video_error_at->lt($assignment->due_date) ? 'sebelum tenggat' : 'setelah tenggat' }} {{ $assignment->due_date->copy()->setTimezone($branchTz)->format('d M Y') }}
                    @endif
                </p>
            @endif
            @if ($assignment->status === 'excused' && $assignment->excused_reason)
                <p class="p-2.5 text-xs border rounded-lg border-amber-200 bg-amber-50 text-amber-900">
                    <strong>Alasan pengecualian:</strong> {{ $assignment->excused_reason }}
                    @if ($assignment->excused_by_name_snapshot)
                        <span class="block mt-0.5 text-[11px] text-amber-700">Oleh {{ $assignment->excused_by_name_snapshot }} &bull; {{ $assignment->excused_at?->copy()->setTimezone($branchTz)->format('d/m/Y H:i') }}</span>
                    @endif
                </p>
            @endif
        </div>

        @if ($assignment->status === 'passed' && $assignment->certificate_code)
            <a class="el-btn el-btn-gold shrink-0" href="{{ route('e-learning-karyawan.certificates.download', $assignment) }}">
                Sertifikat PDF
            </a>
        @endif
    </div>

    <dl class="grid grid-cols-2 gap-3 py-3 text-sm border-y border-slate-100 sm:grid-cols-3 lg:grid-cols-6 tabular-nums">
        <div>
            <dt class="text-xs text-slate-500">Skor Pre-Test</dt>
            <dd class="mt-1 font-semibold text-slate-900">{{ $assignment->pre_test_score !== null ? number_format($assignment->pre_test_score, 1).'%' : '—' }}</dd>
        </div>
        <div>
            <dt class="text-xs text-slate-500">Skor Pilihan Ganda</dt>
            <dd class="mt-1 font-semibold text-slate-900">{{ $assignment->pg_score !== null ? number_format($assignment->pg_score, 1).'%' : '—' }}</dd>
        </div>
        <div>
            <dt class="text-xs text-slate-500">Skor Esai / File</dt>
            <dd class="mt-1 font-semibold text-slate-900">{{ $assignment->essay_score !== null ? number_format($assignment->essay_score, 1).'%' : '—' }}</dd>
        </div>
        <div>
            <dt class="text-xs text-slate-500">Nilai Akhir</dt>
            <dd class="mt-1 font-semibold {{ $assignment->status === 'passed' ? 'text-[#0B6B2E]' : 'text-slate-900' }}">
                {{ $assignment->final_score !== null ? number_format($assignment->final_score, 1).'%' : '—' }}
            </dd>
        </div>
        <div>
            <dt class="text-xs text-slate-500">Kuota &amp; Riwayat Attempt</dt>
            <dd class="mt-1 text-xs font-semibold text-slate-900">
                <span>Percobaan: {{ (int) $assignment->attempt_count }} / {{ $effectiveMaxAttempts !== null ? ($effectiveMaxAttempts > 0 ? $effectiveMaxAttempts : '∞') : '—' }}</span>
                @if ($extraAttempts > 0 && $basePostTestAttempts > 0)
                    <span class="block text-[11px] font-medium text-[#0B6B2E]">({{ $basePostTestAttempts }} Standar + {{ $extraAttempts }} Tambahan)</span>
                @endif
                <span class="block text-[11px] font-normal text-slate-500 mt-0.5">Total Riwayat Attempt: {{ $attemptCount }}</span>
            </dd>
        </div>
        <div>
            <dt class="text-xs text-slate-500">Kode Sertifikat</dt>
            <dd class="mt-1 font-mono text-[11px] break-all text-slate-700">{{ $assignment->certificate_code ?: '—' }}</dd>
        </div>
    </dl>

    @if ($sortedAttempts->isNotEmpty())
        <details class="p-3.5 border rounded-xl border-slate-200/80 bg-white">
            <summary class="min-h-[40px] cursor-pointer text-sm font-semibold text-slate-800 flex items-center justify-between">
                <span>Riwayat Attempt (Terbaru di Atas &bull; <span class="tabular-nums">{{ $attemptCount }}</span>)</span>
            </summary>
            <div class="mt-2.5 space-y-2">
                @foreach ($sortedAttempts as $attempt)
                    <div class="flex flex-col justify-between gap-2 p-3 text-xs border rounded-lg border-slate-200/80 bg-slate-50/50 sm:flex-row sm:items-center tabular-nums">
                        <span class="font-medium text-slate-800">
                            {{ strtoupper(str_replace('_', ' ', $attempt->assessment?->type ?? 'tes')) }} &bull; Attempt #{{ $attempt->attempt_number }} &bull; {{ strtoupper($attempt->status) }} &bull; {{ $attempt->submitted_at?->format('d/m/Y H:i') ?? 'Belum dikumpulkan' }}
                        </span>
                        <div class="flex flex-wrap items-center gap-3">
                            <span class="text-slate-600">
                                PG {{ $attempt->pg_score !== null ? number_format($attempt->pg_score, 1).'%' : '—' }} &bull;
                                Esai {{ $attempt->essay_score !== null ? number_format($attempt->essay_score, 1).'%' : '—' }} &bull;
                                Akhir <strong class="text-slate-900">{{ $attempt->total_score !== null ? number_format($attempt->total_score, 1).'%' : '—' }}</strong>
                            </span>
                            <a href="{{ route('e-learning-karyawan.monitoring.attempt', $attempt) }}" class="font-semibold text-[#0B6B2E] hover:underline">
                                Lihat Jawaban
                            </a>
                        </div>
                    </div>
                @endforeach
            </div>
        </details>
    @endif

    @if ($assignment->watchLogs->isNotEmpty())
        <details class="p-3.5 border rounded-xl border-slate-200/80 bg-white">
            <summary class="min-h-[40px] cursor-pointer text-sm font-semibold text-slate-800">
                Hidden Video Watch Log · Replay {{ $assignment->replay_count }}
            </summary>
            <div class="mt-2.5 space-y-2">
                @foreach ($assignment->watchLogs as $log)
                    <div class="grid grid-cols-1 gap-1 p-3 text-xs border rounded-lg border-slate-200/80 bg-slate-50/50 sm:grid-cols-3 tabular-nums">
                        <span>Mulai: {{ $log->started_at?->format('d/m/Y H:i:s') ?? '—' }}</span>
                        <span>Selesai: {{ $log->ended_at?->format('d/m/Y H:i:s') ?? '—' }}</span>
                        <span>Durasi ditonton: <strong>{{ gmdate('H:i:s', max(0, (int) $log->duration_seconds)) }}</strong> &bull; {{ $log->is_completed_session ? 'Sesi selesai' : 'Sesi belum selesai' }}</span>
                    </div>
                @endforeach
            </div>
        </details>
    @endif

    <div class="flex flex-wrap items-center gap-2">
        @if ($assignment->status === 'failed' && $canReset($assignment))
            <form method="POST" action="{{ route('e-learning-karyawan.assignments.reset-attempt', $assignment) }}"
                data-el-confirm="Pilih jumlah tambahan percobaan untuk penugasan ini (kuota ditambahkan ke batas maksimal peserta tanpa mengubah pengaturan modul)."
                data-el-confirm-title="+ Tambah Percobaan"
                data-el-confirm-btn="+1 Tambah Percobaan"
                data-el-confirm-attempts="1"
                data-el-confirm-variant="primary">
                @csrf
                <button type="submit" class="el-btn border border-amber-300 bg-amber-50 text-amber-900 hover:bg-amber-100">
                    + Tambah Percobaan
                </button>
            </form>
        @endif

        @if (!in_array($assignment->status, ['passed', 'excused'], true) && ($permissions ?? app(\App\Services\ELearning\ELearningPermissionService::class))->canExcuseAssignment(auth()->user(), $assignment))
            <button
                type="button"
                @click="window.dispatchEvent(new CustomEvent('el-excuse', { detail: { action: @js(route('e-learning-karyawan.assignments.excuse', $assignment)), participant: @js($title) } }))"
                class="el-btn border border-amber-300 bg-amber-50 text-amber-900 hover:bg-amber-100"
            >
                Tandai Kendala / Kecualikan
            </button>
        @endif
    </div>
</article>
