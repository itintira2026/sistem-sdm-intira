<x-app-layout>
    <x-slot name="visualTheme">kpi</x-slot>
    <x-slot name="header">
        <div class="kpi-page-heading">
            <span class="kpi-heading-icon"><x-kpi.icon name="chart" /></span>
            <div class="min-w-0 flex-1">
                <h2 class="text-xl font-semibold leading-tight text-gray-800">KPI Tugas Tim</h2>
                <p class="mt-1 text-sm text-gray-500">Pantau progres tugas anggota dalam cakupan Anda.</p>
            </div>
        </div>
    </x-slot>

    <div class="py-6 sm:py-8">
        <div class="max-w-6xl px-4 mx-auto space-y-4 sm:px-6 lg:px-8">
            <div class="flex items-center justify-between p-3 bg-white border border-gray-200 rounded-xl">
                <a href="{{ route('tasks.team-drilldown', array_merge(request()->query(), ['month' => $prevMonth->month, 'year' => $prevMonth->year])) }}"
                   class="px-3 py-2 text-sm text-gray-700 bg-gray-100 rounded-lg hover:bg-gray-200">← Sebelumnya</a>
                <span class="font-semibold text-gray-800">{{ $monthLabel }}</span>
                <a href="{{ route('tasks.team-drilldown', array_merge(request()->query(), ['month' => $nextMonth->month, 'year' => $nextMonth->year])) }}"
                   class="px-3 py-2 text-sm text-gray-700 bg-gray-100 rounded-lg hover:bg-gray-200">Berikutnya →</a>
            </div>

            @if (count($groupOptions) > 1)
                <nav class="flex gap-2 p-1 bg-gray-100 rounded-xl" aria-label="Kelompok anggota KPI">
                    @foreach ($groupOptions as $key => $label)
                        @php
                            $tabQuery = array_merge(request()->query(), ['group' => $key, 'role' => 'all', 'page' => 1]);
                        @endphp
                        <a href="{{ route('tasks.team-drilldown', $tabQuery) }}"
                           @if ($group === $key) aria-current="page" @endif
                           class="flex-1 px-4 py-2 text-center text-sm font-medium rounded-lg transition {{ $group === $key ? 'bg-white text-teal-800 shadow-sm' : 'text-gray-600 hover:bg-white/70' }}">
                            {{ $label }}
                        </a>
                    @endforeach
                </nav>
            @else
                <div class="px-4 py-3 text-sm font-semibold text-gray-700 bg-white border border-gray-200 rounded-xl">
                    {{ $groupOptions[$group] }}
                </div>
            @endif

            <form method="GET" action="{{ route('tasks.team-drilldown') }}" class="flex flex-wrap items-end gap-3 p-4 bg-white border border-gray-200 rounded-xl">
                <input type="hidden" name="month" value="{{ $month }}">
                <input type="hidden" name="year" value="{{ $year }}">
                <input type="hidden" name="group" value="{{ $group }}">
                <div class="flex-1 min-w-[200px]">
                    <label for="search" class="block mb-1 text-xs font-medium text-gray-500">Cari anggota</label>
                    <input id="search" name="search" type="search" value="{{ request('search') }}" placeholder="Nama atau username" class="w-full border-gray-300 rounded-lg">
                </div>
                <div>
                    <label for="role" class="block mb-1 text-xs font-medium text-gray-500">Role</label>
                    <select id="role" name="role" class="border-gray-300 rounded-lg">
                        <option value="all" {{ $role === 'all' ? 'selected' : '' }}>Semua role di {{ $groupOptions[$group] }}</option>
                        @foreach ($roleOptions as $key => $label)
                            <option value="{{ $key }}" {{ $role === $key ? 'selected' : '' }}>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <button class="px-4 py-2 text-sm font-medium text-white bg-teal-600 rounded-lg hover:bg-teal-700">Terapkan</button>
            </form>

            <div class="overflow-hidden bg-white border border-gray-200 rounded-xl">
                @if ($rows->isEmpty())
                    <p class="p-8 text-sm text-center text-gray-500">Tidak ada anggota untuk filter ini.</p>
                @else
                    <div class="divide-y divide-gray-100">
                        @foreach ($rows as $row)
                            @php
                                $u = $row['user'];
                                $roles = $u->getRoleNames();
                                [$roleLabel, $roleColor] = match (true) {
                                    $roles->contains('korwil') => ['Korwil', 'bg-amber-100 text-amber-800'],
                                    $roles->contains('kadiv') => ['Kadiv', 'bg-blue-100 text-blue-800'],
                                    $roles->contains('manager') => ['AM', 'bg-sky-100 text-sky-800'],
                                    $roles->contains('fo') => ['FO', 'bg-teal-100 text-teal-800'],
                                    $roles->contains('staff') => ['Staff', 'bg-slate-100 text-slate-700'],
                                    default => ['Anggota', 'bg-gray-100 text-gray-700'],
                                };
                                $pct = $row['percentage'];
                                $scoreColor = $pct >= 80 ? 'text-green-700' : ($pct >= 50 ? 'text-amber-700' : 'text-red-700');
                            @endphp
                            <a href="{{ route('tasks.team-member-detail', ['user' => $u->id, 'month' => $month, 'year' => $year]) }}" class="flex items-center gap-3 p-4 transition hover:bg-gray-50 sm:px-5">
                                <div class="flex items-center justify-center w-10 h-10 text-xs font-semibold text-gray-600 bg-gray-100 rounded-full shrink-0">{{ strtoupper(substr($u->name, 0, 2)) }}</div>
                                <div class="flex-1 min-w-0">
                                    <div class="flex flex-wrap items-center gap-2">
                                        <p class="font-medium text-gray-800 truncate">{{ $u->name }}</p>
                                        <span class="px-2 py-0.5 text-[10px] font-semibold rounded-full {{ $roleColor }}">{{ $roleLabel }}</span>
                                        @if ($u->visibility_scope === 'preview')
                                            <span class="px-2 py-0.5 text-[10px] text-gray-500 bg-gray-100 rounded-full">Preview</span>
                                        @endif
                                    </div>
                                    <p class="text-xs text-gray-400 truncate">{{ $u->division?->name ?? $u->username }}</p>
                                </div>
                                <span class="text-right shrink-0">
                                    <span class="block text-[10px] font-medium uppercase tracking-wide text-gray-400">KPI Tugas</span>
                                    <span class="text-lg font-semibold {{ $scoreColor }}">{{ number_format($pct, 1) }}%</span>
                                </span>
                                <span class="text-gray-300">›</span>
                            </a>
                        @endforeach
                    </div>
                    @if ($paginator->hasPages())
                        <div class="p-4 border-t border-gray-100">{{ $paginator->links() }}</div>
                    @endif
                @endif
            </div>

            @if ($exportRoleOptions)
            <section class="p-4 bg-white border border-gray-200 rounded-xl">
                <h3 class="font-semibold text-gray-800">Ekspor data tugas</h3>
                <p class="mt-1 mb-3 text-xs text-gray-500">Pilih cakupan dan bentuk CSV yang diperlukan.</p>
                <form method="GET" action="{{ route('tasks.team-drilldown.export') }}" class="flex flex-wrap items-end gap-3">
                    <input type="hidden" name="month" value="{{ sprintf('%04d-%02d', $year, $month) }}">
                    <div><label class="block mb-1 text-xs text-gray-500">Role</label><select id="team-task-export-role" name="role" class="border-gray-300 rounded-lg">
                        @foreach ($exportRoleOptions as $key => $label)
                            <option value="{{ $key }}">{{ $label }}</option>
                        @endforeach
                    </select></div>
                    <div><label class="block mb-1 text-xs text-gray-500">Divisi tugas</label><select id="team-task-export-division" name="division_id" data-staff-division-id="{{ $staffExportDivisionId ?? '' }}" class="border-gray-300 rounded-lg">
                        <option value="">Semua divisi</option>
                        @foreach ($exportDivisions as $division)
                            @php
                                $hideForStaff = $staffExportDivisionId && array_key_first($exportRoleOptions) === 'staff' && (int) $division->id !== (int) $staffExportDivisionId;
                            @endphp
                            <option value="{{ $division->id }}" data-division-id="{{ $division->id }}" @if($hideForStaff) hidden disabled @endif>{{ $division->name }}</option>
                        @endforeach
                    </select></div>
                    <div><label class="block mb-1 text-xs text-gray-500">Format</label><select name="format" class="border-gray-300 rounded-lg"><option value="summary">Ringkasan tugas</option><option value="detail">Detail harian</option></select></div>
                    <button class="px-4 py-2 text-sm font-medium text-white bg-indigo-600 rounded-lg hover:bg-indigo-700">Unduh CSV</button>
                </form>
            </section>
            <script>
                (() => {
                    const role = document.getElementById('team-task-export-role');
                    const division = document.getElementById('team-task-export-division');
                    if (!role || !division) return;

                    const applyDivisionScope = () => {
                        const staffDivisionId = division.dataset.staffDivisionId;
                        const staffOnly = role.value === 'staff' && staffDivisionId !== '';
                        for (const option of division.options) {
                            const allowed = !staffOnly || option.value === '' || option.dataset.divisionId === staffDivisionId;
                            option.hidden = !allowed;
                            option.disabled = !allowed;
                        }
                        if (division.selectedOptions[0]?.disabled) division.value = '';
                    };

                    role.addEventListener('change', applyDivisionScope);
                    applyDivisionScope();
                })();
            </script>
            @endif
        </div>
    </div>
</x-app-layout>
