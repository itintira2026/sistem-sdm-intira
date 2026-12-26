<x-app-layout>
    <x-slot name="visualTheme">elearning</x-slot>
    <x-slot name="pageClass">elearning-ui</x-slot>

    @php
        $viewer = auth()->user();
        $batchTitle = $assignment->assignable?->title ?? 'Penugasan E-Learning';
        $assignerName = $assignment->assigned_by_name_snapshot ?: ($assignment->assignedBy?->name ?? 'Supervisor');
        $assignerRole = strtoupper(str_replace('_', ' ', (string) ($assignment->assigned_by_role ?? 'hr')));
        $branchTz = $timezoneResolver->resolveForAssignment($assignment);
        $tzShort = $timezoneResolver->shortLabel($branchTz);

        $eligibleFailedIds = $participants->getCollection()
            ->filter(fn ($p) => $permissions->canResetAttempt($viewer, $p))
            ->pluck('id')
            ->values()
            ->all();
    @endphp

    <x-slot name="header">
        <div class="flex flex-col gap-3 w-full max-w-7xl px-4 mx-auto sm:flex-row sm:items-center sm:justify-between sm:px-6">
            <div>
                <a href="{{ route('e-learning-karyawan.assignments.index') }}" class="text-xs font-bold tracking-wide uppercase text-[#0B6B2E] hover:underline">
                    &larr; Kembali ke Manajemen Penugasan
                </a>
                <div class="flex flex-wrap items-center gap-2 mt-1">
                    <h1 class="text-xl font-bold tracking-tight text-slate-900 sm:text-2xl">{{ $batchTitle }}</h1>
                    <span class="px-2.5 py-0.5 text-xs font-semibold border rounded-lg border-slate-200 bg-slate-50 text-slate-700 tabular-nums">
                        v{{ $assignment->module_version_label }}
                    </span>
                    @if ($courseContext)
                        <span class="px-2.5 py-0.5 text-xs font-semibold border rounded-lg border-emerald-200 bg-emerald-50 text-[#0B6B2E]">
                            Event: {{ $courseContext->title }}
                        </span>
                    @endif
                </div>
                <p class="mt-1 text-xs text-slate-600 tabular-nums">
                    Pemberi Tugas: <strong class="text-slate-800">{{ $assignerName }}</strong> ({{ $assignerRole }}) &bull;
                    Tenggat:
                    @if ($assignment->due_date)
                        {{ $assignment->due_date->copy()->setTimezone($branchTz)->format('d/m/Y H:i') }} ({{ $tzShort }})
                    @else
                        Tanpa Batas
                    @endif
                </p>
            </div>

            <div class="flex flex-wrap gap-2 shrink-0">
                @if ($canAddLateJoiners && $courseContext)
                    <a href="{{ route('e-learning-karyawan.courses.show', $courseContext) }}" class="el-btn el-btn-primary">
                        + Tambah Peserta Susulan
                    </a>
                @endif
                <a href="{{ route('e-learning-karyawan.assignments.index') }}" class="el-btn el-btn-secondary">
                    Daftar Penugasan
                </a>
            </div>
        </div>
    </x-slot>

    <main
        class="px-4 py-6 mx-auto space-y-5 max-w-7xl sm:px-6"
        x-data="{
            eligibleFailedIds: @js($eligibleFailedIds),
            selectedFailedIds: [],
            toggleFailed(id) {
                id = Number(id);
                this.selectedFailedIds = this.selectedFailedIds.includes(id)
                    ? this.selectedFailedIds.filter(x => x !== id)
                    : [...this.selectedFailedIds, id];
            },
            selectAllFailed() {
                this.selectedFailedIds = [...this.eligibleFailedIds];
            }
        }"
    >
        @include('e-learning.components.ui-shell')

        @if (session('success'))
            <div role="status" class="p-4 text-sm font-medium border rounded-xl border-emerald-200 bg-emerald-50 text-[#0B6B2E]">
                {{ session('success') }}
            </div>
        @endif

        @if ($errors->any())
            <div role="alert" class="p-4 text-sm border rounded-xl border-rose-200 bg-rose-50 text-rose-800">
                {{ $errors->first() }}
            </div>
        @endif

        {{-- 6 Status KPI Pills --}}
        <section class="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-6">
            @foreach ([
                ['Total Peserta', $kpis['total'], 'border-l-slate-500 text-slate-900'],
                ['Belum Mulai', $kpis['unstarted'], 'border-l-slate-400 text-slate-700'],
                ['Sedang Belajar', $kpis['learning'], 'border-l-[#0D9488] text-[#0D9488]'],
                ['Under Review', $kpis['review'], 'border-l-amber-500 text-amber-700'],
                ['Lulus', $kpis['passed'], 'border-l-[#0B6B2E] text-[#0B6B2E]'],
                ['Gagal', $kpis['failed'], 'border-l-rose-600 text-rose-700'],
            ] as [$kpiLabel, $kpiVal, $kpiStyle])
                <article class="p-3.5 el-card border-l-4 {{ $kpiStyle }}">
                    <p class="text-[11px] font-semibold tracking-wide uppercase text-slate-500">{{ $kpiLabel }}</p>
                    <p class="mt-1 text-xl font-bold tabular-nums">{{ $kpiVal }}</p>
                </article>
            @endforeach
        </section>

        {{-- Filter Bar --}}
        <form method="GET" action="{{ route('e-learning-karyawan.assignments.show', $assignment) }}" class="p-4 el-card sm:p-5">
            <div class="grid grid-cols-1 gap-3 sm:grid-cols-12">
                <div class="sm:col-span-4">
                    <label for="search" class="block mb-1 text-xs font-semibold text-slate-600">Cari Peserta / Cabang</label>
                    <input id="search" name="search" type="search" value="{{ $filters['search'] ?? '' }}" placeholder="Nama atau cabang..." class="w-full el-input">
                </div>

                <div class="sm:col-span-3">
                    <label for="branch_id" class="block mb-1 text-xs font-semibold text-slate-600">Cabang</label>
                    <select id="branch_id" name="branch_id" data-el-select2 data-placeholder="Semua Cabang" class="w-full el-select">
                        <option value="">Semua Cabang</option>
                        @foreach ($branches as $branch)
                            <option value="{{ $branch->id }}" @selected(($filters['branch_id'] ?? '') == $branch->id)>{{ $branch->name }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="sm:col-span-3">
                    <label for="status" class="block mb-1 text-xs font-semibold text-slate-600">Status</label>
                    <select id="status" name="status" data-el-select2 data-placeholder="Semua Status" class="w-full el-select">
                        <option value="">Semua Status</option>
                        @foreach ([
                            'assigned' => 'Belum Mulai',
                            'pre_test_pending' => 'Pre-Test Pending',
                            'in_progress' => 'Sedang Belajar',
                            'post_test_pending' => 'Post-Test Pending',
                            'waiting_essay_review' => 'Under Review',
                            'remedial' => 'Remedial',
                            'passed' => 'Lulus',
                            'failed' => 'Gagal',
                            'overdue' => 'Terlambat',
                        ] as $key => $label)
                            <option value="{{ $key }}" @selected(($filters['status'] ?? '') === $key)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="flex items-end gap-2 sm:col-span-2">
                    <button type="submit" class="flex-1 el-btn el-btn-primary">Filter</button>
                    <a href="{{ route('e-learning-karyawan.assignments.show', $assignment) }}" class="el-btn el-btn-secondary">Reset</a>
                </div>
            </div>
        </form>

        {{-- Bulk + Tambah Percobaan Bar --}}
        @if (! empty($eligibleFailedIds))
            <form
                id="batch-bulk-reset-form"
                method="POST"
                action="{{ route('e-learning-karyawan.assignments.bulk-reset-attempt') }}"
                data-el-confirm="Pilih jumlah tambahan percobaan yang akan ditambahkan ke setiap peserta gagal yang dipilih."
                data-el-confirm-title="Bulk + Tambah Percobaan"
                data-el-confirm-btn="+1 Tambah Percobaan"
                data-el-confirm-attempts="1"
                data-el-confirm-variant="primary"
                class="flex flex-col gap-3 p-4 border rounded-2xl border-amber-200 bg-amber-50/70 sm:flex-row sm:items-center sm:justify-between"
            >
                @csrf
                <template x-for="id in selectedFailedIds" :key="id">
                    <input type="hidden" name="assignment_ids[]" :value="id">
                </template>
                <div class="flex flex-wrap items-center gap-3">
                    <span class="text-sm font-bold text-amber-950 tabular-nums">
                        <span x-text="selectedFailedIds.length">0</span> / {{ count($eligibleFailedIds) }} peserta gagal dipilih
                    </span>
                    <button type="button" @click="selectAllFailed()" class="text-xs font-semibold text-[#0B6B2E] hover:underline">
                        Pilih Semua Gagal
                    </button>
                    <button type="button" x-show="selectedFailedIds.length > 0" @click="selectedFailedIds = []" class="text-xs font-semibold text-rose-700 hover:underline">
                        Batal Pilih
                    </button>
                </div>
                <button
                    type="submit"
                    :disabled="selectedFailedIds.length === 0"
                    class="el-btn border border-amber-300 bg-white text-amber-900 hover:bg-amber-100 disabled:opacity-50 disabled:cursor-not-allowed shrink-0"
                >
                    + Tambah Percobaan Terpilih
                </button>
            </form>
        @endif

        {{-- Participants Table --}}
        <section class="overflow-hidden el-card">
            @if ($participants->isEmpty())
                <div class="p-10 text-center">
                    <p class="text-base font-semibold text-slate-800">Tidak ada peserta ditemukan</p>
                    <p class="mt-1 text-sm text-slate-500">Coba ubah filter status, cabang, atau kata kunci pencarian.</p>
                </div>
            @else
                <div class="overflow-x-auto">
                    <table class="min-w-full text-sm divide-y divide-slate-200">
                        <thead class="bg-slate-50 text-xs font-semibold tracking-wide uppercase text-slate-500">
                            <tr>
                                <th class="px-4 py-3 text-left">Peserta</th>
                                <th class="px-4 py-3 text-left">Status &amp; Tenggat</th>
                                <th class="px-4 py-3 text-left">Percobaan</th>
                                <th class="px-4 py-3 text-left">Skor (PG / Esai / Akhir)</th>
                                <th class="px-4 py-3 text-right">Aksi Cepat</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 bg-white">
                            @foreach ($participants as $participant)
                                @php
                                    $pName = $participant->user?->name ?: $participant->participant_name_snapshot;
                                    $pRole = $participant->user?->roles?->first()?->name ?: $participant->participant_role_snapshot;
                                    $pBranch = $participant->participant_branch_snapshot ?: $participant->assignedBranch?->name ?: 'Head Office';
                                    $pTz = $timezoneResolver->resolveForAssignment($participant);
                                    $pTzShort = $timezoneResolver->shortLabel($pTz);
                                    $pOverdue = ! in_array($participant->status, ['passed', 'excused'], true) && $participant->is_overdue;

                                    $latestAttempt = $participant->attempts->first();
                                    $waitingAttempt = $participant->attempts->firstWhere('status', 'waiting_review');

                                    $canInspect = $latestAttempt !== null && $permissions->canViewLearnerProfile($viewer, $participant);
                                    $canGrade = $participant->status === 'waiting_essay_review'
                                        && $waitingAttempt !== null
                                        && $permissions->canGradeAssignment($viewer, $participant);
                                    $canReset = $permissions->canResetAttempt($viewer, $participant);
                                    $canExcuse = ! in_array($participant->status, ['passed', 'excused'], true)
                                        && $permissions->canExcuseAssignment($viewer, $participant);
                                    $canCancel = $permissions->canCancelAssignment($viewer, $participant);

                                    $postTestAssessment = $participant->assignable instanceof \App\Models\ELearning\ELearningModule
                                        ? $participant->assignable->assessments?->firstWhere('type', 'post_test')
                                        : null;
                                    $effectiveMax = $postTestAssessment ? $participant->effectiveMaxAttempts($postTestAssessment) : null;
                                @endphp
                                <tr class="hover:bg-slate-50/70">
                                    <td class="px-4 py-3.5 align-top">
                                        <div class="flex items-start gap-2.5">
                                            @if ($canReset)
                                                <input
                                                    type="checkbox"
                                                    value="{{ $participant->id }}"
                                                    :checked="selectedFailedIds.includes({{ $participant->id }})"
                                                    @change="toggleFailed({{ $participant->id }})"
                                                    aria-label="Pilih {{ $pName }}"
                                                    class="mt-1 w-4 h-4 rounded border-amber-400 text-[#0B6B2E] focus:ring-[#0B6B2E]"
                                                >
                                            @endif
                                            <div>
                                                @if ($participant->user)
                                                    <a href="{{ route('e-learning-karyawan.monitoring.profile', $participant->user) }}" class="font-bold text-slate-900 hover:text-[#0B6B2E] hover:underline">
                                                        {{ $pName }}
                                                    </a>
                                                @else
                                                    <span class="font-bold text-slate-700">{{ $pName }}</span>
                                                @endif
                                                <p class="text-xs text-slate-500">
                                                    {{ strtoupper(str_replace('_', ' ', (string) $pRole)) }} &bull; {{ $pBranch }}
                                                </p>
                                            </div>
                                        </div>
                                    </td>

                                    <td class="px-4 py-3.5 align-top space-y-1">
                                        <div class="flex flex-wrap items-center gap-1.5">
                                            @include('e-learning.components.status-badge', [
                                                'status' => $participant->status,
                                                'label' => $participant->status === 'waiting_essay_review' ? 'Under Review' : null,
                                                'size' => 'xs',
                                            ])
                                            @if ($pOverdue)
                                                <span class="px-2 py-0.5 text-[11px] font-bold border rounded-md border-rose-200 bg-rose-50 text-rose-700">
                                                    Terlambat
                                                </span>
                                            @endif
                                        </div>
                                        <p class="text-xs tabular-nums {{ $pOverdue ? 'text-rose-700 font-semibold' : 'text-slate-500' }}">
                                            {{ $participant->due_date ? $participant->due_date->copy()->setTimezone($pTz)->format('d/m/Y H:i').' '.$pTzShort : 'Tanpa batas' }}
                                        </p>
                                        @if ($participant->last_video_error_at)
                                            <p class="text-[11px] font-medium text-rose-700 tabular-nums">
                                                Kendala video tercatat {{ $participant->last_video_error_at->copy()->setTimezone($pTz)->format('d M Y H:i') }}
                                                @if ($participant->due_date)
                                                    — {{ $participant->last_video_error_at->lt($participant->due_date) ? 'sebelum tenggat' : 'setelah tenggat' }} {{ $participant->due_date->copy()->setTimezone($pTz)->format('d M Y') }}
                                                @endif
                                            </p>
                                        @endif
                                        @if ($participant->status === 'excused' && $participant->excused_reason)
                                            <p class="text-[11px] text-amber-900 bg-amber-50 border border-amber-200 rounded px-2 py-1">
                                                {{ $participant->excused_reason }}
                                                @if ($participant->excused_by_name_snapshot)
                                                    <span class="block text-[10px] text-amber-700">Oleh {{ $participant->excused_by_name_snapshot }} &bull; {{ $participant->excused_at?->copy()->setTimezone($pTz)->format('d/m/Y H:i') }}</span>
                                                @endif
                                            </p>
                                        @endif
                                    </td>

                                    <td class="px-4 py-3.5 align-top text-xs tabular-nums text-slate-700">
                                        <span class="font-semibold text-slate-900">
                                            {{ (int) $participant->attempt_count }} / {{ $effectiveMax !== null ? ($effectiveMax > 0 ? $effectiveMax : '∞') : '—' }}
                                        </span>
                                        @if ((int) $participant->reset_count > 0)
                                            <span class="block text-[11px] font-semibold text-[#0B6B2E]">+{{ (int) $participant->reset_count }} Tambahan</span>
                                        @endif
                                    </td>

                                    <td class="px-4 py-3.5 align-top text-xs tabular-nums text-slate-700">
                                        <div>PG: <strong>{{ $participant->pg_score !== null ? number_format($participant->pg_score, 1).'%' : '—' }}</strong></div>
                                        <div>Esai: <strong>{{ $participant->essay_score !== null ? number_format($participant->essay_score, 1).'%' : '—' }}</strong></div>
                                        <div>
                                            Akhir:
                                            <strong class="{{ $participant->status === 'passed' ? 'text-[#0B6B2E]' : 'text-slate-900' }}">
                                                {{ $participant->final_score !== null ? number_format($participant->final_score, 1).'%' : '—' }}
                                            </strong>
                                        </div>
                                    </td>

                                    <td class="px-4 py-3.5 align-top text-right">
                                        <div class="flex flex-wrap items-center justify-end gap-1.5">
                                            @if ($canInspect)
                                                <a
                                                    href="{{ route('e-learning-karyawan.monitoring.attempt', $latestAttempt) }}"
                                                    class="el-btn el-btn-secondary !min-h-[36px] !py-1 !px-3 !text-xs"
                                                >
                                                    Lihat Jawaban
                                                </a>
                                            @endif

                                            @if ($canGrade)
                                                <a
                                                    href="{{ route('e-learning-karyawan.grading.show', $waitingAttempt) }}"
                                                    class="el-btn el-btn-primary !min-h-[36px] !py-1 !px-3 !text-xs"
                                                >
                                                    Koreksi Esai
                                                </a>
                                            @endif

                                            @if ($canReset)
                                                <form
                                                    method="POST"
                                                    action="{{ route('e-learning-karyawan.assignments.reset-attempt', $participant) }}"
                                                    data-el-confirm="Pilih jumlah tambahan percobaan untuk {{ $pName }}."
                                                    data-el-confirm-title="+ Tambah Percobaan"
                                                    data-el-confirm-btn="+1 Tambah Percobaan"
                                                    data-el-confirm-attempts="1"
                                                    data-el-confirm-variant="primary"
                                                >
                                                    @csrf
                                                    <button type="submit" class="el-btn !min-h-[36px] !py-1 !px-3 !text-xs border border-amber-300 bg-amber-50 text-amber-900 hover:bg-amber-100">
                                                        + Tambah Percobaan
                                                    </button>
                                                </form>
                                            @endif

                                            @if ($canExcuse)
                                                <button
                                                    type="button"
                                                    @click="window.dispatchEvent(new CustomEvent('el-excuse', { detail: { action: @js(route('e-learning-karyawan.assignments.excuse', $participant)), participant: @js($pName) } }))"
                                                    class="el-btn !min-h-[36px] !py-1 !px-3 !text-xs border border-amber-300 bg-amber-50 text-amber-900 hover:bg-amber-100"
                                                >
                                                    Tandai Kendala / Kecualikan
                                                </button>
                                            @endif

                                            @if ($canCancel)
                                                <form
                                                    method="POST"
                                                    action="{{ route('e-learning-karyawan.assignments.destroy', $participant) }}"
                                                    data-el-confirm="Batalkan penugasan untuk {{ $pName }}?"
                                                    data-el-confirm-title="Batalkan Penugasan"
                                                    data-el-confirm-btn="Ya, Batalkan"
                                                    data-el-confirm-variant="danger"
                                                >
                                                    @csrf
                                                    @method('DELETE')
                                                    <button type="submit" class="el-btn !min-h-[36px] !py-1 !px-3 !text-xs border border-rose-200 bg-rose-50 text-rose-700 hover:bg-rose-100">
                                                        Batalkan
                                                    </button>
                                                </form>
                                            @endif
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                @if ($participants->hasPages())
                    <div class="p-4 border-t border-slate-100">
                        {{ $participants->links() }}
                    </div>
                @endif
            @endif
        </section>
    </main>
</x-app-layout>
