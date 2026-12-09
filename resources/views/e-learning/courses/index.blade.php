<x-app-layout>
    <x-slot name="visualTheme">elearning</x-slot>
    <x-slot name="pageClass">elearning-ui</x-slot>

    <x-slot name="header">
        <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
            <div>
                <p class="text-xs font-bold tracking-wider uppercase text-[#0B6B2E]">Program Lintas Divisi</p>
                <h1 class="mt-0.5 text-xl font-bold tracking-tight text-slate-900 sm:text-2xl">Event / Course Besar</h1>
                <p class="mt-1 text-sm text-slate-600">
                    Program pelatihan lintas divisi yang diinisiasi HR/Superadmin dengan pemilihan modul oleh masing-masing Kadiv.
                </p>
            </div>
            @if ($canManageEvents)
                <a href="{{ route('e-learning-karyawan.courses.create') }}" class="el-btn el-btn-primary shrink-0">
                    + Buat Event Besar
                </a>
            @endif
        </div>
    </x-slot>

    <div class="px-4 py-6 mx-auto space-y-5 max-w-7xl sm:px-6">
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

        {{-- Filter Bar --}}
        <form method="GET" action="{{ route('e-learning-karyawan.courses.index') }}" class="p-4 el-card sm:p-5">
            <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-12">
                <div class="lg:col-span-4">
                    <label for="search" class="block mb-1 text-xs font-semibold tracking-wide uppercase text-slate-500">Cari Event</label>
                    <input id="search" name="search" type="text" value="{{ $filters['search'] ?? '' }}"
                        placeholder="Judul atau deskripsi event..." class="w-full el-input">
                </div>

                <div class="lg:col-span-3">
                    <label for="status" class="block mb-1 text-xs font-semibold tracking-wide uppercase text-slate-500">Status</label>
                    <select id="status" name="status" data-el-select2 data-no-search class="w-full el-select">
                        <option value="">Semua Status</option>
                        <option value="draft" @selected(($filters['status'] ?? '') === 'draft')>Draft</option>
                        <option value="published" @selected(($filters['status'] ?? '') === 'published')>Published</option>
                        <option value="archived" @selected(($filters['status'] ?? '') === 'archived')>Archived</option>
                    </select>
                </div>

                <div class="lg:col-span-3">
                    <label for="target_role" class="block mb-1 text-xs font-semibold tracking-wide uppercase text-slate-500">Target Role</label>
                    <select id="target_role" name="target_role" data-el-select2 data-placeholder="Semua Role" class="w-full el-select">
                        <option value="">Semua Role</option>
                        @foreach ($targetRoles as $role)
                            <option value="{{ $role }}" @selected(($filters['target_role'] ?? '') === $role)>
                                {{ $role === 'manager' ? 'Area Manager (AM)' : ($role === 'fo' ? 'FO' : strtoupper(str_replace('_', ' ', $role))) }}
                            </option>
                        @endforeach
                    </select>
                </div>

                <div class="flex items-end lg:col-span-2">
                    <button type="submit" class="w-full el-btn el-btn-primary">Filter</button>
                </div>
            </div>
        </form>

        @if ($courses->isEmpty())
            <div class="p-10 text-center el-card">
                <p class="text-base font-semibold text-slate-800">Belum ada Event / Course Besar</p>
                <p class="mt-1 text-sm text-slate-500">Event yang dibuat HR/Superadmin atau mengundang divisi Anda akan muncul di sini.</p>
            </div>
        @else
            <div class="grid grid-cols-1 gap-4 md:grid-cols-2 lg:grid-cols-3">
                @foreach ($courses as $course)
                    @php
                        $completedDivisions = $course->courseDivisions->where('is_completed', true)->count();
                        $totalDivisions = $course->courseDivisions->count();
                        $readinessPct = $totalDivisions > 0 ? (int) round(($completedDivisions / $totalDivisions) * 100) : 0;
                        $pendingPastDeadlineCount = $course->courseDivisions->filter(
                            fn ($cd) => $courseService->isDivisionPendingPastDeadline($course, $cd)
                        )->count();

                        $statusBadges = [
                            'draft' => ['Draft', 'border-amber-200 bg-amber-50 text-amber-800'],
                            'published' => ['Published', 'border-emerald-200 bg-emerald-50 text-[#0B6B2E]'],
                            'archived' => ['Archived', 'border-slate-200 bg-slate-100 text-slate-700'],
                        ];
                        [$statusLabel, $statusClass] = $statusBadges[$course->status] ?? [$course->status, 'border-slate-200 bg-slate-100 text-slate-700'];
                    @endphp

                    <article class="flex flex-col justify-between p-5 el-card el-hover-lift">
                        <div>
                            <div class="flex flex-wrap items-center gap-1.5">
                                <span class="px-2.5 py-1 text-xs font-semibold border rounded-lg {{ $statusClass }}">
                                    {{ $statusLabel }}
                                </span>
                                <span class="px-2.5 py-1 text-xs font-semibold border rounded-lg border-sky-200 bg-sky-50 text-sky-800">
                                    Target: {{ strtoupper(str_replace('_', ' ', $course->target_role)) }}
                                </span>
                                @if ($pendingPastDeadlineCount > 0 && $course->status === 'draft')
                                    <span class="px-2.5 py-1 text-xs font-semibold border rounded-lg border-rose-200 bg-rose-50 text-rose-700 tabular-nums">
                                        {{ $pendingPastDeadlineCount }} Divisi Terlambat
                                    </span>
                                @endif
                            </div>

                            <h2 class="mt-3 text-base font-bold leading-snug text-slate-900">
                                <a href="{{ route('e-learning-karyawan.courses.show', $course) }}" class="transition hover:text-[#0B6B2E]">
                                    {{ $course->title }}
                                </a>
                            </h2>

                            @if ($course->description)
                                <p class="mt-1.5 text-sm text-slate-600 line-clamp-2">{{ $course->description }}</p>
                            @endif

                            @if ($totalDivisions > 0)
                                <div class="mt-3">
                                    <div class="w-full h-1.5 overflow-hidden rounded-full bg-slate-100">
                                        <div class="h-full rounded-full transition-all duration-300 {{ $readinessPct === 100 ? 'bg-[#0B6B2E]' : 'bg-[#0D9488]' }}" style="width: {{ $readinessPct }}%"></div>
                                    </div>
                                </div>
                            @endif

                            <dl class="grid grid-cols-2 gap-2.5 pt-3 mt-3.5 text-xs border-t border-slate-100 tabular-nums">
                                <div>
                                    <dt class="text-slate-500">Kesiapan Divisi</dt>
                                    <dd class="mt-0.5 font-semibold text-slate-800">{{ $completedDivisions }} / {{ $totalDivisions }} Divisi</dd>
                                </div>
                                <div>
                                    <dt class="text-slate-500">Total Modul</dt>
                                    <dd class="mt-0.5 font-semibold text-slate-800">{{ $course->items_count }} Modul</dd>
                                </div>
                                <div>
                                    <dt class="text-slate-500">Periode Event</dt>
                                    <dd class="mt-0.5 font-medium text-slate-700">
                                        {{ $course->start_date?->format('d/m/Y') ?? '-' }} s/d {{ $course->end_date?->format('d/m/Y') ?? '-' }}
                                    </dd>
                                </div>
                                <div>
                                    <dt class="text-slate-500">Tenggat Kadiv</dt>
                                    <dd class="mt-0.5 font-medium text-slate-700">
                                        {{ $course->module_selection_deadline?->format('d/m/Y H:i') ?? 'Fleksibel' }}
                                    </dd>
                                </div>
                            </dl>
                        </div>

                        <div class="flex flex-wrap gap-2 pt-4 mt-4 border-t border-slate-100">
                            <a href="{{ route('e-learning-karyawan.courses.show', $course) }}" class="flex-1 el-btn el-btn-primary">
                                Buka Detail Event
                            </a>
                            @if ($canManageEvents && $course->status !== 'archived')
                                <a href="{{ route('e-learning-karyawan.courses.edit', $course) }}" class="el-btn el-btn-secondary">
                                    Ubah
                                </a>
                            @endif
                        </div>
                    </article>
                @endforeach
            </div>

            <div class="pt-2">
                {{ $courses->links() }}
            </div>
        @endif
    </div>
</x-app-layout>
