<x-app-layout>
    <x-slot name="visualTheme">elearning</x-slot>
    <x-slot name="pageClass">elearning-ui</x-slot>
    <x-slot name="header">
        <div class="flex flex-col gap-3 w-full max-w-7xl px-4 mx-auto sm:flex-row sm:items-center sm:justify-between sm:px-6">
            <div>
                <a href="{{ route('e-learning-karyawan.monitoring.index') }}" class="text-xs font-bold tracking-wide uppercase text-[#0B6B2E] hover:underline">
                    &larr; Kembali ke Monitoring
                </a>
                <p class="mt-1 text-xs font-semibold text-[#0D9488]">Profil Belajar Karyawan</p>
                <h1 class="text-xl font-bold tracking-tight text-slate-900 sm:text-2xl">{{ $employee->name }}</h1>
                <p class="mt-1 text-sm text-slate-600">
                    {{ strtoupper(str_replace('_', ' ', $employee->getRoleNames()->first() ?? 'staff')) }} &bull;
                    {{ $employee->division?->name ?: $employee->displayBranchName() }}
                </p>
            </div>
            <div class="flex flex-wrap items-center gap-2 shrink-0">
                <form method="GET" action="{{ route('e-learning-karyawan.monitoring.employee-export-csv', $employee) }}" class="flex flex-wrap items-center gap-1.5">
                    <label for="profile-export-periode" class="sr-only">Periode Bulan (YYYY-MM)</label>
                    <input id="profile-export-periode" name="periode" type="month" value="{{ request('periode') }}" class="el-input !min-h-[40px] !py-1.5 !text-xs w-36" title="Filter bulan tugas/selesai (opsional)">
                    <button type="submit" class="el-btn el-btn-secondary !min-h-[40px] !py-1.5 !text-xs">
                        Export CSV Profil
                    </button>
                </form>
                <a href="{{ route('e-learning-karyawan.monitoring.index') }}" class="el-btn el-btn-secondary shrink-0">
                    Daftar Monitoring
                </a>
            </div>
        </div>
    </x-slot>

    <main class="px-4 py-6 mx-auto space-y-6 max-w-7xl sm:px-6">
        @include('e-learning.components.ui-shell')

        @if (session('success'))
            <div role="status" class="p-4 text-sm font-medium border rounded-xl border-emerald-200 bg-emerald-50 text-[#0B6B2E]">{{ session('success') }}</div>
        @endif
        @if ($errors->any())
            <div role="alert" class="p-4 text-sm border rounded-xl border-rose-200 bg-rose-50 text-rose-800">{{ $errors->first() }}</div>
        @endif

        <section class="grid grid-cols-2 gap-3 lg:grid-cols-5">
            @foreach ([
                ['Total Assigned', $summary['totalAssigned'], 'text-slate-900'],
                ['Passed', $summary['passed'], 'text-[#0B6B2E]'],
                ['In Progress', $summary['inProgress'], 'text-[#0D9488]'],
                ['Overdue', $summary['overdue'], 'text-rose-700'],
                ['Rata-rata Post-Test', $summary['averagePostTestScore'] !== null ? number_format($summary['averagePostTestScore'], 1).'%' : '—', 'text-slate-900'],
            ] as [$label, $value, $valClass])
                <article class="p-4 el-card">
                    <p class="text-xs font-semibold tracking-wide uppercase text-slate-500">{{ $label }}</p>
                    <p class="mt-1 text-2xl font-bold tabular-nums {{ $valClass }}">{{ $value }}</p>
                </article>
            @endforeach
        </section>

        <section
            x-data="{
                viewMode: 'grouped',
                activeFilter: 'all',
                divisionId: '',
                matchesStandalone(meta) {
                    if (this.activeFilter === 'course' && meta.type !== 'course') return false;
                    if (this.activeFilter === 'module' && meta.type !== 'module') return false;
                    if (this.activeFilter === 'action' && !meta.needs_action) return false;
                    if (this.activeFilter === 'passed' && !meta.is_passed) return false;
                    if (this.divisionId !== '' && !meta.division_ids.includes(Number(this.divisionId))) return false;
                    return true;
                },
                matchesCourse(meta, anyChildNeedsAction, matchingChildDivisions) {
                    if (this.activeFilter === 'module') return false;
                    if (this.activeFilter === 'action' && !meta.needs_action && !anyChildNeedsAction) return false;
                    if (this.activeFilter === 'passed' && !meta.is_passed) return false;
                    if (this.divisionId !== '') {
                        const targetDiv = Number(this.divisionId);
                        if (!meta.division_ids.includes(targetDiv) && !matchingChildDivisions.includes(targetDiv)) return false;
                    }
                    return true;
                },
                matchesCourseChild(meta) {
                    if (this.activeFilter === 'action' && !meta.needs_action) return false;
                    if (this.divisionId !== '' && !meta.division_ids.includes(Number(this.divisionId))) return false;
                    return true;
                }
            }"
            class="space-y-4">
            <div class="flex flex-col gap-3 p-4 el-card sm:p-5">
                <div class="flex flex-col justify-between gap-3 lg:flex-row lg:items-center">
                    <div>
                        <h2 class="text-lg font-bold text-slate-900">Riwayat Penugasan</h2>
                        <p class="text-sm text-slate-600">Pantau progres per Event Besar maupun linimasa kronologis terbaru beserta percobaan tes dan log tontonan video.</p>
                    </div>

                    <div class="inline-flex p-1 border rounded-xl border-slate-200 bg-slate-50 shrink-0 self-start lg:self-auto" role="tablist" aria-label="Mode Tampilan Riwayat">
                        <button type="button"
                            @click="viewMode = 'grouped'"
                            :class="viewMode === 'grouped' ? 'bg-[#0B6B2E] text-white shadow-sm' : 'text-slate-600 hover:text-slate-900'"
                            class="px-3 py-1.5 text-xs font-semibold rounded-lg transition-colors duration-150">
                            Kelompokkan per Event Besar
                        </button>
                        <button type="button"
                            @click="viewMode = 'chronological'"
                            :class="viewMode === 'chronological' ? 'bg-[#0B6B2E] text-white shadow-sm' : 'text-slate-600 hover:text-slate-900'"
                            class="px-3 py-1.5 text-xs font-semibold rounded-lg transition-colors duration-150">
                            Semua Kronologis
                        </button>
                    </div>
                </div>

                <div class="flex flex-col justify-between gap-3 pt-3 border-t border-slate-100 lg:flex-row lg:items-center">
                    <div class="flex flex-wrap items-center gap-1.5">
                        @foreach ([
                            ['all', 'Semua'],
                            ['course', 'Event Besar'],
                            ['module', 'Modul Satuan'],
                            ['action', 'Perlu Tindakan'],
                            ['passed', 'Lulus'],
                        ] as [$filterKey, $filterLabel])
                            <button type="button"
                                @click="activeFilter = '{{ $filterKey }}'"
                                :class="activeFilter === '{{ $filterKey }}'
                                    ? 'border-[#0B6B2E] bg-emerald-50 text-[#0B6B2E]'
                                    : 'border-slate-200 bg-white text-slate-600 hover:border-slate-300 hover:text-slate-900'"
                                class="px-3 py-1.5 text-xs font-semibold border rounded-lg transition-colors duration-150">
                                {{ $filterLabel }}
                            </button>
                        @endforeach
                    </div>

                    <div class="w-full lg:w-64">
                        <select
                            data-el-select2
                            data-placeholder="Semua Divisi"
                            x-model="divisionId"
                            @change="divisionId = $event.target.value"
                            aria-label="Filter berdasarkan divisi"
                            class="w-full text-xs border rounded-lg border-slate-200 text-slate-700">
                            <option value="">Semua Divisi</option>
                            @foreach ($divisionOptions as $divId => $divName)
                                <option value="{{ $divId }}">{{ $divName }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>
            </div>

            @if ($assignments->isEmpty())
                <div class="p-10 text-sm text-center el-card text-slate-600">Belum ada riwayat penugasan E-Learning.</div>
            @else
                {{-- Mode 1: Grouped by Event Besar + Modul Satuan --}}
                <div x-show="viewMode === 'grouped'" class="space-y-5">
                    @foreach ($courseAssignments as $courseAssignment)
                        @php
                            $courseMeta = $assignmentFilterMeta[$courseAssignment->id];
                            $courseChildren = $childrenByParent->get($courseAssignment->id, collect());
                            $totalChildren = $courseChildren->count();
                            $passedChildren = $courseChildren->where('status', 'passed')->count();
                            $progressPct = $totalChildren > 0 ? (int) round(($passedChildren / $totalChildren) * 100) : ($courseAssignment->status === 'passed' ? 100 : 0);
                            $anyChildNeedsAction = $courseChildren->contains(fn ($c) => $assignmentFilterMeta[$c->id]['needs_action'] ?? false);
                            $childDivisionIds = $courseChildren->flatMap(fn ($c) => $assignmentFilterMeta[$c->id]['division_ids'] ?? [])->unique()->values()->all();
                            $branchTz = $timezoneResolver->resolveForAssignment($courseAssignment);
                            $tzShort = $timezoneResolver->shortLabel($branchTz);
                            $courseTitle = $courseAssignment->assignable?->title ?: 'Event Besar E-Learning';
                        @endphp
                        <article
                            x-data="{ openChildren: true }"
                            x-show="matchesCourse({{ \Illuminate\Support\Js::from($courseMeta) }}, {{ $anyChildNeedsAction ? 'true' : 'false' }}, {{ \Illuminate\Support\Js::from($childDivisionIds) }})"
                            class="p-5 space-y-4 el-card sm:p-6 {{ $courseAssignment->is_overdue ? 'border-l-4 border-l-rose-600' : 'border-l-4 border-l-[#0B6B2E]' }}">
                            <div class="flex flex-col justify-between gap-3 sm:flex-row sm:items-start">
                                <div class="space-y-2">
                                    <div class="flex flex-wrap items-center gap-1.5">
                                        @include('e-learning.components.status-badge', ['status' => $courseAssignment->status])
                                        <span class="px-2.5 py-1 text-xs font-semibold border rounded-lg border-emerald-200 bg-emerald-50 text-[#0B6B2E]">
                                            Event Besar &bull; {{ $totalChildren }} Modul
                                        </span>
                                        @if ($courseAssignment->is_overdue)
                                            <span class="px-2.5 py-1 text-xs font-bold border rounded-lg border-rose-200 bg-rose-50 text-rose-700">
                                                Overdue
                                            </span>
                                        @endif
                                    </div>
                                    <h3 class="text-base font-bold text-slate-900 sm:text-lg">{{ $courseTitle }}</h3>
                                    <p class="text-xs text-slate-500 tabular-nums">
                                        Ditugaskan {{ $courseAssignment->assigned_at?->format('d/m/Y') }} &bull;
                                        Tenggat {{ $courseAssignment->due_date ? $courseAssignment->due_date->copy()->setTimezone($branchTz)->format('d/m/Y H:i').' ('.$tzShort.')' : 'tanpa batas' }}
                                    </p>
                                </div>

                                <div class="flex flex-wrap items-center gap-2 shrink-0">
                                    @if ($courseAssignment->status === 'passed' && $courseAssignment->certificate_code)
                                        <a class="el-btn el-btn-gold" href="{{ route('e-learning-karyawan.certificates.download', $courseAssignment) }}">
                                            Sertifikat Event PDF
                                        </a>
                                    @endif
                                    <button type="button"
                                        @click="openChildren = !openChildren"
                                        class="el-btn el-btn-secondary text-xs">
                                        <span x-text="openChildren ? 'Sembunyikan Modul ({{ $totalChildren }})' : 'Lihat Modul ({{ $totalChildren }})'"></span>
                                    </button>
                                </div>
                            </div>

                            <div class="p-3.5 rounded-xl border border-slate-200/80 bg-slate-50/70 space-y-2">
                                <div class="flex flex-wrap items-center justify-between gap-2 text-xs tabular-nums">
                                    <span class="font-semibold text-slate-700">
                                        Progres Modul Event: {{ $passedChildren }}/{{ $totalChildren }} Lulus ({{ $progressPct }}%)
                                    </span>
                                    <span class="font-semibold {{ $courseAssignment->status === 'passed' ? 'text-[#0B6B2E]' : 'text-slate-700' }}">
                                        Nilai Rata-rata Event: {{ $courseAssignment->final_score !== null ? number_format($courseAssignment->final_score, 1).'%' : '—' }}
                                    </span>
                                </div>
                                <div class="w-full h-2 overflow-hidden rounded-full bg-slate-200">
                                    <div class="h-full transition-all duration-200 rounded-full bg-[#0B6B2E]" style="width: {{ $progressPct }}%"></div>
                                </div>
                            </div>

                            @if ($courseChildren->isNotEmpty())
                                <div x-show="openChildren" class="pl-3 space-y-3 border-l-2 border-emerald-200/80 sm:pl-4">
                                    @foreach ($courseChildren as $childAssignment)
                                        @php $childMeta = $assignmentFilterMeta[$childAssignment->id]; @endphp
                                        @include('e-learning.monitoring.partials.profile-assignment-card', [
                                            'assignment' => $childAssignment,
                                            'nested' => true,
                                            'alpineShow' => 'matchesCourseChild('.json_encode($childMeta).')',
                                        ])
                                    @endforeach
                                </div>
                            @endif
                        </article>
                    @endforeach

                    @if ($standaloneAssignments->isNotEmpty())
                        <div class="space-y-3" x-show="activeFilter !== 'course'">
                            @if ($courseAssignments->isNotEmpty())
                                <h3 class="text-sm font-bold tracking-wide uppercase text-slate-500">Modul Satuan</h3>
                            @endif
                            <div class="space-y-4">
                                @foreach ($standaloneAssignments as $assignment)
                                    @php $standaloneMeta = $assignmentFilterMeta[$assignment->id]; @endphp
                                    @include('e-learning.monitoring.partials.profile-assignment-card', [
                                        'assignment' => $assignment,
                                        'nested' => false,
                                        'alpineShow' => 'matchesStandalone('.json_encode($standaloneMeta).')',
                                    ])
                                @endforeach
                            </div>
                        </div>
                    @endif
                </div>

                {{-- Mode 2: Flat Chronological Latest-First --}}
                <div x-show="viewMode === 'chronological'" x-cloak class="space-y-4">
                    @foreach ($assignments as $assignment)
                        @php $flatMeta = $assignmentFilterMeta[$assignment->id]; @endphp
                        @include('e-learning.monitoring.partials.profile-assignment-card', [
                            'assignment' => $assignment,
                            'nested' => false,
                            'alpineShow' => 'matchesStandalone('.json_encode($flatMeta).')',
                        ])
                    @endforeach
                </div>
            @endif
        </section>
    </main>
</x-app-layout>
