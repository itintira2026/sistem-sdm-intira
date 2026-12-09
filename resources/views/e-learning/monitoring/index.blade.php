<x-app-layout>
    <x-slot name="visualTheme">elearning</x-slot>
    <x-slot name="pageClass">elearning-ui</x-slot>

    @php
        $activeScope = $filters['scope'] ?? '';
        $hasAdvancedFilters = collect(['korwil_id', 'division_id', 'branch_id', 'role', 'status', 'search'])
            ->contains(fn ($key) => ! empty($filters[$key]));
        $baseQueryWithoutScope = collect($filters)->except('scope')->filter(fn ($v) => $v !== null && $v !== '')->all();
        $viewer = auth()->user();
        $eligibleFailedIds = $assignments->getCollection()
            ->filter(fn ($a) => $permissions->canResetAttempt($viewer, $a))
            ->pluck('id')
            ->values()
            ->all();
    @endphp

    <x-slot name="header">
        <div class="flex flex-col gap-3 w-full max-w-7xl px-4 mx-auto sm:flex-row sm:items-center sm:justify-between sm:px-6">
            <div>
                <p class="text-xs font-bold tracking-wider uppercase text-[#0B6B2E]">Laporan Pembelajaran</p>
                <h1 class="mt-0.5 text-xl font-bold tracking-tight text-slate-900 sm:text-2xl">Monitoring Tim &amp; Lapangan</h1>
                <p class="mt-1 text-sm text-slate-600">Pantau penugasan, progres, hasil, dan tenggat belajar dalam satu tampilan.</p>
            </div>
            <a href="{{ route('e-learning-karyawan.monitoring.export', $filters) }}" class="el-btn el-btn-secondary shrink-0">
                Ekspor Excel
            </a>
        </div>
    </x-slot>

    <main
        class="px-4 py-6 mx-auto space-y-5 max-w-7xl sm:px-6"
        x-data="{
            filtersOpen: {{ $hasAdvancedFilters ? 'true' : 'false' }},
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

        {{-- Action-Priority KPI Cards --}}
        <section class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-4">
            <article class="p-4 el-card border-l-4 border-l-rose-600">
                <p class="text-xs font-semibold tracking-wide uppercase text-slate-500">Perlu Tindakan</p>
                <p class="mt-1 text-2xl font-bold text-rose-700 tabular-nums">{{ $summary['needsAction'] }}</p>
                <p class="mt-0.5 text-xs text-slate-500 tabular-nums">
                    {{ $summary['overdue'] }} terlambat &bull; {{ $summary['failed'] }} gagal
                </p>
            </article>

            <article class="p-4 el-card border-l-4 border-l-amber-500">
                <p class="text-xs font-semibold tracking-wide uppercase text-slate-500">Menunggu Koreksi Esai</p>
                <p class="mt-1 text-2xl font-bold text-amber-700 tabular-nums">{{ $summary['waitingReview'] }}</p>
                <p class="mt-0.5 text-xs text-slate-500">
                    Menunggu penilaian manual supervisor
                </p>
            </article>

            <article class="p-4 el-card border-l-4 border-l-[#0D9488]">
                <p class="text-xs font-semibold tracking-wide uppercase text-slate-500">Sedang Berjalan</p>
                <p class="mt-1 text-2xl font-bold text-[#0D9488] tabular-nums">{{ $summary['inProgress'] }}</p>
                <p class="mt-0.5 text-xs text-slate-500 tabular-nums">
                    Dari total {{ $summary['total'] }} penugasan terfilter
                </p>
            </article>

            <article class="p-4 el-card border-l-4 border-l-[#0B6B2E]">
                <p class="text-xs font-semibold tracking-wide uppercase text-slate-500">Tingkat Kelulusan</p>
                <p class="mt-1 text-2xl font-bold text-[#0B6B2E] tabular-nums">
                    {{ $summary['passRate'] !== null ? number_format($summary['passRate'], 1).'%' : '—' }}
                </p>
                <p class="mt-0.5 text-xs text-slate-500 tabular-nums">
                    {{ $summary['passed'] }}/{{ $summary['total'] }} lulus &bull; Rata nilai {{ $summary['averageScore'] !== null ? number_format($summary['averageScore'], 1).'%' : '—' }}
                </p>
            </article>
        </section>

        {{-- Quick Toggle Pills + Collapsible Filter Trigger --}}
        <section class="p-4 space-y-4 el-card sm:p-5">
            <div class="flex flex-col gap-3 lg:flex-row lg:items-center lg:justify-between">
                <div class="flex flex-wrap gap-2">
                    @foreach ([
                        '' => 'Semua',
                        'active' => 'Tugas Aktif / Berjalan',
                        'history' => 'Riwayat Selesai / Terlewat',
                    ] as $scopeKey => $scopeLabel)
                        @php
                            $scopeUrl = route(
                                'e-learning-karyawan.monitoring.index',
                                $scopeKey !== '' ? array_merge($baseQueryWithoutScope, ['scope' => $scopeKey]) : $baseQueryWithoutScope
                            );
                        @endphp
                        <a
                            href="{{ $scopeUrl }}"
                            class="px-3.5 py-2 text-xs font-semibold border rounded-xl min-h-[40px] inline-flex items-center transition {{ $activeScope === $scopeKey ? 'bg-[#0B6B2E] text-white border-[#0B6B2E]' : 'bg-white text-slate-700 border-slate-200 hover:bg-slate-50' }}"
                        >
                            {{ $scopeLabel }}
                        </a>
                    @endforeach
                </div>

                <div class="flex items-center gap-2">
                    <span class="text-xs font-medium text-slate-500 tabular-nums">
                        {{ $assignments->total() }} penugasan ditemukan
                    </span>
                    <button
                        type="button"
                        @click="filtersOpen = !filtersOpen"
                        class="el-btn el-btn-secondary !min-h-[40px] !py-1.5 !text-xs"
                    >
                        <span x-text="filtersOpen ? 'Tutup Filter' : 'Filter Lanjutan'">Filter Lanjutan</span>
                        @if ($hasAdvancedFilters)
                            <span class="px-1.5 py-0.5 text-[10px] font-bold rounded-full bg-emerald-100 text-[#0B6B2E]">Aktif</span>
                        @endif
                    </button>
                </div>
            </div>

            {{-- Collapsible Filter Form --}}
            <form
                x-show="filtersOpen"
                x-transition.opacity.duration.150ms
                method="GET"
                action="{{ route('e-learning-karyawan.monitoring.index') }}"
                class="grid grid-cols-1 gap-3 pt-4 border-t border-slate-100 sm:grid-cols-2 lg:grid-cols-4"
            >
                @if ($activeScope !== '')
                    <input type="hidden" name="scope" value="{{ $activeScope }}">
                @endif

                @if ($isGlobalMonitor)
                    <div>
                        <label for="korwil_id" class="block mb-1 text-xs font-semibold text-slate-600">Korwil</label>
                        <select id="korwil_id" name="korwil_id" data-el-select2 data-placeholder="Semua Korwil" class="w-full el-select">
                            <option value="">Semua Korwil</option>
                            @foreach ($korwils as $korwil)
                                <option value="{{ $korwil->id }}" @selected(($filters['korwil_id'] ?? '') == $korwil->id)>{{ $korwil->name }}</option>
                            @endforeach
                        </select>
                    </div>
                @endif

                <div>
                    <label for="division_id" class="block mb-1 text-xs font-semibold text-slate-600">Divisi Materi / Course</label>
                    <select id="division_id" name="division_id" data-el-select2 data-placeholder="Semua Divisi" class="w-full el-select">
                        <option value="">Semua Divisi</option>
                        @foreach ($divisions as $division)
                            <option value="{{ $division->id }}" @selected(($filters['division_id'] ?? '') == $division->id)>{{ $division->name }}</option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label for="branch_id" class="block mb-1 text-xs font-semibold text-slate-600">Cabang</label>
                    <select id="branch_id" name="branch_id" data-el-select2 data-placeholder="Semua Cabang" class="w-full el-select">
                        <option value="">Semua Cabang</option>
                        @foreach ($branches as $branch)
                            <option value="{{ $branch->id }}" @selected(($filters['branch_id'] ?? '') == $branch->id)>{{ $branch->name }}</option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label for="role" class="block mb-1 text-xs font-semibold text-slate-600">Role Peserta</label>
                    <select id="role" name="role" data-el-select2 data-placeholder="Semua Role" class="w-full el-select">
                        <option value="">Semua Role</option>
                        @foreach ($roleOptions as $role)
                            <option value="{{ $role }}" @selected(($filters['role'] ?? '') === $role)>{{ ['fo' => 'FO', 'manager' => 'Area Manager (AM)', 'korwil' => 'Korwil'][$role] ?? strtoupper(str_replace('_', ' ', $role)) }}</option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label for="status" class="block mb-1 text-xs font-semibold text-slate-600">Status</label>
                    <select id="status" name="status" data-el-select2 data-placeholder="Semua Status" class="w-full el-select">
                        <option value="">Semua Status</option>
                        @foreach (['assigned'=>'Assigned','pre_test_pending'=>'Pre-Test Pending','in_progress'=>'In Progress','post_test_pending'=>'Post-Test Pending','waiting_essay_review'=>'Menunggu Penilaian','remedial'=>'Remedial','passed'=>'Lulus','failed'=>'Gagal','overdue'=>'Terlambat'] as $key => $label)
                            <option value="{{ $key }}" @selected(($filters['status'] ?? '') === $key)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="sm:col-span-2">
                    <label for="search" class="block mb-1 text-xs font-semibold text-slate-600">Cari Peserta / Materi / Cabang</label>
                    <input id="search" name="search" value="{{ $filters['search'] ?? '' }}" type="search" placeholder="Nama, judul materi, atau cabang" class="w-full el-input">
                </div>

                <div class="flex flex-wrap items-end gap-2">
                    <button type="submit" class="flex-1 el-btn el-btn-primary">Terapkan</button>
                    <a href="{{ route('e-learning-karyawan.monitoring.index') }}" class="el-btn el-btn-secondary">Reset</a>
                </div>
            </form>
        </section>

        {{-- Bulk + Tambah Percobaan Bar (rendered cleanly when eligible failed assignments exist on current page) --}}
        @if (! empty($eligibleFailedIds))
            <form
                id="bulk-reset-form"
                method="POST"
                action="{{ route('e-learning-karyawan.assignments.bulk-reset-attempt') }}"
                data-el-confirm="Pilih jumlah tambahan percobaan yang akan ditambahkan ke setiap penugasan gagal yang dipilih."
                data-el-confirm-title="Bulk + Tambah Percobaan"
                data-el-confirm-btn="+1 Tambah Percobaan"
                data-el-confirm-attempts="1"
                data-el-confirm-variant="primary"
                class="flex flex-col gap-3 p-4 border rounded-2xl border-amber-200 bg-amber-50/70 sm:flex-row sm:items-center sm:justify-between"
            >
                @csrf
                <div class="flex flex-wrap items-center gap-3">
                    <span class="text-sm font-bold text-amber-950 tabular-nums">
                        <span x-text="selectedFailedIds.length">0</span> / {{ count($eligibleFailedIds) }} penugasan gagal dipilih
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

        @if ($assignments->isEmpty())
            <section class="p-10 text-center el-card">
                <h2 class="text-base font-bold text-slate-900">Tidak ada hasil</h2>
                <p class="mt-1 text-sm text-slate-600">Coba ubah filter atau pilihan tab status di atas.</p>
            </section>
        @else
            <div class="grid grid-cols-1 gap-4 md:grid-cols-2 xl:grid-cols-3">
                @foreach ($assignments as $assignment)
                    @php
                        $participantName = $assignment->user?->name ?: $assignment->participant_name_snapshot;
                        $participantRole = $assignment->user?->getRoleNames()->first() ?: $assignment->participant_role_snapshot;
                        $branchName = $assignment->participant_branch_snapshot ?: $assignment->assignedBranch?->name ?: 'Head Office';
                        $itemTitle = $assignment->assignable?->title ?: $assignment->parent?->assignable?->title ?: 'Materi E-Learning';
                        $branchTz = $timezoneResolver->resolveForAssignment($assignment);
                        $tzShort = $timezoneResolver->shortLabel($branchTz);
                        $canAddAttempt = $permissions->canResetAttempt($viewer, $assignment);
                        $postTestAssessment = $assignment->assignable_type === \App\Models\ELearning\ELearningModule::class
                            ? $assignment->assignable?->assessments?->firstWhere('type', 'post_test')
                            : null;
                        $effectiveMaxAttempts = $postTestAssessment ? $assignment->effectiveMaxAttempts($postTestAssessment) : null;
                        $extraAttempts = (int) $assignment->reset_count;
                    @endphp
                    <article class="flex flex-col justify-between p-5 space-y-4 el-card el-hover-lift {{ $assignment->is_overdue ? 'border-l-4 border-l-rose-600' : ($assignment->status === 'waiting_essay_review' ? 'border-l-4 border-l-amber-500' : '') }}">
                        <div class="space-y-3">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <div class="flex items-center gap-2">
                                    @if ($canAddAttempt)
                                        <input
                                            type="checkbox"
                                            form="bulk-reset-form"
                                            name="assignment_ids[]"
                                            value="{{ $assignment->id }}"
                                            :checked="selectedFailedIds.includes({{ $assignment->id }})"
                                            @change="toggleFailed({{ $assignment->id }})"
                                            aria-label="Pilih {{ $participantName }} untuk + Tambah Percobaan"
                                            class="w-4 h-4 rounded border-amber-400 text-[#0B6B2E] focus:ring-[#0B6B2E]"
                                        >
                                    @endif
                                    @include('e-learning.components.status-badge', ['status' => $assignment->status, 'size' => 'xs'])
                                </div>
                                <div class="flex flex-wrap items-center gap-1.5">
                                    @if (!$assignment->user)
                                        <span class="px-2 py-0.5 text-[11px] font-semibold border rounded-md border-slate-200 bg-slate-100 text-slate-600">
                                            Arsip Snapshot
                                        </span>
                                    @endif
                                    @if ($assignment->is_overdue)
                                        <span class="px-2 py-0.5 text-[11px] font-bold border rounded-md border-rose-200 bg-rose-50 text-rose-700">
                                            Terlambat
                                        </span>
                                    @endif
                                </div>
                            </div>

                            <div>
                                <h2 class="text-base font-bold text-slate-900">{{ $participantName }}</h2>
                                <p class="text-xs font-medium text-slate-500">
                                    {{ strtoupper(str_replace('_', ' ', $participantRole)) }} &bull; {{ $branchName }}
                                </p>
                                <p class="mt-2.5 text-sm font-semibold text-slate-800">{{ $itemTitle }}</p>
                                @if ($assignment->parent?->assignable)
                                    <p class="mt-0.5 text-xs text-slate-500">Course: {{ $assignment->parent->assignable->title }}</p>
                                @endif
                            </div>

                            <dl class="grid grid-cols-2 gap-2.5 pt-3 text-xs border-t border-slate-100 tabular-nums">
                                <div>
                                    <dt class="text-slate-500">Percobaan &amp; Versi</dt>
                                    <dd class="mt-0.5 font-semibold text-slate-800">
                                        @if ($effectiveMaxAttempts !== null)
                                            Percobaan: {{ (int) $assignment->attempt_count }} / {{ $effectiveMaxAttempts > 0 ? $effectiveMaxAttempts : '∞' }}
                                            @if ($extraAttempts > 0)
                                                <span class="ml-1 px-1.5 py-0.5 text-[10px] font-bold rounded bg-emerald-50 text-[#0B6B2E] border border-emerald-200">+{{ $extraAttempts }} Tambahan</span>
                                            @endif
                                        @else
                                            #{{ $assignment->assignment_sequence }} &bull; v{{ $assignment->module_version }}
                                        @endif
                                    </dd>
                                </div>
                                <div>
                                    <dt class="text-slate-500">Tenggat</dt>
                                    <dd class="mt-0.5 font-semibold {{ $assignment->is_overdue ? 'text-rose-700' : 'text-slate-800' }}">
                                        {{ $assignment->due_date ? $assignment->due_date->copy()->setTimezone($branchTz)->format('d/m/Y H:i').' ('.$tzShort.')' : 'Tanpa batas' }}
                                    </dd>
                                </div>
                                <div>
                                    <dt class="text-slate-500">Skor PG</dt>
                                    <dd class="mt-0.5 font-semibold text-slate-800">{{ $assignment->pg_score !== null ? number_format($assignment->pg_score, 1).'%' : '—' }}</dd>
                                </div>
                                <div>
                                    <dt class="text-slate-500">Nilai Akhir</dt>
                                    <dd class="mt-0.5 font-semibold {{ $assignment->status === 'passed' ? 'text-[#0B6B2E]' : 'text-slate-800' }}">
                                        {{ $assignment->final_score !== null ? number_format($assignment->final_score, 1).'%' : '—' }}
                                    </dd>
                                </div>
                            </dl>
                        </div>

                        <div class="pt-3 space-y-2 border-t border-slate-100">
                            @if ($canAddAttempt)
                                <form method="POST" action="{{ route('e-learning-karyawan.assignments.reset-attempt', $assignment) }}"
                                    data-el-confirm="Pilih jumlah tambahan percobaan untuk {{ $participantName }} (riwayat attempt lama tetap tersimpan)."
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

                            @if ($assignment->user)
                                <a class="w-full el-btn el-btn-secondary" href="{{ route('e-learning-karyawan.monitoring.profile', $assignment->user) }}">
                                    Detail Belajar
                                </a>
                            @else
                                <span class="block w-full py-2.5 text-xs font-medium text-center border rounded-xl border-slate-200 bg-slate-50 text-slate-500">
                                    Akun Terhapus (Snapshot Historis)
                                </span>
                            @endif
                        </div>
                    </article>
                @endforeach
            </div>

            <div class="pt-2">
                {{ $assignments->links() }}
            </div>
        @endif
    </main>
</x-app-layout>
