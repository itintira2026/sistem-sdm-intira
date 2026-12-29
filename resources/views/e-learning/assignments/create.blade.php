<x-app-layout>
    <x-slot name="visualTheme">elearning</x-slot>
    <x-slot name="pageClass">elearning-ui</x-slot>

    @php
        $availableRoles = collect($subordinateMetadata)
            ->pluck('role')
            ->filter(fn ($r) => $r !== '' && $r !== '-')
            ->unique()
            ->sort()
            ->values();
    @endphp

    <x-slot name="header">
        <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
            <div>
                <p class="text-xs font-bold tracking-wider uppercase text-[#0B6B2E]">Distribusi Penugasan</p>
                <h1 class="mt-0.5 text-xl font-bold tracking-tight text-slate-900 sm:text-2xl">Buat Penugasan Modul Baru</h1>
                <p class="mt-1 text-sm text-slate-600">
                    Tugaskan modul satuan atau penugasan ulang kepada bawahan sesuai hierarki Anda.
                </p>
            </div>
            <a href="{{ route('e-learning-karyawan.assignments.index') }}" class="el-btn el-btn-secondary shrink-0">
                Kembali
            </a>
        </div>
    </x-slot>

    <div class="max-w-5xl px-4 py-6 mx-auto space-y-5 sm:px-6" x-data="assignmentParticipantPicker">
        @include('e-learning.components.ui-shell')

        @if ($errors->any())
            <div class="p-4 text-sm border rounded-xl border-rose-200 bg-rose-50 text-rose-800" role="alert">
                <ul class="pl-5 space-y-1 list-disc">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <form method="POST" action="{{ route('e-learning-karyawan.assignments.store') }}" class="p-5 space-y-6 el-card sm:p-6">
            @csrf

            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                @if ($showModuleDivisionFilter ?? false)
                    <div>
                        <label for="filter_module_division" class="block mb-1 text-sm font-semibold text-slate-700">Filter Divisi Modul</label>
                        <select id="filter_module_division" x-model="moduleDivisionFilter" data-el-select2 data-placeholder="Semua Divisi Modul" class="w-full el-select">
                            <option value="">Semua Divisi Modul</option>
                            @foreach ($moduleDivisions as $modDiv)
                                <option value="{{ $modDiv->id }}">{{ $modDiv->name }}</option>
                            @endforeach
                            @if ($hasUnassignedDivisionModule ?? false)
                                <option value="none">Umum / Lintas Divisi</option>
                            @endif
                        </select>
                    </div>
                @endif

                <div class="{{ ($showModuleDivisionFilter ?? false) ? '' : 'sm:col-span-2' }}">
                    <label for="module_id" class="block mb-1 text-sm font-semibold text-slate-700">Pilih Modul Aktif <span class="text-rose-600">*</span></label>
                    <select id="module_id" name="module_id" required data-el-select2 data-placeholder="-- Pilih Modul --" class="w-full el-select js-select2-module">
                        <option value="">-- Pilih Modul --</option>
                        @foreach ($modules as $module)
                            @php
                                $activePostTest = $module->assessments->first();
                                $hasEmptyPostTest = $activePostTest !== null && (int) $activePostTest->active_questions_count === 0;
                                $modDiv = $module->ownerDivision ?? $module->division;
                            @endphp
                            <option
                                value="{{ $module->id }}"
                                data-division-id="{{ $modDiv?->id ?? 'none' }}"
                                data-is-public="{{ $module->is_public_library ? '1' : '0' }}"
                                @selected((string) old('module_id') === (string) $module->id)
                            >
                                {{ $module->title }} ({{ strtoupper(str_replace('_', ' ', $module->content_type)) }} &bull; v{{ $module->version_label }}){{ $hasEmptyPostTest ? ' — PERHATIAN: Post-Test aktif 0 soal' : '' }}
                            </option>
                        @endforeach
                    </select>
                    @if ($modules->contains(fn ($module) => $module->assessments->isNotEmpty() && (int) $module->assessments->first()->active_questions_count === 0))
                        <p class="mt-2 inline-flex rounded-lg border border-amber-200 bg-amber-50 px-3 py-2 text-xs font-medium text-amber-900" role="status">
                            Modul bertanda “Post-Test aktif 0 soal” akan meluluskan peserta otomatis setelah materi selesai.
                        </p>
                    @endif
                </div>

                <div>
                    <label for="due_date" class="block mb-1 text-sm font-semibold text-slate-700">Batas Waktu (Due Date)</label>
                    <input id="due_date" name="due_date" type="date" value="{{ old('due_date') }}" class="w-full el-input tabular-nums">
                    <p class="mt-1 text-xs text-slate-500">Dievaluasi mengikuti zona waktu cabang masing-masing penerima.</p>
                </div>
            </div>

            {{-- Dual-Mode Selection Tabs --}}
            <div class="pt-4 border-t border-slate-100 space-y-4">
                <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                    <div>
                        <h2 class="text-sm font-bold text-slate-900">Pilih Penerima Penugasan <span class="text-rose-600">*</span></h2>
                        <p class="text-xs text-slate-500">Cakupan penerima terkunci otomatis sesuai hierarki wewenang Anda.</p>
                    </div>
                    <div class="inline-flex p-1 border rounded-xl border-slate-200 bg-slate-50">
                        <button type="button" @click="mode = 'individual'"
                            :class="mode === 'individual' ? 'bg-white text-[#0B6B2E] shadow-sm' : 'text-slate-600 hover:text-slate-900'"
                            class="px-3.5 py-2 text-xs font-semibold rounded-lg transition">
                            Mode B: Individu Spesifik
                        </button>
                        <button type="button" @click="mode = 'bulk'"
                            :class="mode === 'bulk' ? 'bg-white text-[#0B6B2E] shadow-sm' : 'text-slate-600 hover:text-slate-900'"
                            class="px-3.5 py-2 text-xs font-semibold rounded-lg transition">
                            Mode A: Target Role / Cabang
                        </button>
                    </div>
                </div>

                {{-- Mode A: Target Role / Cabang --}}
                <div x-show="mode === 'bulk'" x-cloak class="p-4 space-y-4 border rounded-xl border-emerald-200/80 bg-emerald-50/30">
                    <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                        <div>
                            <label for="bulk_role" class="block mb-1 text-xs font-semibold tracking-wide uppercase text-slate-600">Target Role Bawahan</label>
                            <select id="bulk_role" x-model="bulkRole" data-el-select2 data-placeholder="Semua Role Bawahan" class="w-full bg-white el-select">
                                <option value="">Semua Role Bawahan</option>
                                @foreach ($availableRoles as $r)
                                    <option value="{{ $r }}">{{ $r === 'manager' ? 'Area Manager (AM)' : strtoupper(str_replace('_', ' ', $r)) }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label for="bulk_branch" class="block mb-1 text-xs font-semibold tracking-wide uppercase text-slate-600">Target Cabang</label>
                            <select id="bulk_branch" x-model="bulkBranchId" data-el-select2 data-placeholder="Semua Cabang" class="w-full bg-white el-select">
                                <option value="">Semua Cabang</option>
                                @foreach ($branches as $branch)
                                    <option value="{{ $branch->id }}">{{ $branch->name }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>

                    <div class="flex flex-col gap-3 p-3.5 bg-white border rounded-xl sm:flex-row sm:items-center sm:justify-between border-slate-200">
                        <div class="space-y-0.5">
                            <p class="text-sm font-bold text-slate-900 tabular-nums">
                                Ditemukan <span class="text-[#0B6B2E]" x-text="bulkMatchingIds().length"></span> peserta aktif sesuai target
                            </p>
                            <p class="text-xs text-slate-500">
                                Klik tombol di samping untuk menandai seluruh target ini sebagai penerima penugasan.
                            </p>
                        </div>
                        <button type="button" @click="applyBulkSelection()" class="el-btn el-btn-primary shrink-0">
                            Pilih Target Ini
                        </button>
                    </div>
                </div>

                {{-- Mode B: Specific Individuals Search & Filters --}}
                <div x-show="mode === 'individual'" class="p-4 space-y-3 border rounded-xl border-slate-200 bg-slate-50/70">
                    <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-4">
                        <div>
                            <label for="search_participant" class="block mb-1 text-xs font-semibold tracking-wide uppercase text-slate-500">
                                Cari Nama / NIK / Email
                            </label>
                            <input id="search_participant" type="text" x-model.debounce.150ms="searchQuery"
                                placeholder="Nama, NIK, atau email..."
                                class="w-full bg-white el-input">
                        </div>

                        <div>
                            <label for="filter_branch" class="block mb-1 text-xs font-semibold tracking-wide uppercase text-slate-500">
                                Filter Cabang
                            </label>
                            <select id="filter_branch" x-model="filterBranchId" data-el-select2 data-placeholder="Semua Cabang" class="w-full bg-white el-select js-select2-branch">
                                <option value="">Semua Cabang</option>
                                @foreach ($branches as $branch)
                                    <option value="{{ $branch->id }}">{{ $branch->name }}</option>
                                @endforeach
                            </select>
                        </div>

                        <div>
                            <label for="filter_role" class="block mb-1 text-xs font-semibold tracking-wide uppercase text-slate-500">
                                Filter Jabatan / Role
                            </label>
                            <select id="filter_role" x-model="filterRole" data-el-select2 data-placeholder="Semua Role" class="w-full bg-white el-select">
                                <option value="">Semua Role</option>
                                @foreach ($availableRoles as $r)
                                    <option value="{{ $r }}">{{ $r === 'manager' ? 'Area Manager (AM)' : strtoupper(str_replace('_', ' ', $r)) }}</option>
                                @endforeach
                            </select>
                        </div>

                        @if ($showDivisionFilter)
                            <div>
                                <label for="filter_division" class="block mb-1 text-xs font-semibold tracking-wide uppercase text-slate-500">
                                    Filter Divisi
                                </label>
                                <select id="filter_division" x-model="filterDivisionId" data-el-select2 data-placeholder="Semua Divisi" class="w-full bg-white el-select js-select2-division">
                                    <option value="">Semua Divisi</option>
                                    @foreach ($divisions as $division)
                                        <option value="{{ $division->id }}">{{ $division->name }}</option>
                                    @endforeach
                                </select>
                            </div>
                        @endif
                    </div>

                    <div class="flex flex-wrap items-center justify-between gap-2 pt-2 border-t border-slate-200">
                        <p class="text-xs font-medium text-slate-600 tabular-nums">
                            Menampilkan <strong x-text="visibleUserIds().length"></strong> dari <strong>{{ $subordinates->count() }}</strong> peserta
                        </p>
                        <div class="flex flex-wrap gap-2">
                            <button type="button" @click="selectAllVisible()" class="px-3 py-1.5 text-xs font-semibold text-[#0B6B2E] border rounded-lg border-emerald-200 bg-emerald-50 hover:bg-emerald-100 min-h-[40px] transition">
                                Pilih Semua yang Tampil
                            </button>
                            <button type="button" @click="deselectAllVisible()" class="px-3 py-1.5 text-xs font-semibold border rounded-lg border-slate-200 bg-white text-slate-700 hover:bg-slate-100 min-h-[40px] transition">
                                Hapus Pilihan Tampil
                            </button>
                        </div>
                    </div>
                </div>

                {{-- Selected Participants Badge Summary --}}
                <div class="p-3.5 border rounded-xl border-emerald-200/80 bg-emerald-50/40" x-show="selectedUsers.length > 0" x-cloak>
                    <div class="flex items-center justify-between gap-2 mb-2">
                        <p class="text-xs font-semibold text-[#0B6B2E] tabular-nums">
                            Peserta Terpilih (<span x-text="selectedUsers.length"></span>):
                        </p>
                        <button type="button" @click="selectedUsers = []" class="text-xs font-semibold text-rose-700 hover:underline">
                            Kosongkan Semua
                        </button>
                    </div>
                    <div class="flex flex-wrap gap-1.5">
                        <template x-for="uid in selectedUsers" :key="uid">
                            <span class="inline-flex items-center gap-1.5 px-2.5 py-1 text-xs font-semibold text-slate-800 bg-white border rounded-lg border-emerald-200">
                                <span x-text="meta[uid]?.name ?? ('User #' + uid)"></span>
                                <button type="button" @click="removeUser(uid)" class="text-slate-400 hover:text-rose-600" aria-label="Hapus peserta">&times;</button>
                            </span>
                        </template>
                    </div>
                </div>

                <div>
                    @if ($subordinates->isEmpty())
                        <p class="p-4 text-sm border rounded-xl border-slate-200 bg-slate-50 text-slate-600">
                            Tidak ada bawahan aktif yang berada di dalam cakupan wewenang Anda.
                        </p>
                    @else
                        <div class="space-y-2 overflow-y-auto max-h-96 pr-1">
                            @foreach ($subordinates as $sub)
                                @php
                                    $subMeta = $subordinateMetadata[$sub->id];
                                @endphp
                                <div class="p-3.5 border rounded-xl border-slate-200/90 bg-white hover:border-slate-300 transition"
                                    x-show="(mode === 'individual' && matchesFilter({{ $sub->id }})) || (mode === 'bulk' && selectedUsers.includes({{ $sub->id }}) && @json((bool) $subMeta['requires_explicit_branch']))">
                                    <label class="flex items-start gap-3 cursor-pointer min-h-[44px]">
                                        <input type="checkbox" name="user_ids[]" value="{{ $sub->id }}"
                                            :checked="selectedUsers.includes({{ $sub->id }})"
                                            @change="toggleUser({{ $sub->id }})"
                                            class="w-5 h-5 mt-0.5 rounded text-[#0B6B2E] border-slate-300 focus:ring-[#0B6B2E]">
                                        <div class="flex-1 min-w-0">
                                            <div class="flex flex-wrap items-center gap-2">
                                                <span class="text-sm font-bold text-slate-900">{{ $sub->name }}</span>
                                                <span class="px-2 py-0.5 text-[11px] font-semibold border rounded-md border-slate-200 bg-slate-50 text-slate-700">
                                                    {{ $subMeta['role'] === 'manager' ? 'Area Manager (AM)' : strtoupper(str_replace('_', ' ', $subMeta['role'])) }}
                                                </span>
                                            </div>
                                            <span class="block mt-0.5 text-xs text-slate-500">
                                                NIK/Username: <span class="font-mono text-slate-700">{{ $sub->username }}</span> &bull; {{ $sub->email }}
                                            </span>
                                            <div class="flex flex-wrap gap-1.5 mt-1.5">
                                                @if ($subMeta['division'])
                                                    <span class="px-2 py-0.5 text-[11px] font-medium rounded bg-slate-100 text-slate-700">
                                                        Divisi {{ $subMeta['division'] }}
                                                    </span>
                                                @endif
                                                @foreach ($subMeta['branches'] as $branchTag)
                                                    <span class="px-2 py-0.5 text-[11px] font-medium rounded bg-teal-50 text-[#0D9488]">
                                                        {{ $branchTag['name'] }}
                                                    </span>
                                                @endforeach
                                            </div>
                                        </div>
                                    </label>

                                    @if ($subMeta['requires_explicit_branch'])
                                        <div x-show="selectedUsers.includes({{ $sub->id }})" x-cloak class="pt-3 mt-3 border-t border-slate-200">
                                            <label class="block mb-1 text-xs font-semibold text-amber-800">
                                                Wajib Pilih Cabang Target (Multi-Cabang — untuk Zona Waktu Due Date):
                                            </label>
                                            <select name="branch_ids[{{ $sub->id }}]" data-el-select2 data-placeholder="-- Pilih Cabang --" class="w-full el-select">
                                                <option value="">-- Pilih Cabang --</option>
                                                @foreach ($subMeta['branches'] as $branchOption)
                                                    <option value="{{ $branchOption['id'] }}"
                                                        @selected((string) old("branch_ids.{$sub->id}") === (string) $branchOption['id'])>
                                                        {{ $branchOption['name'] }} ({{ $branchOption['timezone'] }})
                                                    </option>
                                                @endforeach
                                            </select>
                                        </div>
                                    @endif
                                </div>
                            @endforeach

                            <p x-show="mode === 'individual' && visibleUserIds().length === 0" x-cloak class="p-4 text-sm text-center border rounded-xl border-slate-200 bg-slate-50 text-slate-500">
                                Tidak ada peserta yang cocok dengan filter pencarian.
                            </p>
                        </div>
                    @endif
                </div>
            </div>

            <div class="flex flex-wrap items-center justify-end gap-3 pt-4 border-t border-slate-100">
                <button type="submit" class="w-full sm:w-auto el-btn el-btn-primary" @if($subordinates->isEmpty()) disabled @endif>
                    Kirim Penugasan
                </button>
            </div>
        </form>
    </div>

    <script>
        document.addEventListener('alpine:init', function () {
            const participantMetadata = @js($subordinateMetadata);
            const initialSelectedUsers = @js(collect(old('user_ids', []))->map(fn ($id) => (int) $id)->values()->all());
            const initialSelectedModuleId = @js((string) old('module_id', ''));

            Alpine.data('assignmentParticipantPicker', () => ({
                mode: 'individual',
                selectedUsers: initialSelectedUsers,
                meta: participantMetadata,
                moduleDivisionFilter: '',
                allModuleOptions: [],
                searchQuery: '',
                filterBranchId: '',
                filterDivisionId: '',
                filterRole: '',
                bulkRole: '',
                bulkBranchId: '',
                init() {
                    const moduleSelect = document.getElementById('module_id');
                    if (moduleSelect) {
                        this.allModuleOptions = Array.from(moduleSelect.options).map(opt => ({
                            value: opt.value,
                            text: opt.text,
                            divisionId: opt.getAttribute('data-division-id') || '',
                            isPublic: opt.getAttribute('data-is-public') || '0',
                        }));
                    }
                    this.$watch('moduleDivisionFilter', () => this.rebuildModuleOptions());
                },
                rebuildModuleOptions() {
                    const moduleSelect = document.getElementById('module_id');
                    if (!moduleSelect || !this.allModuleOptions.length) return;
                    const currentVal = moduleSelect.value || initialSelectedModuleId;
                    const filterVal = String(this.moduleDivisionFilter || '');

                    moduleSelect.innerHTML = '';
                    let keptCurrent = false;
                    this.allModuleOptions.forEach(item => {
                        if (item.value === '' || filterVal === '' || item.divisionId === filterVal) {
                            const opt = document.createElement('option');
                            opt.value = item.value;
                            opt.textContent = item.text;
                            if (item.divisionId) opt.setAttribute('data-division-id', item.divisionId);
                            opt.setAttribute('data-is-public', item.isPublic);
                            if (item.value !== '' && item.value === currentVal) {
                                opt.selected = true;
                                keptCurrent = true;
                            }
                            moduleSelect.appendChild(opt);
                        }
                    });
                    if (!keptCurrent) {
                        moduleSelect.value = '';
                    }
                    if (window.jQuery && window.jQuery.fn && typeof window.jQuery.fn.select2 === 'function') {
                        window.jQuery(moduleSelect).trigger('change.select2');
                    }
                },
                matchesFilter(id) {
                    const user = this.meta[id];
                    if (!user) return false;
                    if (this.filterBranchId !== '' && !(user.branch_ids || []).includes(Number(this.filterBranchId))) return false;
                    if (this.filterDivisionId !== '' && Number(user.division_id) !== Number(this.filterDivisionId)) return false;
                    if (this.filterRole !== '' && user.role !== this.filterRole) return false;

                    const query = this.searchQuery.trim().toLowerCase();
                    if (query !== '') {
                        const searchable = `${user.name || ''} ${user.username || ''} ${user.email || ''}`.toLowerCase();
                        if (!searchable.includes(query)) return false;
                    }

                    return true;
                },
                visibleUserIds() {
                    return Object.keys(this.meta).map(Number).filter(id => this.matchesFilter(id));
                },
                bulkMatchingIds() {
                    return Object.keys(this.meta).map(Number).filter(id => {
                        const user = this.meta[id];
                        if (!user) return false;
                        if (this.bulkRole !== '' && user.role !== this.bulkRole) return false;
                        if (this.bulkBranchId !== '' && !(user.branch_ids || []).includes(Number(this.bulkBranchId))) return false;
                        return true;
                    });
                },
                applyBulkSelection() {
                    const matched = this.bulkMatchingIds();
                    this.selectedUsers = Array.from(new Set([...this.selectedUsers, ...matched]));
                    if (window.elToast) {
                        window.elToast(`${matched.length} peserta sesuai target ditambahkan ke daftar pilihan.`, 'success');
                    }
                },
                toggleUser(id) {
                    id = Number(id);
                    this.selectedUsers = this.selectedUsers.includes(id)
                        ? this.selectedUsers.filter(userId => userId !== id)
                        : [...this.selectedUsers, id];
                },
                removeUser(id) {
                    this.selectedUsers = this.selectedUsers.filter(userId => userId !== Number(id));
                },
                selectAllVisible() {
                    this.selectedUsers = Array.from(new Set([...this.selectedUsers, ...this.visibleUserIds()]));
                },
                deselectAllVisible() {
                    const visible = new Set(this.visibleUserIds());
                    this.selectedUsers = this.selectedUsers.filter(id => !visible.has(id));
                },
            }));
        });
    </script>
</x-app-layout>
