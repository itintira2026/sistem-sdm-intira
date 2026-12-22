<x-app-layout>
    <x-slot name="visualTheme">elearning</x-slot>
    <x-slot name="pageClass">elearning-ui</x-slot>

    <x-slot name="header">
        <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
            <div>
                <div class="flex flex-wrap items-center gap-2">
                    <h1 class="text-xl font-bold tracking-tight text-slate-900 sm:text-2xl">{{ $course->title }}</h1>
                    <span class="px-2.5 py-1 text-xs font-semibold border rounded-lg {{ $course->status === 'published' ? 'border-emerald-200 bg-emerald-50 text-[#0B6B2E]' : 'border-amber-200 bg-amber-50 text-amber-800' }}">
                        {{ strtoupper($course->status) }}
                    </span>
                </div>
                <p class="mt-1 text-sm text-slate-600 tabular-nums">
                    Target Role: <strong class="text-slate-800">{{ strtoupper(str_replace('_', ' ', $course->target_role)) }}</strong> &bull;
                    Periode: {{ $course->start_date?->format('d/m/Y') ?? '-' }} s/d {{ $course->end_date?->format('d/m/Y') ?? '-' }} &bull;
                    Tenggat Kadiv: {{ $course->module_selection_deadline?->format('d/m/Y H:i') ?? 'Fleksibel' }}
                </p>
            </div>
            <div class="flex flex-wrap items-center gap-2 shrink-0">
                <form method="GET" action="{{ route('e-learning-karyawan.courses.export-csv', $course) }}" class="flex flex-wrap items-center gap-1.5">
                    <label for="course-export-periode" class="sr-only">Periode Bulan (YYYY-MM)</label>
                    <input id="course-export-periode" name="periode" type="month" value="{{ request('periode') }}" class="el-input !min-h-[40px] !py-1.5 !text-xs w-36" title="Filter bulan tugas/selesai (opsional)">
                    <button type="submit" class="el-btn el-btn-secondary !min-h-[40px] !py-1.5 !text-xs">
                        Export CSV Event
                    </button>
                </form>
                @if ($canManageEvents && $course->status !== 'archived')
                    <a href="{{ route('e-learning-karyawan.courses.edit', $course) }}" class="el-btn el-btn-secondary">Ubah / Perpanjang Tenggat</a>
                @endif
                <a href="{{ route('e-learning-karyawan.courses.index') }}" class="el-btn el-btn-secondary">Daftar Event</a>
            </div>
        </div>
    </x-slot>

    <div class="px-4 py-6 mx-auto space-y-6 max-w-7xl sm:px-6" x-data="{ activeDiv: {{ $activeDivisionId }} }">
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

        {{-- Summary & Publish Bar --}}
        <section class="p-5 el-card sm:p-6">
            <div class="flex flex-col gap-4 lg:flex-row lg:items-start lg:justify-between">
                <div class="space-y-3 flex-1">
                    <div>
                        <h2 class="text-base font-bold text-slate-900">Ringkasan Kesiapan Divisi</h2>
                        <p class="mt-1 text-sm text-slate-600">{{ $course->description ?: 'Tidak ada deskripsi tambahan.' }}</p>
                    </div>

                    <div class="grid grid-cols-1 gap-2.5 sm:grid-cols-2 lg:grid-cols-3">
                        @foreach ($divisionTabs as $tab)
                            @php
                                $divId = $tab['division']?->id ?? 0;
                                $cd = $tab['course_division'];
                                if ($cd->is_completed) {
                                    $pillClass = 'border-emerald-200 bg-emerald-50/70 text-[#0B6B2E]';
                                    $pillNote = 'Siap';
                                } elseif ($tab['is_pending_past_deadline']) {
                                    $pillClass = 'border-rose-200 bg-rose-50 text-rose-800';
                                    $pillNote = 'Terlambat / Belum Isi';
                                } else {
                                    $pillClass = 'border-amber-200 bg-amber-50 text-amber-800';
                                    $pillNote = 'Menunggu';
                                }
                            @endphp
                            <button
                                type="button"
                                @click="activeDiv = {{ $divId }}"
                                class="flex items-center justify-between px-3.5 py-2.5 text-left border rounded-xl transition {{ $pillClass }}"
                            >
                                <span class="text-xs font-bold truncate">{{ $tab['division']?->name }}</span>
                                <span class="text-[11px] font-semibold shrink-0 ml-2 tabular-nums">
                                    {{ $pillNote }} ({{ $tab['selected_items']->count() }} modul)
                                </span>
                            </button>
                        @endforeach
                    </div>
                </div>

                @if ($canManageEvents && $course->status === 'draft')
                    <form method="POST" action="{{ route('e-learning-karyawan.courses.publish', $course) }}"
                        data-el-confirm="Terbitkan Event ini dan distribusikan otomatis ke seluruh pengguna aktif dengan role {{ $course->target_role }}?"
                        data-el-confirm-title="Terbitkan & Distribusikan Event"
                        data-el-confirm-btn="Ya, Publish Event"
                        data-el-confirm-variant="primary"
                        class="shrink-0">
                        @csrf
                        <button type="submit" class="w-full lg:w-auto el-btn el-btn-primary">
                            Publish &amp; Distribusikan Event
                        </button>
                    </form>
                @endif
            </div>
        </section>

        {{-- Division Tabs (Desktop) & Accordions (Mobile) --}}
        <section class="p-5 space-y-4 el-card sm:p-6">
            <div class="hidden gap-2 pb-3 overflow-x-auto border-b lg:flex border-slate-200/80">
                @foreach ($divisionTabs as $tab)
                    @php $divId = $tab['division']?->id ?? 0; @endphp
                    <button type="button"
                        @click="activeDiv = {{ $divId }}"
                        :class="activeDiv === {{ $divId }} ? 'bg-[#0B6B2E] text-white border-[#0B6B2E]' : 'bg-white text-slate-700 border-slate-200 hover:bg-slate-50'"
                        class="px-4 py-2 text-sm font-semibold border rounded-xl min-h-[44px] transition whitespace-nowrap tabular-nums">
                        {{ $tab['division']?->name }}
                        <span class="ml-1 text-xs opacity-85">({{ $tab['selected_items']->count() }})</span>
                    </button>
                @endforeach
            </div>

            @foreach ($divisionTabs as $tab)
                @php
                    $divId = $tab['division']?->id ?? 0;
                    $cd = $tab['course_division'];
                @endphp
                <div class="border rounded-xl border-slate-200 lg:border-0"
                    :class="{ 'lg:block': activeDiv === {{ $divId }}, 'lg:hidden': activeDiv !== {{ $divId }} }">
                    {{-- Mobile Accordion Trigger --}}
                    <button type="button"
                        @click="activeDiv = (activeDiv === {{ $divId }} ? 0 : {{ $divId }})"
                        class="flex items-center justify-between w-full p-4 text-left bg-slate-50 rounded-xl lg:hidden min-h-[44px]">
                        <span class="font-bold text-slate-900">{{ $tab['division']?->name }} ({{ $tab['selected_items']->count() }} modul)</span>
                        <span class="text-xs font-semibold text-[#0B6B2E]" x-text="activeDiv === {{ $divId }} ? 'Tutup' : 'Buka'"></span>
                    </button>

                    <div class="p-4 space-y-4 lg:p-0" x-show="activeDiv === {{ $divId }} || window.innerWidth >= 1024" x-transition.opacity.duration.150ms>
                        @if ($tab['is_pending_past_deadline'] && $course->status === 'draft')
                            <div class="p-3.5 text-xs font-medium border rounded-xl border-rose-200 bg-rose-50 text-rose-800">
                                Divisi <strong>{{ $tab['division']?->name }}</strong> belum memilih modul melewati tenggat ({{ $course->module_selection_deadline?->format('d/m/Y H:i') }}).
                            </div>
                        @endif

                        @if ($tab['can_edit'])
                            <form method="POST" action="{{ route('e-learning-karyawan.courses.select-modules', $course) }}" class="space-y-4">
                                @csrf
                                <input type="hidden" name="division_id" value="{{ $divId }}">

                                @if ($tab['eligible_modules']->isEmpty())
                                    <p class="p-4 text-sm border rounded-xl border-slate-200 bg-slate-50 text-slate-600">
                                        Belum ada modul aktif milik divisi <strong>{{ $tab['division']?->name }}</strong> di Bank Materi.
                                        <a href="{{ route('e-learning-karyawan.modules.create') }}" class="font-semibold text-[#0B6B2E] underline">Buat modul baru</a>.
                                    </p>
                                @else
                                    <div class="space-y-2.5">
                                        @foreach ($tab['eligible_modules'] as $module)
                                            @php
                                                $existingItem = $tab['selected_items']->get($module->id);
                                                $isChecked = $existingItem !== null;
                                                $isMandatory = $existingItem ? (bool) $existingItem->is_mandatory : true;
                                            @endphp
                                            <div class="flex flex-col gap-3 p-3.5 border sm:flex-row sm:items-center sm:justify-between rounded-xl border-slate-200 bg-slate-50/60 hover:border-slate-300 transition">
                                                <label class="flex items-start gap-3 cursor-pointer">
                                                    <input type="checkbox" name="module_ids[]" value="{{ $module->id }}" @checked($isChecked)
                                                        class="w-5 h-5 mt-0.5 rounded text-[#0B6B2E] border-slate-300 focus:ring-[#0B6B2E]">
                                                    <div>
                                                        <span class="block text-sm font-semibold text-slate-900">{{ $module->title }}</span>
                                                        <span class="text-xs text-slate-500 tabular-nums">
                                                            {{ strtoupper(str_replace('_', ' ', $module->content_type)) }} &bull; v{{ $module->version_label }}
                                                        </span>
                                                    </div>
                                                </label>

                                                <label class="inline-flex items-center gap-2 px-3 py-1.5 text-xs font-semibold border rounded-lg border-slate-200 bg-white text-slate-700 shrink-0 min-h-[40px] cursor-pointer">
                                                    <input type="hidden" name="is_mandatory[{{ $module->id }}]" value="0">
                                                    <input type="checkbox" name="is_mandatory[{{ $module->id }}]" value="1" @checked($isMandatory)
                                                        class="w-4 h-4 rounded text-[#0B6B2E] border-slate-300 focus:ring-[#0B6B2E]">
                                                    Wajib Lulus
                                                </label>
                                            </div>
                                        @endforeach
                                    </div>

                                    <button type="submit" class="el-btn el-btn-primary">
                                        Simpan Pilihan Modul {{ $tab['division']?->name }}
                                    </button>
                                @endif
                            </form>
                        @else
                            @if ($tab['selected_items']->isEmpty())
                                <p class="text-sm text-slate-500">Belum ada modul yang dipilih untuk divisi ini.</p>
                            @else
                                <div class="space-y-2.5">
                                    @foreach ($tab['selected_items'] as $item)
                                        <div class="flex flex-wrap items-center justify-between gap-2 p-3.5 border rounded-xl border-slate-200 bg-slate-50/50">
                                            <div>
                                                <p class="text-sm font-semibold text-slate-900">{{ $item->module?->title }}</p>
                                                <p class="text-xs text-slate-500 tabular-nums">
                                                    {{ strtoupper(str_replace('_', ' ', $item->module?->content_type ?? '')) }} &bull;
                                                    Versi Terkunci: v{{ $item->module?->version_label ?? (($item->locked_module_version ?? 1).'.0.0') }}
                                                </p>
                                            </div>
                                            <span class="px-2.5 py-1 text-xs font-semibold border rounded-lg {{ $item->is_mandatory ? 'border-emerald-200 bg-emerald-50 text-[#0B6B2E]' : 'border-slate-200 bg-white text-slate-600' }}">
                                                {{ $item->is_mandatory ? 'Wajib' : 'Opsional' }}
                                            </span>
                                        </div>
                                    @endforeach
                                </div>
                            @endif
                        @endif
                    </div>
                </div>
            @endforeach
        </section>

        {{-- Participant Distribution & Late-Joiner Enrollment (Published) --}}
        @if ($course->status === 'published')
            @if ($canManageEvents && $lateJoiners->isNotEmpty())
                <section
                    class="p-5 border rounded-2xl border-emerald-200 bg-emerald-50/60"
                    x-data="{
                        openLateModal: false,
                        selectedJoiners: [],
                        allIds: @js($lateJoiners->pluck('id')->values()->all()),
                        toggleAll(checked) {
                            this.selectedJoiners = checked ? [...this.allIds] : [];
                        }
                    }"
                >
                    <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                        <div>
                            <p class="text-xs font-bold tracking-wider uppercase text-[#0B6B2E]">Peserta Susulan Tersedia</p>
                            <h2 class="mt-0.5 text-base font-bold text-slate-900 tabular-nums">
                                {{ $lateJoiners->count() }} pengguna aktif role {{ strtoupper(str_replace('_', ' ', $course->target_role)) }} belum terdaftar pada Event ini
                            </h2>
                            <p class="mt-0.5 text-xs text-slate-600">
                                Karyawan baru bergabung atau baru diaktifkan dapat didaftarkan langsung tanpa menduplikasi peserta yang sudah ada.
                            </p>
                        </div>
                        <button type="button" @click="openLateModal = true" class="el-btn el-btn-primary shrink-0">
                            + Tambah Peserta Susulan
                        </button>
                    </div>

                    {{-- Late-Joiner Modal --}}
                    <div
                        x-show="openLateModal"
                        x-cloak
                        @keydown.escape.window="if (openLateModal) openLateModal = false"
                        class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/45 backdrop-blur-[1px]"
                        role="dialog"
                        aria-modal="true"
                    >
                        <div
                            x-show="openLateModal"
                            x-transition.opacity.duration.150ms
                            @click.outside="openLateModal = false"
                            class="w-full max-w-2xl p-6 space-y-4 bg-white border shadow-xl rounded-2xl border-slate-200"
                        >
                            <div class="flex items-start justify-between gap-3">
                                <div>
                                    <h3 class="text-lg font-bold text-slate-900">+ Tambah Peserta Susulan</h3>
                                    <p class="mt-0.5 text-xs text-slate-600">
                                        Pilih peserta aktif ber-role {{ strtoupper(str_replace('_', ' ', $course->target_role)) }} untuk langsung didistribusikan modul Event ini.
                                    </p>
                                </div>
                                <button type="button" @click="openLateModal = false" class="p-1.5 text-slate-400 rounded-lg hover:text-slate-700 hover:bg-slate-100" aria-label="Tutup">
                                    &times;
                                </button>
                            </div>

                            <form method="POST" action="{{ route('e-learning-karyawan.courses.late-joiners', $course) }}" class="space-y-4">
                                @csrf

                                <div class="flex items-center justify-between p-3 border rounded-xl border-slate-200 bg-slate-50">
                                    <label class="inline-flex items-center gap-2 text-xs font-bold text-slate-800 cursor-pointer">
                                        <input type="checkbox" @change="toggleAll($event.target.checked)" class="w-4 h-4 rounded text-[#0B6B2E] border-slate-300 focus:ring-[#0B6B2E]">
                                        Pilih Semua ({{ $lateJoiners->count() }})
                                    </label>
                                    <span class="text-xs font-semibold text-[#0B6B2E] tabular-nums" x-text="selectedJoiners.length + ' dipilih'"></span>
                                </div>

                                <div class="space-y-2 overflow-y-auto max-h-64 pr-1">
                                    @foreach ($lateJoiners as $candidate)
                                        @php
                                            $candBranch = $candidate->branches->first();
                                            $candTz = $timezoneResolver->shortLabel($timezoneResolver->resolveForBranch($candBranch));
                                        @endphp
                                        <label class="flex items-center justify-between gap-3 p-3 border rounded-xl border-slate-200 hover:border-[#0B6B2E] cursor-pointer">
                                            <span class="flex items-center gap-3 min-w-0">
                                                <input
                                                    type="checkbox"
                                                    name="user_ids[]"
                                                    value="{{ $candidate->id }}"
                                                    x-model="selectedJoiners"
                                                    class="w-4 h-4 rounded text-[#0B6B2E] border-slate-300 focus:ring-[#0B6B2E]"
                                                >
                                                <span class="min-w-0">
                                                    <span class="block text-sm font-semibold truncate text-slate-900">{{ $candidate->name }}</span>
                                                    <span class="block text-xs text-slate-500">{{ $candidate->username }} &bull; {{ $candidate->email }}</span>
                                                </span>
                                            </span>
                                            <span class="px-2 py-0.5 text-[11px] font-semibold rounded bg-teal-50 text-[#0D9488] shrink-0">
                                                {{ $candBranch?->name ?? 'Head Office' }} ({{ $candTz }})
                                            </span>
                                        </label>
                                    @endforeach
                                </div>

                                <div>
                                    <label for="late_due_date" class="block mb-1 text-xs font-semibold text-slate-700">
                                        Tenggat Khusus Peserta Susulan (Opsional)
                                    </label>
                                    <input
                                        id="late_due_date"
                                        name="due_date"
                                        type="date"
                                        value="{{ $course->end_date?->format('Y-m-d') }}"
                                        class="w-full el-input tabular-nums"
                                    >
                                    <p class="mt-1 text-[11px] text-slate-500">
                                        Kosongkan untuk mengikuti tanggal selesai default Event ({{ $course->end_date?->format('d/m/Y') ?? 'Tanpa Batas' }}).
                                    </p>
                                </div>

                                <div class="flex flex-col-reverse gap-2 pt-3 border-t border-slate-100 sm:flex-row sm:justify-end">
                                    <button type="button" @click="openLateModal = false" class="el-btn el-btn-secondary">Batal</button>
                                    <button type="submit" :disabled="selectedJoiners.length === 0" class="el-btn el-btn-primary disabled:opacity-50 disabled:cursor-not-allowed">
                                        Daftarkan Peserta Terpilih
                                    </button>
                                </div>
                            </form>
                        </div>
                    </div>
                </section>
            @endif

            <section class="p-5 space-y-4 el-card sm:p-6">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <h2 class="text-base font-bold text-slate-900 tabular-nums">Distribusi Peserta ({{ $participantAssignments->count() }} Orang)</h2>
                </div>

                @if ($participantAssignments->isEmpty())
                    <p class="text-sm text-slate-500">Belum ada peserta aktif dengan role {{ $course->target_role }} saat Event diterbitkan.</p>
                @else
                    <div class="grid grid-cols-1 gap-3 md:grid-cols-2 lg:grid-cols-3">
                        @foreach ($participantAssignments as $pa)
                            @php
                                $passedChildren = $pa->children->where('status', 'passed')->count();
                                $totalChildren = $pa->children->count();
                                $paTz = $timezoneResolver->resolveForAssignment($pa);
                                $paTzShort = $timezoneResolver->shortLabel($paTz);
                            @endphp
                            <div class="p-4 border rounded-xl border-slate-200 bg-slate-50/60">
                                <div class="flex items-start justify-between gap-2">
                                    <div class="min-w-0">
                                        <p class="text-sm font-bold truncate text-slate-900">{{ $pa->participant_name_snapshot }}</p>
                                        <p class="text-xs text-slate-500">
                                            {{ strtoupper($pa->participant_role_snapshot) }} &bull; {{ $pa->participant_branch_snapshot ?? 'Head Office' }}
                                        </p>
                                    </div>
                                    @include('e-learning.components.status-badge', ['status' => $pa->status, 'size' => 'xs'])
                                </div>
                                <p class="mt-2.5 text-xs text-slate-600 tabular-nums">
                                    Modul selesai: <strong>{{ $passedChildren }} / {{ $totalChildren }}</strong>
                                    @if ($pa->due_date)
                                        &bull; Tenggat: {{ $pa->due_date->copy()->setTimezone($paTz)->format('d/m/Y H:i') }} ({{ $paTzShort }})
                                    @endif
                                </p>
                            </div>
                        @endforeach
                    </div>
                @endif
            </section>
        @endif
    </div>
</x-app-layout>
