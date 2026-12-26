<x-app-layout>
    <x-slot name="visualTheme">elearning</x-slot>
    <x-slot name="pageClass">elearning-ui</x-slot>

    @php
        $viewMode = $viewMode ?? ($filters['view_mode'] ?? 'employee');
        $sort = $sort ?? ($filters['sort'] ?? 'priority');
        $activeScope = $filters['scope'] ?? '';
        $hasAdvancedFilters = collect(['korwil_id', 'division_id', 'branch_id', 'role', 'status', 'periode', 'search'])
            ->contains(fn ($key) => ! empty($filters[$key]));
        $cleanFilters = collect($filters)->filter(fn ($v) => $v !== null && $v !== '')->all();
        $baseQueryWithoutScope = collect($cleanFilters)->except(['scope', 'page'])->all();
        $baseQueryWithoutViewMode = collect($cleanFilters)->except(['view_mode', 'page'])->all();
        $exportParams = collect($cleanFilters)->except(['view_mode', 'sort', 'page'])->all();
        $viewer = auth()->user();

        $monitoringStatusLabels = [
            'assigned' => 'Belum Mulai',
            'pre_test_pending' => 'Sedang Berjalan',
            'in_progress' => 'Sedang Berjalan',
            'post_test_pending' => 'Sedang Berjalan',
            'waiting_essay_review' => 'Menunggu Koreksi',
            'remedial' => 'Remedial',
            'passed' => 'Lulus',
            'failed' => 'Gagal',
        ];

        $pageAssignmentsForBulk = $viewMode === 'assignment' && $assignments
            ? $assignments->getCollection()
            : collect($employees?->getCollection() ?? [])
                ->flatMap(fn ($emp) => $emp->eLearningAssignments)
                ->merge($orphanSnapshots ?? collect());

        $eligibleFailedIds = $pageAssignmentsForBulk
            ->filter(fn ($a) => $permissions->canResetAttempt($viewer, $a))
            ->pluck('id')
            ->unique()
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
            <div class="flex flex-wrap items-center gap-2 shrink-0">
                <a href="{{ route('e-learning-karyawan.monitoring.export-csv', array_merge($exportParams, ['mode' => 'summary'])) }}" class="el-btn el-btn-secondary !min-h-[40px] !py-1.5 !text-xs">
                    CSV Ringkasan
                </a>
                <a href="{{ route('e-learning-karyawan.monitoring.export-csv', array_merge($exportParams, ['mode' => 'detailed'])) }}" class="el-btn el-btn-secondary !min-h-[40px] !py-1.5 !text-xs">
                    CSV Rincian
                </a>
                <a href="{{ route('e-learning-karyawan.monitoring.export', $exportParams) }}" class="el-btn el-btn-secondary !min-h-[40px] !py-1.5 !text-xs">
                    Ekspor Excel
                </a>
            </div>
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

        {{-- View Mode Toggle + Quick Scope Pills + Sorting + Collapsible Filter Trigger --}}
        <section class="p-4 space-y-4 el-card sm:p-5">
            <div class="flex flex-col gap-3 xl:flex-row xl:items-center xl:justify-between">
                <div class="flex flex-wrap items-center gap-2.5">
                    {{-- View Mode Segmented Toggle --}}
                    <div class="inline-flex p-1 border rounded-xl border-slate-200 bg-slate-50 shrink-0" role="tablist" aria-label="Mode Tampilan Monitoring">
                        @foreach ([
                            'employee' => 'Per Karyawan',
                            'assignment' => 'Per Penugasan',
                        ] as $modeKey => $modeLabel)
                            @php
                                $modeUrl = route(
                                    'e-learning-karyawan.monitoring.index',
                                    array_merge($baseQueryWithoutViewMode, ['view_mode' => $modeKey])
                                );
                            @endphp
                            <a
                                href="{{ $modeUrl }}"
                                role="tab"
                                aria-selected="{{ $viewMode === $modeKey ? 'true' : 'false' }}"
                                class="px-3.5 py-1.5 text-xs font-semibold rounded-lg transition-colors duration-150 {{ $viewMode === $modeKey ? 'bg-[#0B6B2E] text-white shadow-sm' : 'text-slate-600 hover:text-slate-900' }}"
                            >
                                {{ $modeLabel }}
                            </a>
                        @endforeach
                    </div>

                    {{-- Quick Scope Pills --}}
                    <div class="flex flex-wrap gap-1.5">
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
                                class="px-3 py-1.5 text-xs font-semibold border rounded-xl min-h-[38px] inline-flex items-center transition {{ $activeScope === $scopeKey ? 'bg-emerald-50 text-[#0B6B2E] border-[#0B6B2E]' : 'bg-white text-slate-700 border-slate-200 hover:bg-slate-50' }}"
                            >
                                {{ $scopeLabel }}
                            </a>
                        @endforeach
                    </div>
                </div>

                <div class="flex flex-wrap items-center gap-2">
                    <span class="text-xs font-medium text-slate-500 tabular-nums">
                        @if ($viewMode === 'employee' && $employees)
                            {{ $employees->total() }} karyawan &bull; {{ $summary['total'] }} penugasan
                        @elseif ($assignments)
                            {{ $assignments->total() }} penugasan ditemukan
                        @endif
                    </span>

                    {{-- Sorting Selector --}}
                    <form method="GET" action="{{ route('e-learning-karyawan.monitoring.index') }}" class="inline-flex items-center">
                        @foreach (collect($cleanFilters)->except(['sort', 'page']) as $paramKey => $paramVal)
                            <input type="hidden" name="{{ $paramKey }}" value="{{ $paramVal }}">
                        @endforeach
                        <label for="monitoring-sort" class="sr-only">Urutkan</label>
                        <select
                            id="monitoring-sort"
                            name="sort"
                            onchange="this.form.submit()"
                            class="el-select !min-h-[38px] !py-1.5 !text-xs !pr-8"
                        >
                            <option value="priority" @selected($sort === 'priority')>Urutkan: Prioritas Tindakan</option>
                            <option value="name_asc" @selected($sort === 'name_asc')>Urutkan: Nama (A–Z)</option>
                            <option value="latest_activity" @selected($sort === 'latest_activity')>Urutkan: Aktivitas Terbaru</option>
                        </select>
                    </form>

                    <button
                        type="button"
                        @click="filtersOpen = !filtersOpen"
                        class="el-btn el-btn-secondary !min-h-[38px] !py-1.5 !text-xs"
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
                <input type="hidden" name="view_mode" value="{{ $viewMode }}">
                <input type="hidden" name="sort" value="{{ $sort }}">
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
                        @foreach (['assigned'=>'Belum Mulai','pre_test_pending'=>'Pre-Test Pending','in_progress'=>'Sedang Berjalan','post_test_pending'=>'Post-Test Pending','waiting_essay_review'=>'Menunggu Koreksi','remedial'=>'Remedial','passed'=>'Lulus','failed'=>'Gagal','overdue'=>'Terlambat'] as $key => $label)
                            <option value="{{ $key }}" @selected(($filters['status'] ?? '') === $key)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label for="periode" class="block mb-1 text-xs font-semibold text-slate-600">Periode Bulan</label>
                    <input id="periode" name="periode" type="month" value="{{ $filters['periode'] ?? '' }}" class="w-full el-input">
                </div>

                <div>
                    <label for="search" class="block mb-1 text-xs font-semibold text-slate-600">Cari Peserta / Materi / Cabang</label>
                    <input id="search" name="search" value="{{ $filters['search'] ?? '' }}" type="search" placeholder="Nama, judul materi, atau cabang" class="w-full el-input">
                </div>

                <div class="flex flex-wrap items-end gap-2">
                    <button type="submit" class="flex-1 el-btn el-btn-primary">Terapkan</button>
                    <a href="{{ route('e-learning-karyawan.monitoring.index', ['view_mode' => $viewMode]) }}" class="el-btn el-btn-secondary">Reset</a>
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
                <template x-for="id in selectedFailedIds" :key="id">
                    <input type="hidden" name="assignment_ids[]" :value="id">
                </template>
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

        {{-- ===================================================================== --}}
        {{-- MODE 1: PER KARYAWAN (Default — Scalable Employee-Grouped Accordion) --}}
        {{-- ===================================================================== --}}
        @if ($viewMode === 'employee')
            @if (($employees === null || $employees->isEmpty()) && ($orphanSnapshots ?? collect())->isEmpty())
                <section class="p-10 text-center el-card">
                    <h2 class="text-base font-bold text-slate-900">Tidak ada hasil</h2>
                    <p class="mt-1 text-sm text-slate-600">Coba ubah filter atau pilihan tab status di atas.</p>
                </section>
            @else
                <div class="space-y-3">
                    @foreach ($employees as $employee)
                        @php
                            $employeeAssignments = $employee->eLearningAssignments;
                            $rawRole = (string) ($employee->roles->first()?->name ?? 'staff');
                            $roleLabel = ['fo' => 'FO', 'manager' => 'Area Manager (AM)', 'korwil' => 'Korwil'][$rawRole] ?? strtoupper(str_replace('_', ' ', $rawRole));

                            $empBranches = $employee->branches;
                            if ($empBranches->isNotEmpty()) {
                                $isMgr = $empBranches->count() > 1 && $empBranches->contains(fn ($b) => (bool) ($b->pivot?->is_manager ?? false));
                                $empBranchName = $isMgr
                                    ? $empBranches->first()->name.' +'.($empBranches->count() - 1)
                                    : $empBranches->first()->name;
                            } else {
                                $empBranchName = $employee->division?->name ?: 'Head Office';
                            }

                            $empTotalCount = (int) ($employee->total_assignments_count ?? $employeeAssignments->count());
                            $empPassedCount = (int) ($employee->passed_assignments_count ?? 0);
                            $empOverdueCount = $employeeAssignments->filter(fn ($a) => $a->status !== 'passed' && $a->is_overdue)->count();
                            $empFailedCount = (int) ($employee->failed_assignments_count ?? 0);
                            $empWaitingCount = (int) ($employee->waiting_review_assignments_count ?? 0);
                            $empAvgScore = $employee->assignments_avg_final_score;
                            $empHasUrgent = $empFailedCount > 0 || $empOverdueCount > 0;
                            $empBorderClass = $empHasUrgent
                                ? 'border-l-4 border-l-rose-600'
                                : ($empWaitingCount > 0
                                    ? 'border-l-4 border-l-amber-500'
                                    : ($empTotalCount > 0 && $empPassedCount === $empTotalCount ? 'border-l-4 border-l-[#0B6B2E]' : 'border-l-4 border-l-[#0D9488]'));
                        @endphp

                        <article
                            x-data="{ open: false }"
                            class="overflow-hidden el-card {{ $empBorderClass }}"
                        >
                            <div class="flex flex-col gap-3.5 p-4 sm:p-5 lg:flex-row lg:items-center lg:justify-between">
                                <div class="min-w-0 space-y-1.5">
                                    <div class="flex flex-wrap items-center gap-2">
                                        <h2 class="text-base font-bold text-slate-900">{{ $employee->name }}</h2>
                                        <span class="px-2 py-0.5 text-[11px] font-semibold border rounded-md border-slate-200 bg-slate-50 text-slate-600 tabular-nums">
                                            {{ $empTotalCount }} Penugasan
                                        </span>
                                        @if ($empWaitingCount > 0)
                                            <span class="px-2 py-0.5 text-[11px] font-semibold border rounded-md border-amber-200 bg-amber-50 text-amber-800 tabular-nums">
                                                {{ $empWaitingCount }} Menunggu Koreksi
                                            </span>
                                        @endif
                                    </div>

                                    <p class="text-xs font-medium text-slate-500">
                                        {{ $roleLabel }} &bull; {{ $empBranchName }}
                                    </p>

                                    <div class="flex flex-wrap items-center gap-x-3 gap-y-1 pt-0.5 text-xs font-semibold tabular-nums">
                                        <span class="text-[#0B6B2E]">{{ $empPassedCount }} Lulus</span>
                                        <span class="text-slate-300">&bull;</span>
                                        <span class="{{ $empOverdueCount > 0 ? 'text-rose-700' : 'text-slate-500' }}">{{ $empOverdueCount }} Terlambat</span>
                                        <span class="text-slate-300">&bull;</span>
                                        <span class="{{ $empFailedCount > 0 ? 'text-rose-700' : 'text-slate-500' }}">{{ $empFailedCount }} Gagal</span>
                                        <span class="text-slate-300">&bull;</span>
                                        <span class="text-slate-700">
                                            Rata-rata Nilai:
                                            <strong class="{{ $empAvgScore !== null ? 'text-slate-900' : 'text-slate-400' }}">
                                                {{ $empAvgScore !== null ? number_format((float) $empAvgScore, 1).'%' : '—' }}
                                            </strong>
                                        </span>
                                    </div>
                                </div>

                                <div class="flex flex-wrap items-center gap-2 shrink-0">
                                    <a
                                        href="{{ route('e-learning-karyawan.monitoring.profile', $employee) }}"
                                        class="el-btn el-btn-secondary !min-h-[38px] !py-1.5 !px-3.5 !text-xs"
                                    >
                                        Profil Belajar
                                    </a>

                                    <button
                                        type="button"
                                        @click="open = !open"
                                        :aria-expanded="open.toString()"
                                        class="el-btn el-btn-secondary !min-h-[38px] !py-1.5 !px-3.5 !text-xs inline-flex items-center gap-1.5"
                                    >
                                        <span x-text="open ? 'Tutup Rincian' : 'Rincian Tugas ({{ $employeeAssignments->count() }})'">
                                            Rincian Tugas ({{ $employeeAssignments->count() }})
                                        </span>
                                        <svg class="w-4 h-4 transition-transform duration-150" :class="open ? 'rotate-180' : ''" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                                            <path fill-rule="evenodd" d="M5.23 7.21a.75.75 0 011.06.02L10 11.168l3.71-3.938a.75.75 0 111.08 1.04l-4.25 4.5a.75.75 0 01-1.08 0l-4.25-4.5a.75.75 0 01.02-1.06z" clip-rule="evenodd" />
                                        </svg>
                                    </button>
                                </div>
                            </div>

                            {{-- Lazy DOM Accordion: inner assignment rows only mount in browser DOM when expanded --}}
                            <template x-if="open">
                                <div class="border-t border-slate-100 bg-slate-50/60 divide-y divide-slate-200/70">
                                    @foreach ($employeeAssignments as $assignment)
                                        @php
                                            $itemTitle = $assignment->assignable?->title ?: $assignment->parent?->assignable?->title ?: 'Materi E-Learning';
                                            $isCourseItem = $assignment->assignable_type === \App\Models\ELearning\ELearningCourse::class;
                                            $branchTz = $timezoneResolver->resolveForAssignment($assignment);
                                            $tzShort = $timezoneResolver->shortLabel($branchTz);
                                            $canAddAttempt = $permissions->canResetAttempt($viewer, $assignment);
                                            $postTestAssessment = $assignment->assignable_type === \App\Models\ELearning\ELearningModule::class
                                                ? $assignment->assignable?->assessments?->firstWhere('type', 'post_test')
                                                : null;
                                            $effectiveMaxAttempts = $postTestAssessment ? $assignment->effectiveMaxAttempts($postTestAssessment) : null;
                                            $extraAttempts = (int) $assignment->reset_count;
                                            $isAssignmentOverdue = $assignment->status !== 'passed' && $assignment->is_overdue;
                                            $primaryStatusLabel = $monitoringStatusLabels[$assignment->status] ?? null;
                                        @endphp
                                        <div class="flex flex-col gap-3 px-4 py-3.5 sm:px-5 lg:flex-row lg:items-center lg:justify-between">
                                            <div class="min-w-0 space-y-1">
                                                <div class="flex flex-wrap items-center gap-2">
                                                    @if ($canAddAttempt)
                                                        <input
                                                            type="checkbox"
                                                            value="{{ $assignment->id }}"
                                                            :checked="selectedFailedIds.includes({{ $assignment->id }})"
                                                            @change="toggleFailed({{ $assignment->id }})"
                                                            aria-label="Pilih {{ $employee->name }} - {{ $itemTitle }} untuk + Tambah Percobaan"
                                                            class="w-4 h-4 rounded border-amber-400 text-[#0B6B2E] focus:ring-[#0B6B2E]"
                                                        >
                                                    @endif

                                                    @include('e-learning.components.status-badge', [
                                                        'status' => $assignment->status,
                                                        'label' => $primaryStatusLabel,
                                                        'size' => 'xs',
                                                    ])

                                                    @if ($isAssignmentOverdue)
                                                        <span data-overdue-badge class="px-2 py-0.5 text-[11px] font-bold border rounded-md border-rose-200 bg-rose-50 text-rose-700">
                                                            Terlambat
                                                        </span>
                                                    @endif

                                                    @if ($isCourseItem)
                                                        <span class="px-2 py-0.5 text-[11px] font-semibold border rounded-md border-emerald-200 bg-emerald-50 text-[#0B6B2E]">
                                                            Event Besar
                                                        </span>
                                                    @endif
                                                </div>

                                                <p class="text-sm font-semibold text-slate-900">{{ $itemTitle }}</p>
                                                @if ($assignment->parent?->assignable)
                                                    <p class="text-xs text-slate-500">Course: {{ $assignment->parent->assignable->title }}</p>
                                                @endif
                                            </div>

                                            <div class="flex flex-wrap items-center gap-3 lg:justify-end">
                                                <dl class="flex flex-wrap items-center gap-x-4 gap-y-1 text-xs tabular-nums">
                                                    <div>
                                                        <dt class="inline text-slate-500">Percobaan:</dt>
                                                        <dd class="inline font-semibold text-slate-800">
                                                            @if ($effectiveMaxAttempts !== null)
                                                                {{ (int) $assignment->attempt_count }}/{{ $effectiveMaxAttempts > 0 ? $effectiveMaxAttempts : '∞' }}
                                                            @else
                                                                #{{ $assignment->assignment_sequence }} &bull; v{{ $assignment->module_version_label }}
                                                            @endif
                                                            @if ($extraAttempts > 0)
                                                                <span class="ml-1 px-1.5 py-0.5 text-[10px] font-bold rounded bg-emerald-50 text-[#0B6B2E] border border-emerald-200">+{{ $extraAttempts }}</span>
                                                            @endif
                                                        </dd>
                                                    </div>

                                                    <div>
                                                        <dt class="inline text-slate-500">Tenggat:</dt>
                                                        <dd class="inline font-semibold {{ $isAssignmentOverdue ? 'text-rose-700' : 'text-slate-800' }}">
                                                            {{ $assignment->due_date ? $assignment->due_date->copy()->setTimezone($branchTz)->format('d/m/Y H:i').' ('.$tzShort.')' : 'Tanpa batas' }}
                                                        </dd>
                                                    </div>

                                                    <div>
                                                        <dt class="inline text-slate-500">PG:</dt>
                                                        <dd class="inline font-semibold text-slate-800">
                                                            {{ $assignment->pg_score !== null ? number_format($assignment->pg_score, 1).'%' : '—' }}
                                                        </dd>
                                                    </div>

                                                    <div>
                                                        <dt class="inline text-slate-500">Akhir:</dt>
                                                        <dd class="inline font-semibold {{ $assignment->status === 'passed' ? 'text-[#0B6B2E]' : 'text-slate-900' }}">
                                                            {{ $assignment->final_score !== null ? number_format($assignment->final_score, 1).'%' : '—' }}
                                                        </dd>
                                                    </div>
                                                </dl>

                                                @if ($canAddAttempt)
                                                    <form
                                                        method="POST"
                                                        action="{{ route('e-learning-karyawan.assignments.reset-attempt', $assignment) }}"
                                                        data-el-confirm="Pilih jumlah tambahan percobaan untuk {{ $employee->name }} pada {{ $itemTitle }} (riwayat attempt lama tetap tersimpan)."
                                                        data-el-confirm-title="+ Tambah Percobaan"
                                                        data-el-confirm-btn="+1 Tambah Percobaan"
                                                        data-el-confirm-attempts="1"
                                                        data-el-confirm-variant="primary"
                                                        class="shrink-0"
                                                    >
                                                        @csrf
                                                        <button type="submit" class="el-btn !min-h-[34px] !py-1 !px-3 !text-xs border border-amber-300 bg-amber-50 text-amber-900 hover:bg-amber-100">
                                                            + Tambah Percobaan
                                                        </button>
                                                    </form>
                                                @endif
                                            </div>
                                        </div>
                                    @endforeach

                                    <div class="flex items-center justify-end px-4 py-2.5 bg-white/80 sm:px-5">
                                        <a
                                            href="{{ route('e-learning-karyawan.monitoring.profile', $employee) }}"
                                            class="text-xs font-semibold text-[#0B6B2E] hover:underline"
                                        >
                                            Detail Belajar Lengkap &rarr;
                                        </a>
                                    </div>
                                </div>
                            </template>
                        </article>
                    @endforeach

                    {{-- Historical Snapshots for Deleted Users (if any match active filters on Page 1) --}}
                    @if (($orphanSnapshots ?? collect())->isNotEmpty())
                        <section x-data="{ openSnapshots: true }" class="overflow-hidden el-card border-l-4 border-l-slate-400">
                            <div class="flex flex-col gap-2 p-4 sm:p-5 sm:flex-row sm:items-center sm:justify-between">
                                <div>
                                    <div class="flex items-center gap-2">
                                        <h2 class="text-sm font-bold text-slate-800">Arsip Snapshot Peserta Terhapus</h2>
                                        <span class="px-2 py-0.5 text-[11px] font-semibold border rounded-md border-slate-200 bg-slate-100 text-slate-600 tabular-nums">
                                            {{ $orphanSnapshots->count() }} Penugasan Historis
                                        </span>
                                    </div>
                                    <p class="mt-0.5 text-xs text-slate-500">Riwayat penugasan untuk akun peserta yang telah dihapus dari sistem.</p>
                                </div>
                                <button
                                    type="button"
                                    @click="openSnapshots = !openSnapshots"
                                    class="el-btn el-btn-secondary !min-h-[36px] !py-1 !px-3 !text-xs self-start sm:self-auto"
                                >
                                    <span x-text="openSnapshots ? 'Sembunyikan Arsip' : 'Tampilkan Arsip'">Sembunyikan Arsip</span>
                                </button>
                            </div>

                            <template x-if="openSnapshots">
                                <div class="border-t border-slate-100 bg-slate-50/60 divide-y divide-slate-200/70">
                                    @foreach ($orphanSnapshots as $snapshotAssignment)
                                        @php
                                            $snapName = $snapshotAssignment->participant_name_snapshot ?: 'Peserta Terhapus';
                                            $snapRole = $snapshotAssignment->participant_role_snapshot ?: 'fo';
                                            $snapBranch = $snapshotAssignment->participant_branch_snapshot ?: $snapshotAssignment->assignedBranch?->name ?: 'Arsip';
                                            $snapTitle = $snapshotAssignment->assignable?->title ?: $snapshotAssignment->parent?->assignable?->title ?: 'Materi E-Learning';
                                            $snapOverdue = $snapshotAssignment->status !== 'passed' && $snapshotAssignment->is_overdue;
                                            $snapStatusLabel = $monitoringStatusLabels[$snapshotAssignment->status] ?? null;
                                        @endphp
                                        <div class="flex flex-col gap-2 px-4 py-3 sm:px-5 sm:flex-row sm:items-center sm:justify-between">
                                            <div class="space-y-1">
                                                <div class="flex flex-wrap items-center gap-1.5">
                                                    @include('e-learning.components.status-badge', [
                                                        'status' => $snapshotAssignment->status,
                                                        'label' => $snapStatusLabel,
                                                        'size' => 'xs',
                                                    ])
                                                    @if ($snapOverdue)
                                                        <span data-overdue-badge class="px-2 py-0.5 text-[11px] font-bold border rounded-md border-rose-200 bg-rose-50 text-rose-700">
                                                            Terlambat
                                                        </span>
                                                    @endif
                                                    <span class="px-2 py-0.5 text-[11px] font-semibold border rounded-md border-slate-200 bg-slate-100 text-slate-600">
                                                        Arsip Snapshot
                                                    </span>
                                                </div>
                                                <p class="text-sm font-bold text-slate-900">{{ $snapName }}</p>
                                                <p class="text-xs text-slate-500">
                                                    {{ strtoupper(str_replace('_', ' ', $snapRole)) }} &bull; {{ $snapBranch }} &bull; {{ $snapTitle }}
                                                </p>
                                            </div>
                                            <div class="text-xs font-semibold text-slate-700 tabular-nums">
                                                Nilai Akhir: {{ $snapshotAssignment->final_score !== null ? number_format($snapshotAssignment->final_score, 1).'%' : '—' }}
                                            </div>
                                        </div>
                                    @endforeach
                                </div>
                            </template>
                        </section>
                    @endif
                </div>

                @if ($employees)
                    <div class="pt-2">
                        {{ $employees->links() }}
                    </div>
                @endif
            @endif

        {{-- ===================================================================== --}}
        {{-- MODE 2: PER PENUGASAN (Assignment-Level Action-Priority Paginated)    --}}
        {{-- ===================================================================== --}}
        @else
            @if ($assignments === null || $assignments->isEmpty())
                <section class="p-10 text-center el-card">
                    <h2 class="text-base font-bold text-slate-900">Tidak ada hasil</h2>
                    <p class="mt-1 text-sm text-slate-600">Coba ubah filter atau pilihan tab status di atas.</p>
                </section>
            @else
                <div class="grid grid-cols-1 gap-4 md:grid-cols-2 xl:grid-cols-3">
                    @foreach ($assignments as $assignment)
                        @php
                            $participantName = $assignment->user?->name ?: $assignment->participant_name_snapshot;
                            $participantRole = $assignment->user?->roles?->first()?->name ?: $assignment->participant_role_snapshot;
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
                            $isAssignmentOverdue = $assignment->status !== 'passed' && $assignment->is_overdue;
                            $primaryStatusLabel = $monitoringStatusLabels[$assignment->status] ?? null;
                        @endphp
                        <article class="flex flex-col justify-between p-5 space-y-4 el-card el-hover-lift {{ ($assignment->status === 'failed' || $isAssignmentOverdue) ? 'border-l-4 border-l-rose-600' : ($assignment->status === 'waiting_essay_review' ? 'border-l-4 border-l-amber-500' : '') }}">
                            <div class="space-y-3">
                                <div class="flex flex-wrap items-center justify-between gap-2">
                                    <div class="flex items-center gap-2">
                                        @if ($canAddAttempt)
                                            <input
                                                type="checkbox"
                                                value="{{ $assignment->id }}"
                                                :checked="selectedFailedIds.includes({{ $assignment->id }})"
                                                @change="toggleFailed({{ $assignment->id }})"
                                                aria-label="Pilih {{ $participantName }} untuk + Tambah Percobaan"
                                                class="w-4 h-4 rounded border-amber-400 text-[#0B6B2E] focus:ring-[#0B6B2E]"
                                            >
                                        @endif
                                        @include('e-learning.components.status-badge', [
                                            'status' => $assignment->status,
                                            'label' => $primaryStatusLabel,
                                            'size' => 'xs',
                                        ])
                                    </div>
                                    <div class="flex flex-wrap items-center gap-1.5">
                                        @if (! $assignment->user)
                                            <span class="px-2 py-0.5 text-[11px] font-semibold border rounded-md border-slate-200 bg-slate-100 text-slate-600">
                                                Arsip Snapshot
                                            </span>
                                        @endif
                                        @if ($isAssignmentOverdue)
                                            <span data-overdue-badge class="px-2 py-0.5 text-[11px] font-bold border rounded-md border-rose-200 bg-rose-50 text-rose-700">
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
                                                #{{ $assignment->assignment_sequence }} &bull; v{{ $assignment->module_version_label }}
                                            @endif
                                        </dd>
                                    </div>
                                    <div>
                                        <dt class="text-slate-500">Tenggat</dt>
                                        <dd class="mt-0.5 font-semibold {{ $isAssignmentOverdue ? 'text-rose-700' : 'text-slate-800' }}">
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
                                    <form
                                        method="POST"
                                        action="{{ route('e-learning-karyawan.assignments.reset-attempt', $assignment) }}"
                                        data-el-confirm="Pilih jumlah tambahan percobaan untuk {{ $participantName }} (riwayat attempt lama tetap tersimpan)."
                                        data-el-confirm-title="+ Tambah Percobaan"
                                        data-el-confirm-btn="+1 Tambah Percobaan"
                                        data-el-confirm-attempts="1"
                                        data-el-confirm-variant="primary"
                                    >
                                        @csrf
                                        <button type="submit" class="w-full el-btn border border-amber-300 bg-amber-50 text-amber-900 hover:bg-amber-100">
                                            + Tambah Percobaan
                                        </button>
                                    </form>
                                @endif

                                @if ($assignment->user)
                                    <a class="w-full el-btn el-btn-secondary" href="{{ route('e-learning-karyawan.monitoring.profile', $assignment->user) }}">
                                        Profil Belajar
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
        @endif
    </main>
</x-app-layout>
