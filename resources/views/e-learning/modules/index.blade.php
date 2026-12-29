<x-app-layout>
    <x-slot name="visualTheme">elearning</x-slot>
    <x-slot name="pageClass">elearning-ui</x-slot>

    <x-slot name="header">
        <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
            <div>
                <p class="text-xs font-bold tracking-wider uppercase text-[#0B6B2E]">Kurikulum &amp; Konten</p>
                <h1 class="mt-0.5 text-xl font-bold tracking-tight text-slate-900 sm:text-2xl">Bank Materi &amp; Soal</h1>
                <p class="mt-1 text-sm text-slate-600">
                    Kelola materi pembelajaran, versi modul, serta bank soal Pre-Test dan Post-Test.
                </p>
            </div>
            @if ($canCreate)
                <div class="flex flex-wrap items-center gap-2 shrink-0">
                    <a href="{{ route('e-learning-karyawan.modules.questions.template') }}" class="el-btn el-btn-secondary">
                        Unduh Template Soal
                    </a>
                    <a href="{{ route('e-learning-karyawan.modules.create') }}" class="el-btn el-btn-primary">
                        + Tambah Modul
                    </a>
                </div>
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

        @if ($isKorwilReadOnly)
            <div class="p-4 text-sm border rounded-xl border-sky-200 bg-sky-50 text-sky-900">
                Mode tampilan Korwil: Anda dapat melihat katalog modul <strong>Pustaka Publik</strong> secara read-only. Kunci jawaban dan rubrik esai disembunyikan.
            </div>
        @endif

        {{-- Search & Filter Bar --}}
        <form method="GET" action="{{ route('e-learning-karyawan.modules.index') }}" class="p-4 el-card sm:p-5">
            <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-12">
                <div class="lg:col-span-3">
                    <label for="search" class="block mb-1 text-xs font-semibold tracking-wide uppercase text-slate-500">Cari Modul</label>
                    <input id="search" name="search" type="text" value="{{ $filters['search'] ?? '' }}"
                        placeholder="Judul, deskripsi, atau slug..."
                        class="w-full el-input">
                </div>

                <div class="lg:col-span-2">
                    <label for="content_type" class="block mb-1 text-xs font-semibold tracking-wide uppercase text-slate-500">Tipe Materi</label>
                    <select id="content_type" name="content_type" data-el-select2 data-placeholder="Semua Tipe" class="w-full el-select">
                        <option value="">Semua Tipe</option>
                        <option value="youtube" @selected(($filters['content_type'] ?? '') === 'youtube')>YouTube Video</option>
                        <option value="pdf" @selected(($filters['content_type'] ?? '') === 'pdf')>Dokumen PDF</option>
                        <option value="canva" @selected(($filters['content_type'] ?? '') === 'canva')>Slide Canva</option>
                        <option value="zoom" @selected(($filters['content_type'] ?? '') === 'zoom')>Sesi Zoom</option>
                        <option value="assessment_only" @selected(($filters['content_type'] ?? '') === 'assessment_only')>Tugas / Tes Saja</option>
                    </select>
                </div>

                <div class="lg:col-span-2">
                    <label for="division_id" class="block mb-1 text-xs font-semibold tracking-wide uppercase text-slate-500">Divisi</label>
                    <select id="division_id" name="division_id" data-el-select2 data-placeholder="Semua Divisi" class="w-full el-select">
                        <option value="">Semua Divisi</option>
                        @foreach ($divisions as $division)
                            <option value="{{ $division->id }}" @selected((string) ($filters['division_id'] ?? '') === (string) $division->id)>
                                {{ $division->name }}
                            </option>
                        @endforeach
                    </select>
                </div>

                <div class="lg:col-span-2">
                    <label for="sort" class="block mb-1 text-xs font-semibold tracking-wide uppercase text-slate-500">Urutkan</label>
                    <select id="sort" name="sort" data-el-select2 data-no-search class="w-full el-select">
                        <option value="updated_desc" @selected(($filters['sort'] ?? 'updated_desc') === 'updated_desc')>Terbaru Diperbarui</option>
                        <option value="created_desc" @selected(($filters['sort'] ?? '') === 'created_desc')>Terbaru Dibuat</option>
                        <option value="title_asc" @selected(($filters['sort'] ?? '') === 'title_asc')>Judul A–Z</option>
                    </select>
                </div>

                <div class="flex items-end gap-2 lg:col-span-3">
                    @unless ($isKorwilReadOnly)
                        <div class="flex-1 min-w-0">
                            <label for="status" class="block mb-1 text-xs font-semibold tracking-wide uppercase text-slate-500">Status</label>
                            <select id="status" name="status" data-el-select2 data-no-search class="w-full el-select">
                                <option value="active" @selected(($filters['status'] ?? 'active') === 'active')>Aktif</option>
                                <option value="inactive" @selected(($filters['status'] ?? '') === 'inactive')>Arsip / Nonaktif</option>
                                <option value="all" @selected(($filters['status'] ?? '') === 'all')>Semua</option>
                            </select>
                        </div>
                    @endunless
                    <button type="submit" class="el-btn el-btn-primary shrink-0">Filter</button>
                </div>
            </div>
        </form>

        {{-- Responsive Module Cards --}}
        @if ($modules->isEmpty())
            <div class="p-10 text-center el-card">
                <p class="text-base font-semibold text-slate-800">Belum ada modul yang sesuai filter</p>
                <p class="mt-1 text-sm text-slate-500">Tambahkan modul baru atau ubah kata kunci pencarian Anda.</p>
            </div>
        @else
            <div class="grid grid-cols-1 gap-4 md:grid-cols-2 lg:grid-cols-3">
                @foreach ($modules as $module)
                    @php
                        $canManageThis = $permissions->canManageModule(auth()->user(), $module);
                        $activePreTest = $module->assessments->firstWhere('type', 'pre_test');
                        $activePostTest = $module->assessments->firstWhere('type', 'post_test');
                        $questionTotal = $module->assessments->sum('active_questions_count');
                        $typeBadges = [
                            'youtube' => ['YouTube', 'border-rose-200 bg-rose-50 text-rose-700'],
                            'pdf' => ['PDF', 'border-sky-200 bg-sky-50 text-sky-700'],
                            'canva' => ['Canva', 'border-indigo-200 bg-indigo-50 text-indigo-700'],
                            'zoom' => ['Zoom', 'border-blue-200 bg-blue-50 text-blue-700'],
                            'assessment_only' => ['Tes Saja', 'border-amber-200 bg-amber-50 text-amber-800'],
                        ];
                        [$typeLabel, $typeClass] = $typeBadges[$module->content_type] ?? [$module->content_type, 'border-slate-200 bg-slate-100 text-slate-700'];
                    @endphp

                    <article class="flex flex-col justify-between p-5 el-card el-hover-lift">
                        <div>
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <div class="flex flex-wrap items-center gap-1.5">
                                    <span class="px-2.5 py-1 text-xs font-semibold border rounded-lg {{ $typeClass }}">
                                        {{ $typeLabel }}
                                    </span>
                                    <span class="px-2.5 py-1 text-xs font-semibold border rounded-lg border-slate-200 bg-slate-50 text-slate-700 tabular-nums">
                                        v{{ $module->version_label }}
                                    </span>
                                    @if ($module->is_public_library)
                                        <span class="px-2.5 py-1 text-xs font-semibold border rounded-lg border-emerald-200 bg-emerald-50 text-[#0B6B2E]">
                                            Publik
                                        </span>
                                    @endif
                                </div>
                                @include('e-learning.components.status-badge', [
                                    'status' => $module->is_active ? 'active' : 'inactive',
                                    'size' => 'xs',
                                ])
                            </div>

                            <h2 class="mt-3 text-base font-bold leading-snug text-slate-900">
                                <a href="{{ route('e-learning-karyawan.modules.show', $module) }}" class="transition hover:text-[#0B6B2E]">
                                    {{ $module->title }}
                                </a>
                            </h2>

                            @if ($module->description)
                                <p class="mt-1.5 text-sm text-slate-600 line-clamp-2">{{ $module->description }}</p>
                            @endif

                            {{-- Pre/Post Test Indicators --}}
                            <div class="flex flex-wrap gap-1.5 mt-3">
                                <span class="px-2 py-0.5 text-[11px] font-semibold border rounded-md {{ $activePreTest ? 'border-sky-200 bg-sky-50 text-sky-800' : 'border-slate-200 bg-slate-50 text-slate-500' }}">
                                    Pre-Test: {{ $activePreTest ? 'Aktif ('.($activePreTest->active_questions_count ?? 0).')' : 'Nonaktif' }}
                                </span>
                                <span class="px-2 py-0.5 text-[11px] font-semibold border rounded-md {{ $activePostTest ? 'border-teal-200 bg-teal-50 text-[#0D9488]' : 'border-slate-200 bg-slate-50 text-slate-500' }}">
                                    Post-Test: {{ $activePostTest ? 'Aktif ('.($activePostTest->active_questions_count ?? 0).')' : 'Nonaktif' }}
                                </span>
                            </div>

                            <dl class="grid grid-cols-2 gap-2 pt-3 mt-3.5 text-xs border-t border-slate-100">
                                <div>
                                    <dt class="text-slate-500">Divisi</dt>
                                    <dd class="mt-0.5 font-semibold text-slate-800">{{ $module->ownerDivision?->name ?? $module->division?->name ?? 'Umum / Lintas' }}</dd>
                                </div>
                                <div>
                                    <dt class="text-slate-500">Jumlah Soal Aktif</dt>
                                    <dd class="mt-0.5 font-semibold text-slate-800 tabular-nums">{{ $questionTotal }} Soal</dd>
                                </div>
                            </dl>
                            @if ($module->updated_at)
                                <p class="mt-2.5 text-[11px] text-slate-500 tabular-nums">
                                    Diperbarui {{ $module->updated_at->copy()->setTimezone($displayTimezone ?? config('app.timezone'))->translatedFormat('d M Y') }} &bull; {{ $module->updated_at->copy()->setTimezone($displayTimezone ?? config('app.timezone'))->format('H:i') }} {{ $displayTzShort ?? 'WITA' }}
                                </p>
                            @endif
                        </div>

                        <div class="pt-4 mt-4 space-y-2 border-t border-slate-100">
                            <div class="flex flex-wrap items-center gap-2">
                                <a href="{{ route('e-learning-karyawan.modules.show', $module) }}" class="flex-1 el-btn el-btn-secondary">
                                    Pratinjau
                                </a>
                                @if ($canManageThis)
                                    <a href="{{ route('e-learning-karyawan.modules.questions.index', $module) }}" class="flex-1 el-btn el-btn-primary">
                                        Kelola Soal
                                    </a>
                                    <a href="{{ route('e-learning-karyawan.modules.edit', $module) }}" class="el-btn el-btn-secondary">
                                        Edit
                                    </a>
                                @endif
                            </div>

                            @if ($canManageThis && $module->is_active)
                                <form method="POST" action="{{ route('e-learning-karyawan.modules.deactivate', $module) }}"
                                    data-el-confirm="Nonaktifkan modul '{{ $module->title }}' (v{{ $module->version_label }}) dari katalog aktif? Riwayat peserta lama tetap aman."
                                    data-el-confirm-title="Nonaktifkan Modul"
                                    data-el-confirm-btn="Ya, Nonaktifkan"
                                    data-el-confirm-variant="danger">
                                    @csrf
                                    <button type="submit" class="w-full px-3 py-2 text-xs font-semibold transition border rounded-xl border-rose-200 bg-rose-50/70 text-rose-700 hover:bg-rose-100 min-h-[40px]">
                                        Nonaktifkan Modul
                                    </button>
                                </form>
                            @endif
                        </div>
                    </article>
                @endforeach
            </div>

            <div class="pt-2">
                {{ $modules->links() }}
            </div>
        @endif
    </div>
</x-app-layout>
