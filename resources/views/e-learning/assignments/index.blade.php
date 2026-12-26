<x-app-layout>
    <x-slot name="visualTheme">elearning</x-slot>
    <x-slot name="pageClass">elearning-ui</x-slot>

    <x-slot name="header">
        <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
            <div>
                <p class="text-xs font-bold tracking-wider uppercase text-[#0B6B2E]">Manajemen Penugasan</p>
                <h1 class="mt-0.5 text-xl font-bold tracking-tight text-slate-900 sm:text-2xl">Penugasan &amp; Koreksi Esai</h1>
                <p class="mt-1 text-sm text-slate-600">
                    Kelola penugasan modul satuan/ulang untuk tim bawahan Anda serta pantau status penyelesaiannya.
                </p>
            </div>
            <a href="{{ route('e-learning-karyawan.assignments.create') }}" class="el-btn el-btn-primary shrink-0">
                + Buat Penugasan Baru
            </a>
        </div>
    </x-slot>

    <div class="px-4 py-6 mx-auto space-y-5 max-w-7xl sm:px-6" x-data="{ tab: 'assignments' }">
        @include('e-learning.components.ui-shell')

        @if (session('success'))
            <div class="p-4 text-sm font-medium border rounded-xl border-emerald-200 bg-emerald-50 text-[#0B6B2E]" role="status">
                {{ session('success') }}
            </div>
        @endif

        @if ($errors->any())
            <div class="p-4 text-sm border rounded-xl border-rose-200 bg-rose-50 text-rose-800" role="alert">
                <ul class="pl-5 space-y-1 list-disc">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        {{-- Workspace Tabs --}}
        <div class="flex flex-wrap gap-2">
            <button type="button" @click="tab = 'assignments'"
                :class="tab === 'assignments' ? 'bg-[#0B6B2E] text-white border-[#0B6B2E]' : 'bg-white text-slate-700 border-slate-200 hover:bg-slate-50'"
                class="px-4 py-2 text-sm font-semibold border rounded-xl min-h-[44px] transition">
                Riwayat Penugasan Modul
            </button>
            <button type="button" @click="tab = 'grading'"
                :class="tab === 'grading' ? 'bg-[#0B6B2E] text-white border-[#0B6B2E]' : 'bg-white text-slate-700 border-slate-200 hover:bg-slate-50'"
                class="px-4 py-2 text-sm font-semibold border rounded-xl min-h-[44px] transition">
                Antrean Koreksi Esai
                <span class="ml-1.5 px-2 py-0.5 text-xs rounded-full tabular-nums" :class="tab === 'grading' ? 'bg-white/20 text-white' : 'bg-amber-100 text-amber-800'">{{ $waitingReviewCount }}</span>
            </button>
        </div>

        <div x-show="tab === 'assignments'" class="space-y-4">
            {{-- Filter --}}
            <form method="GET" action="{{ route('e-learning-karyawan.assignments.index') }}" class="p-4 el-card sm:p-5">
                <div class="grid grid-cols-1 gap-3 sm:grid-cols-12">
                    <div class="sm:col-span-5">
                        <label for="search" class="block mb-1 text-xs font-semibold tracking-wide uppercase text-slate-500">Cari Peserta / Cabang</label>
                        <input id="search" name="search" type="text" value="{{ $filters['search'] ?? '' }}"
                            placeholder="Nama peserta atau cabang..." class="w-full el-input">
                    </div>
                    <div class="sm:col-span-5">
                        <label for="status" class="block mb-1 text-xs font-semibold tracking-wide uppercase text-slate-500">Status</label>
                        <select id="status" name="status" data-el-select2 data-placeholder="Semua Status" class="w-full el-select">
                            <option value="">Semua Status</option>
                            <option value="assigned" @selected(($filters['status'] ?? '') === 'assigned')>Assigned</option>
                            <option value="pre_test_pending" @selected(($filters['status'] ?? '') === 'pre_test_pending')>Pre-Test Pending</option>
                            <option value="in_progress" @selected(($filters['status'] ?? '') === 'in_progress')>In Progress</option>
                            <option value="post_test_pending" @selected(($filters['status'] ?? '') === 'post_test_pending')>Post-Test Pending</option>
                            <option value="waiting_essay_review" @selected(($filters['status'] ?? '') === 'waiting_essay_review')>Menunggu Koreksi Esai</option>
                            <option value="remedial" @selected(($filters['status'] ?? '') === 'remedial')>Remedial</option>
                            <option value="passed" @selected(($filters['status'] ?? '') === 'passed')>Passed</option>
                            <option value="failed" @selected(($filters['status'] ?? '') === 'failed')>Failed</option>
                            <option value="overdue" @selected(($filters['status'] ?? '') === 'overdue')>Overdue (Terlambat)</option>
                        </select>
                    </div>
                    <div class="flex items-end sm:col-span-2">
                        <button type="submit" class="w-full el-btn el-btn-primary">Filter</button>
                    </div>
                </div>
            </form>

            @if ($assignments->isEmpty())
                <div class="p-10 text-center el-card">
                    <p class="text-base font-semibold text-slate-800">Belum ada penugasan modul</p>
                    <p class="mt-1 text-sm text-slate-500">Klik tombol "+ Buat Penugasan Baru" untuk menugaskan modul ke tim bawahan Anda.</p>
                </div>
            @else
                <div class="grid grid-cols-1 gap-4 md:grid-cols-2 lg:grid-cols-3">
                    @foreach ($assignments as $assignment)
                        @php
                            $isStandalone = (int) $assignment->parent_assignment_key === 0;
                            $branchTz = $timezoneResolver->resolveForAssignment($assignment);
                            $tzShort = $timezoneResolver->shortLabel($branchTz);
                            $canCancel = $permissions->canCancelAssignment(auth()->user(), $assignment);
                            $canAddAttempt = $permissions->canResetAttempt(auth()->user(), $assignment);
                            $postTestAssessment = $assignment->assignable?->assessments?->firstWhere('type', 'post_test');
                            $effectiveMaxAttempts = $postTestAssessment ? $assignment->effectiveMaxAttempts($postTestAssessment) : null;
                            $extraAttempts = (int) $assignment->reset_count;
                        @endphp

                        <article class="flex flex-col justify-between p-5 el-card el-hover-lift {{ $assignment->is_overdue ? 'border-l-4 border-l-rose-600' : '' }}">
                            <div class="space-y-3">
                                <div class="flex flex-wrap items-center justify-between gap-2">
                                    <span class="px-2 py-0.5 text-[11px] font-bold tracking-wide uppercase border rounded-md {{ $isStandalone ? 'border-slate-200 bg-slate-50 text-slate-700' : 'border-emerald-200 bg-emerald-50 text-[#0B6B2E]' }}">
                                        {{ $isStandalone ? 'Penugasan Mandiri' : 'Distribusi Event Besar' }}
                                    </span>
                                    @include('e-learning.components.status-badge', ['status' => $assignment->status, 'size' => 'xs'])
                                </div>

                                <div class="flex flex-wrap items-center gap-1.5">
                                    @if ($isStandalone)
                                        <span class="px-2 py-0.5 text-xs font-semibold border rounded-md border-slate-200 bg-white text-slate-700 tabular-nums">
                                            Penugasan #{{ $assignment->assignment_sequence }}
                                        </span>
                                    @else
                                        <span class="px-2 py-0.5 text-xs font-semibold border rounded-md border-teal-200 bg-teal-50 text-[#0D9488]">
                                            Bagian Event
                                        </span>
                                    @endif
                                    @if ($assignment->is_overdue)
                                        <span class="px-2 py-0.5 text-xs font-semibold border rounded-md border-rose-200 bg-rose-50 text-rose-700">
                                            Overdue
                                        </span>
                                    @endif
                                </div>

                                <div>
                                    <h2 class="text-base font-bold leading-snug text-slate-900">
                                        <a href="{{ route('e-learning-karyawan.assignments.show', $assignment) }}" class="transition hover:text-[#0B6B2E]">
                                            {{ $assignment->assignable?->title ?? 'Modul' }}
                                        </a>
                                    </h2>
                                    <p class="mt-1 text-sm font-semibold text-slate-700">{{ $assignment->participant_name_snapshot }}</p>
                                    <p class="text-xs text-slate-500">
                                        {{ strtoupper($assignment->participant_role_snapshot) }} &bull;
                                        {{ $assignment->participant_branch_snapshot ?? 'Head Office' }}
                                    </p>
                                </div>

                                <dl class="grid grid-cols-2 gap-2 pt-3 text-xs border-t border-slate-100 tabular-nums">
                                    <div>
                                        <dt class="text-slate-500">Versi &amp; Percobaan</dt>
                                        <dd class="mt-0.5 font-semibold text-slate-800">
                                            v{{ $assignment->module_version_label }}
                                            @if ($effectiveMaxAttempts !== null)
                                                &bull; {{ (int) $assignment->attempt_count }}/{{ $effectiveMaxAttempts > 0 ? $effectiveMaxAttempts : '∞' }}
                                            @endif
                                            @if ($extraAttempts > 0)
                                                <span class="ml-1 px-1.5 py-0.5 text-[10px] font-bold rounded bg-emerald-50 text-[#0B6B2E] border border-emerald-200">+{{ $extraAttempts }} Tambahan</span>
                                            @endif
                                        </dd>
                                    </div>
                                    <div>
                                        <dt class="text-slate-500">Tenggat</dt>
                                        <dd class="mt-0.5 font-semibold {{ $assignment->is_overdue ? 'text-rose-700' : 'text-slate-800' }}">
                                            @if ($assignment->due_date)
                                                {{ $assignment->due_date->copy()->setTimezone($branchTz)->format('d/m/Y H:i') }} ({{ $tzShort }})
                                            @else
                                                Tanpa Batas
                                            @endif
                                        </dd>
                                    </div>
                                </dl>
                            </div>

                            <div class="pt-3 mt-3 space-y-2 border-t border-slate-100">
                                <a href="{{ route('e-learning-karyawan.assignments.show', $assignment) }}" class="w-full el-btn el-btn-secondary">
                                    Detail Batch &amp; Peserta
                                </a>

                                @if ($canAddAttempt)
                                    <form method="POST" action="{{ route('e-learning-karyawan.assignments.reset-attempt', $assignment) }}"
                                        data-el-confirm="Pilih jumlah tambahan percobaan untuk peserta {{ $assignment->participant_name_snapshot }} (riwayat attempt lama tetap tersimpan)."
                                        data-el-confirm-title="+ Tambah Percobaan"
                                        data-el-confirm-btn="+1 Tambah Percobaan"
                                        data-el-confirm-attempts="1"
                                        data-el-confirm-variant="primary">
                                        @csrf
                                        <button type="submit" class="w-full el-btn border border-amber-300 bg-amber-50 text-amber-900 hover:bg-amber-100">
                                            + Tambah Percobaan
                                        </button>
                                    </form>
                                @endif

                                @if ($canCancel)
                                    <form method="POST" action="{{ route('e-learning-karyawan.assignments.destroy', $assignment) }}"
                                        data-el-confirm="Batalkan dan hapus penugasan ini? Hanya dapat dilakukan sebelum peserta mulai mengerjakan."
                                        data-el-confirm-title="Batalkan Penugasan"
                                        data-el-confirm-btn="Ya, Batalkan"
                                        data-el-confirm-variant="danger">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="w-full px-3 py-2 text-xs font-semibold transition border rounded-xl border-rose-200 bg-rose-50 text-rose-700 hover:bg-rose-100 min-h-[44px]">
                                            Batalkan Penugasan
                                        </button>
                                    </form>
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

        <div x-show="tab === 'grading'" x-cloak class="p-6 el-card">
            <h2 class="text-base font-bold text-slate-900">Antrean Koreksi Esai &amp; Berkas</h2>
            <p class="mt-1 text-sm text-slate-600">
                Saat ini ada <strong class="tabular-nums">{{ $waitingReviewCount }}</strong> penugasan yang menunggu koreksi esai/berkas.
            </p>
            <a href="{{ route('e-learning-karyawan.grading.index') }}" class="inline-flex mt-4 el-btn el-btn-primary">Buka Antrean Penilaian</a>
        </div>
    </div>
</x-app-layout>
