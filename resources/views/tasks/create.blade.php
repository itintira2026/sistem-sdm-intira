<x-app-layout>
<x-slot name="visualTheme">kpi</x-slot>

    <x-slot name="header"><div class="kpi-page-heading"><span class="kpi-heading-icon"><x-kpi.icon name="task" /></span><div class="min-w-0 flex-1">

        <div class="flex items-center justify-between gap-4">

            <h2 class="text-lg font-semibold tracking-tight sm:text-xl text-slate-800">

                 Bikin Tugas KPI

            </h2>

            <a href="{{ route('dashboard') }}"
                class="px-4 py-2 text-sm font-medium text-white transition rounded-lg bg-slate-500 hover:bg-slate-600 focus:outline-none focus:ring-2 focus:ring-slate-400 focus:ring-offset-2">

                Batal

            </a>

        </div>

    </div></div></x-slot>

    <div class="min-h-screen py-6 sm:py-8 lg:py-10 bg-slate-50">

        <div class="max-w-6xl px-4 mx-auto sm:px-6 lg:px-8">

            @if (session('error'))
                <div class="p-4 mb-5 text-sm text-red-700 border border-red-100 bg-red-50 rounded-xl">
                    {{ session('error') }}</div>
            @endif

            @if ($errors->any())

                <div class="p-4 mb-5 text-sm text-red-700 border border-red-100 bg-red-50 rounded-xl">

                    <ul class="ml-4 list-disc">

                        @foreach ($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach

                    </ul>

                </div>

            @endif

            <form action="{{ route('tasks.store') }}" method="POST" @submit="guardWeightSubmit($event)" x-data="{
                ...taskTargets(),
                ...taskWeightPlan(@js(['enabled'=>auth()->user()->hasAnyRole(['kadiv','superadmin']) || app(\App\Services\TaskDelegationService::class)->isDelegate(auth()->user()), 'previewUrl'=>route('tasks.weight-plan'), 'guidanceUrl'=>route('tasks.weight-guidance'), 'csrf'=>csrf_token()])),
                ...taskPeriod(@js(['month'=>old('kpi_month', now()->format('Y-m')), 'mode'=>old('repeat_mode','once'), 'taskDate'=>old('task_date',''), 'periodStart'=>old('period_start',''), 'periodEnd'=>old('period_end','')])),
            
                delegatedMonths: @js($delegatedMonths ?? collect()),
                title: @js(old('title', '')),
            
                description: @js(old('description', '')),
            
                trackingMode: @js(old('tracking_mode', 'numeric')),
                proportional: @js(old('numeric_scoring', 'proportional') === 'proportional'),
            
                unit: @js(old('unit', '')),
            
                unitType: @js(old('unit_type', 'number')),
            
                targets: @js((object) old('individual_targets', [])),
            
                divisionScope: @js(old('division_scope', $divisions->first()?->id ?? '')),
            
            
                selected: @js(collect(old('assignee_ids', []))->map(fn($i) => (string) $i)->values()),
                search: '', roleFilter: '', branchFilter: '',
                roster: @js($eligibleAssignees->map(fn($u) => ['id'=>(string)$u->id,'name'=>strtolower($u->name),'role'=>app(\App\Services\KpiCompositionService::class)->role($u),'branches'=>$u->branches->pluck('id')->map(fn($id)=>(string)$id)->all()])->values()),
                matches(person) { return person.name.includes(this.search.toLowerCase()) && (!this.roleFilter || person.role === this.roleFilter) && (!this.branchFilter || person.branches.includes(this.branchFilter)); },
                visibleIds() { return this.roster.filter(p => this.matches(p)).map(p => p.id); },

                get periodEnd() { return this.effectiveEnd(); },
                newWeight: @js(old('default_weight', '')),
                projectedWeight(budget) { return Number(budget.existing_weight) + Number(this.newWeight || 0); },
                weightDifference(budget) { return this.projectedWeight(budget) - Number(budget.target_percent); },
                percent(value) { return Number(value).toLocaleString('id-ID', { maximumFractionDigits: 2 }) + '%'; },
                init() {
                    this.$watch('kpiMonth', () => { this.clearOutsideMonth(); this.queueWeightGuidance(); });
                    ['taskDate', 'periodStart', 'rangeEnd', 'repeatMode', 'divisionScope', 'selected'].forEach(field => this.$watch(field, () => this.queueWeightGuidance()));
                    this.queueWeightGuidance();
                },
                templateSearch: '',
            
                templateResults: [],
            
                templateLoading: false,
            
                templateError: '',
            
                async searchTemplates() {
            
                    const query = this.templateSearch.trim();
            
                    if (query.length < 2) {
                        this.templateResults = [];
                        this.templateError = '';
                        return;
                    }
            
                    this.templateLoading = true;
                    this.templateError = '';
                    this.templateResults = [];
            
                    try {
                        const response = await fetch(`${@js(route('tasks.templates.search'))}?q=${encodeURIComponent(query)}`, {
                            headers: { Accept: 'application/json' },
                        });
                        if (!response.ok) throw new Error('Search request failed');
                        const result = await response.json();
                        if (this.templateSearch.trim() === query) this.templateResults = result.data;
                    } catch {
                        this.templateError = 'Pencarian gagal. Coba lagi.';
                    } finally {
                        this.templateLoading = false;
                    }
            
                },
            
                async applyTemplate(id) {
            
                    if (!id) return;
            
                    this.templateLoading = true;
                    this.templateError = '';
            
                    try {
                        const response = await fetch(`${@js(url('/tasks/templates'))}/${encodeURIComponent(id)}`, {
                            headers: { Accept: 'application/json' },
                        });
                        if (!response.ok) throw new Error('Template request failed');
                        const result = await response.json();
                        const t = result.data;
            
                        this.title = t.title;
                        this.description = t.description || '';
                        this.trackingMode = t.tracking_mode;
                        this.proportional = t.numeric_scoring === 'proportional';
                        this.unit = t.unit || '';
                        this.unitType = t.unit_type || 'number';
                        this.repeatMode = t.repeat_mode;
                        this.divisionScope = t.division_scope || '';
                        this.templateSearch = t.title;
                        this.templateResults = [];
                    } catch {
                        this.templateError = 'Detail tugas gagal dimuat. Coba pilih lagi.';
                    } finally {
                        this.templateLoading = false;
                    }
            
                },
            
                fmt(v) {
            
                    if (v === '' || v === null || v === undefined) return '';
            
                    const n = Number(v);
            
                    if (isNaN(n)) return '';
            
                    const s = new Intl.NumberFormat('id-ID', { maximumFractionDigits: 2 }).format(n);
            
                    if (this.unitType === 'currency') return 'Rp ' + s;
            
                    if (this.unitType === 'percent') return s + '%';
            
                    return s + (this.unit ? ' ' + this.unit : '');
            
                },
            
                toggleAll(ids, checked) {
            
                    this.selected = checked ? [...new Set([...this.selected, ...ids])] : this.selected.filter(id => !ids.includes(id));
            
                },
            
                get filledTargets() {
            
                    return this.selected.filter(id => !this.isTargetEmpty(this.targets[id])).length;
            
                }
            
            }"
                class="space-y-5 lg:grid lg:grid-cols-12 lg:gap-6 lg:space-y-0">

                @csrf
                @if(isset($delegatedMonths) && $delegatedMonths->isNotEmpty())<p class="p-4 text-sm text-teal-900 bg-teal-50 border border-teal-100 rounded-xl lg:col-span-12">Delegasi Korwil: pilih divisi dan bulan yang diizinkan. Hanya FO aktif di cabang Anda. Komposisi harus tersedia; target dan bobot ditetapkan sebelum tugas disimpan. Izin tersedia: <span x-text="delegatedMonths.filter(g => String(g.division) === String(divisionScope)).map(g => g.month).join(', ')"></span></p>@endif

                {{-- Salin dari Tugas Sebelumnya --}}

                <div
                    class="flex flex-col gap-3 p-4 bg-white border shadow-sm border-slate-200 rounded-2xl sm:p-5 sm:flex-row sm:items-center lg:col-span-12">

                    <label for="template-search"
                        class="flex items-center gap-2 text-sm font-semibold text-slate-700 shrink-0">
                        📋 Salin dari
                    </label>

                    <div class="relative w-full">
                        <input id="template-search" type="search" x-model="templateSearch"
                            @input.debounce.300ms="searchTemplates()" autocomplete="off"
                            placeholder="Cari tugas sebelumnya... (min. 2 huruf)"
                            class="w-full px-3 py-2.5 text-sm bg-white border border-slate-300 rounded-xl focus:outline-none focus:ring-2 focus:ring-teal-500 focus:border-teal-500 transition">

                        <div x-show="templateSearch.trim().length >= 2 && (templateLoading || templateError || templateResults.length > 0 || (!templateLoading && !templateError && templateResults.length === 0))"
                            x-cloak
                            class="absolute z-30 w-full mt-1 overflow-y-auto bg-white border shadow-lg border-slate-200 rounded-xl max-h-60">
                            <p x-show="templateLoading" class="px-3 py-2 text-sm text-slate-500">Mencari...</p>
                            <p x-show="templateError" x-text="templateError" class="px-3 py-2 text-sm text-red-600"></p>
                            <template x-for="item in templateResults" :key="item.id">
                                <button type="button" @click="applyTemplate(item.id)"
                                    class="flex items-center justify-between w-full gap-3 px-3 py-2 text-left hover:bg-teal-50">
                                    <span class="min-w-0 text-sm truncate text-slate-700" x-text="item.title"></span>
                                    <span class="text-xs text-slate-400 shrink-0" x-text="item.created_at"></span>
                                </button>
                            </template>
                            <p x-show="!templateLoading && !templateError && templateResults.length === 0"
                                class="px-3 py-2 text-sm text-slate-500">Tidak ada tugas yang cocok.</p>
                        </div>
                    </div>

                </div>

                <div class="space-y-5 lg:col-span-7">
                    {{-- Info Dasar --}}

                    <section class="p-4 bg-white border shadow-sm border-slate-200 rounded-2xl sm:p-5">

                        <h3 class="mb-4 text-sm font-semibold tracking-tight text-slate-800">Info Dasar</h3>

                        <div class="space-y-4">

                            <div>

                                <label class="block mb-1.5 text-sm font-medium text-slate-700">

                                    Judul Tugas <span class="text-red-500">*</span>

                                </label>

                                <input type="text" name="title" x-model="title" required
                                    placeholder="misal: Contact 100 Nasabah Lama"
                                    class="w-full px-3 py-2.5 border border-slate-300 rounded-xl focus:outline-none focus:ring-2 focus:ring-teal-500 focus:border-teal-500 transition">

                            </div>

                            <div>

                                <label class="block mb-1.5 text-sm font-medium text-slate-700">

                                    Deskripsi <span class="font-normal text-slate-400">(opsional)</span>

                                </label>

                                <textarea name="description" x-model="description" rows="2"
                                    class="w-full px-3 py-2.5 border border-slate-300 rounded-xl focus:outline-none focus:ring-2 focus:ring-teal-500 focus:border-teal-500 transition"></textarea>

                            </div>

                            <div class="grid grid-cols-1 gap-3 sm:grid-cols-3">

                                <div>

                                    <label class="block mb-1.5 text-sm font-medium text-slate-700">

                                        Cara Tracking <span class="text-red-500">*</span>

                                    </label>

                                    <select name="tracking_mode" x-model="trackingMode"
                                        class="w-full px-3 py-2.5 border border-slate-300 rounded-xl focus:outline-none focus:ring-2 focus:ring-teal-500 focus:border-teal-500 transition">

                                        <option value="numeric">Numeric (angka)</option>

                                        <option value="checklist">Checklist (ya/tidak)</option>

                                        <option value="text">Teks (laporan tertulis)</option>

                                    </select>

                                </div>

                                <div x-show="trackingMode === 'numeric'">

                                    <label class="block mb-1.5 text-sm font-medium text-slate-700">Jenis Satuan</label>

                                    <select name="unit_type" x-model="unitType"
                                        class="w-full px-3 py-2.5 border border-slate-300 rounded-xl focus:outline-none focus:ring-2 focus:ring-teal-500 focus:border-teal-500 transition">

                                        <option value="number">Angka biasa</option>

                                        <option value="currency">Rupiah</option>

                                        <option value="percent">Persen (%)</option>

                                    </select>

                                </div>

                                <div x-show="trackingMode === 'numeric' && unitType === 'number'">

                                    <label class="block mb-1.5 text-sm font-medium text-slate-700">

                                        Label Satuan <span class="font-normal text-slate-400">(bebas)</span>

                                    </label>

                                    <input type="text" name="unit" x-model="unit" placeholder="unit, toko, dst"
                                        class="w-full px-3 py-2.5 border border-slate-300 rounded-xl focus:outline-none focus:ring-2 focus:ring-teal-500 focus:border-teal-500 transition">

                                </div>

                            </div>

                        </div>

                    </section>

                    <section class="p-5 bg-white border border-slate-200 rounded-2xl space-y-4">
                        <h3 class="font-semibold">Pengisian &amp; Bobot</h3>
                        @include('tasks.partials.numeric-scoring')
                        <label class="block text-sm">Diisi oleh
                            <select name="input_by" class="block w-full border-gray-300 rounded-lg" required>
                                <option value="self" @selected(old('input_by','self')==='self')>Penerima tugas sendiri</option>
                                <option value="supervisor" @selected(old('input_by')==='supervisor')>Atasan langsung</option>
                            </select>
                        </label>
                        <p class="text-xs text-gray-500">Mode atasan: hasil disimpan milik bawahan dan langsung final saat Submit Penilaian.</p>
                        <label class="block text-sm">Lampiran
                            <select name="attachment_policy" class="block w-full border-gray-300 rounded-lg" required>
                                @foreach(['none'=>'Tidak diperlukan','optional'=>'Opsional','required'=>'Wajib'] as $key=>$label)<option value="{{ $key }}" @selected(old('attachment_policy','optional')===$key)>{{ $label }}</option>@endforeach
                            </select>
                        </label>
                        <label class="block text-sm">Bobot asli tugas dalam divisi (%)
                            <input name="default_weight" x-model="newWeight" type="number" min="0.01" max="100" step="0.01" value="{{ old('default_weight') }}" required class="block w-full border-gray-300 rounded-lg">
                        </label>
                        @include('tasks.partials.weight-plan')
                        <div class="p-4 space-y-3 text-xs leading-relaxed text-teal-900 border border-teal-100 rounded-xl bg-teal-50" x-show="!bulkEnabled" aria-live="polite">
                            <p class="font-semibold">Total bobot asli KPI Tugas</p>
                            <p x-show="!periodEnd || !divisionScope || !selected.length">Pilih Bulan KPI, tanggal tugas, divisi, dan penerima untuk melihat porsi Tugas dan Hasil yang berlaku.</p>
                            <p x-show="weightGuidanceLoading" x-cloak>Memuat komposisi...</p>
                            <p x-show="weightGuidanceError" x-text="weightGuidanceError" x-cloak class="text-amber-800"></p>
                            <template x-if="weightGuidance">
                                <div class="space-y-3">
                                    <p class="font-medium" x-text="weightGuidance.division + ' / ' + weightGuidance.month"></p>
                                    <template x-for="budget in weightGuidance.budgets" :key="budget.key">
                                        <div class="pt-2 border-t border-teal-200">
                                            <p class="font-semibold" x-text="budget.label"></p>
                                            <template x-if="budget.target_percent !== null">
                                                <div class="space-y-1">
                                                    <p>Total bobot asli KPI Tugas (target <span x-text="percent(budget.target_percent)"></span>):
                                                        <strong x-text="percent(projectedWeight(budget))"
                                                            :class="Math.abs(weightDifference(budget)) < 0.000001 ? 'text-green-700' : (weightDifference(budget) > 0 ? 'text-red-700' : 'text-amber-800')"></strong>
                                                    </p>
                                                    <p>Bobot tugas yang sudah ada <span x-text="percent(budget.existing_weight)"></span> + tugas baru <span x-text="percent(newWeight || 0)"></span>.</p>
                                                    <p x-show="Math.abs(weightDifference(budget)) < 0.000001" class="font-medium text-green-700">Total sudah sesuai target.</p>
                                                    <p x-show="weightDifference(budget) < -0.000001" class="font-medium text-amber-800">Masih kurang <span x-text="percent(-weightDifference(budget))"></span> dari target.</p>
                                                    <p x-show="weightDifference(budget) > 0.000001" class="font-medium text-red-700">Melebihi target sebesar <span x-text="percent(weightDifference(budget))"></span>. Sesuaikan kembali melalui Atur Bobot setelah tugas disimpan. KPI gabungan menunggu sampai total bobot sesuai.</p>
                                                    <p x-show="budget.status === 'configured'">Porsi Hasil divisi: <span x-text="percent(budget.result_percent)"></span>.</p>
                                                </div>
                                            </template>
                                            <p x-show="budget.unweighted_count > 0" class="mt-1 text-amber-800"><span x-text="budget.unweighted_count"></span> tugas lama belum diberi bobot dan belum menambah total di atas. Lengkapi melalui Atur Bobot.</p>
                                            <p x-show="budget.status === 'missing'" class="text-amber-800">Komposisi divisi ini belum diatur untuk penerima dan bulan tersebut. Atur komposisi sebelum menyesuaikan bobot.</p>
                                            <p x-show="budget.status === 'legacy'">Periode tanpa komposisi: target 100% dan total tugas lama dihitung per orang lintas divisi.</p>
                                        </div>
                                    </template>
                                </div>
                            </template>
                            <p>Total di atas mencakup tugas aktif yang sudah ada ditambah bobot tugas baru, per penerima pada Bulan KPI terpilih. Untuk periode berkomposisi, hanya tugas dalam divisi yang dipilih yang dijumlahkan. Contoh: target 20% bisa dibagi menjadi dua tugas masing-masing 10%.</p>
                            <p>Bobot yang diisi diterapkan kepada setiap penerima terpilih. Jika porsinya berbeda antar penerima, sesuaikan bobot personal melalui Atur Bobot. Konversi ke KPI akhir dihitung otomatis.</p>
                        </div>
                    </section>
                    {{-- Mode & Periode --}}

                    <section data-task-period class="p-4 bg-white border shadow-sm border-slate-200 rounded-2xl sm:p-5">

                        <h3 class="mb-4 text-sm font-semibold tracking-tight text-slate-800">Mode & Periode</h3>
                        <label class="block mb-4 text-sm font-medium text-slate-700">Bulan KPI <span class="text-red-500">*</span>
                            <input type="month" name="kpi_month" x-model="kpiMonth" value="{{ old('kpi_month',now()->format('Y-m')) }}" required class="block w-full mt-2 text-sm border-slate-300 rounded-xl">
                            <span class="block mt-1 text-xs font-normal text-slate-500">Pilih bulan penilaian. Seluruh tanggal tugas berada dalam bulan ini.</span>
                        </label>

                        <div class="grid grid-cols-1 gap-2 mb-4 sm:grid-cols-3">

                            <label
                                class="flex items-center gap-2 px-3 py-2.5 border-2 rounded-lg cursor-pointer transition"
                                :class="repeatMode === 'once' ? 'border-teal-500 bg-teal-50' :
                                
                                    'border-gray-200 hover:border-gray-300'">

                                <input type="radio" name="repeat_mode" value="once" x-model="repeatMode"
                                    class="text-teal-600">

                                <span class="text-sm font-medium">Sekali</span>

                            </label>

                            <label
                                class="flex items-center gap-2 px-3 py-2.5 border-2 rounded-lg cursor-pointer transition"
                                :class="repeatMode === 'daily_split' ? 'border-teal-500 bg-teal-50' :
                                
                                    'border-gray-200 hover:border-gray-300'">

                                <input type="radio" name="repeat_mode" value="daily_split" x-model="repeatMode"
                                    class="text-teal-600">

                                <span class="text-sm font-medium">Harian</span>

                            </label>

                            <label
                                class="flex items-center gap-2 px-3 py-2.5 border-2 rounded-lg cursor-pointer transition"
                                :class="repeatMode === 'cumulative' ? 'border-teal-500 bg-teal-50' :
                                
                                    'border-gray-200 hover:border-gray-300'">

                                <input type="radio" name="repeat_mode" value="cumulative" x-model="repeatMode"
                                    class="text-teal-600">

                                <span class="text-sm font-medium">Kumulatif</span>

                            </label>

                        </div>

                        <p class="p-2.5 mb-4 text-xs text-slate-500 rounded-lg bg-gray-50"
                            x-show="repeatMode === 'daily_split'" x-cloak>

                            Entry akan digenerate otomatis untuk setiap tanggal yang ditandai sebagai hari kerja dalam

                            rentang periode di bawah.

                        </p>

                        <div x-show="repeatMode === 'once'" x-cloak class="mb-3">
                            <label class="block text-sm font-medium text-slate-700">Tanggal Tugas <span class="text-red-500">*</span>
                                <input type="date" name="task_date" x-model="taskDate" :min="monthStart()" :max="monthEnd()" :required="repeatMode === 'once'" :disabled="repeatMode !== 'once'" class="block w-full mt-2 text-sm border-slate-300 rounded-xl">
                            </label>
                            <p class="mt-2 text-xs text-slate-500">Tugas Sekali diisi pada tanggal ini. Keputusan atasan dapat diberikan kemudian sesuai aturan penilaian.</p>
                        </div>
                        <div class="grid grid-cols-1 gap-3 sm:grid-cols-2" x-show="repeatMode !== 'once'" x-cloak>

                            <div>

                                <label class="block mb-1.5 text-sm font-medium text-slate-700">

                                    Periode Mulai <span class="text-red-500">*</span>

                                </label>

                                <input type="date" name="period_start" x-model="periodStart" :min="monthStart()" :max="monthEnd()" :required="repeatMode !== 'once'" :disabled="repeatMode === 'once'"
                                    class="w-full px-3 py-2.5 border border-slate-300 rounded-xl focus:outline-none focus:ring-2 focus:ring-teal-500 focus:border-teal-500 transition">

                            </div>

                            <div>

                                <label class="block mb-1.5 text-sm font-medium text-slate-700">

                                    Periode Selesai <span class="text-red-500">*</span>

                                </label>

                                <input type="date" name="period_end" x-model="rangeEnd" :min="periodStart || monthStart()" :max="monthEnd()" :required="repeatMode !== 'once'" :disabled="repeatMode === 'once'"
                                    class="w-full px-3 py-2.5 border border-slate-300 rounded-xl focus:outline-none focus:ring-2 focus:ring-teal-500 focus:border-teal-500 transition">

                            </div>

                        </div>

                    </section>

                    {{-- Divisi & Referensi --}}

                    <section class="p-4 bg-white border shadow-sm border-slate-200 rounded-2xl sm:p-5">

                        <h3 class="mb-4 text-sm font-semibold tracking-tight text-slate-800">Divisi &amp; Referensi</h3>

                        <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">

                            <div>

                                <label class="block mb-1.5 text-sm font-medium text-slate-700">Ruang Lingkup
                                    Divisi (wajib)</label>

                                <select name="division_scope" x-model="divisionScope" required
                                    class="w-full px-3 py-2.5 border border-slate-300 rounded-xl focus:outline-none focus:ring-2 focus:ring-teal-500 focus:border-teal-500 transition">

                                    <option value="">Pilih divisi</option>

                                    @foreach ($divisions as $division)
                                        <option value="{{ $division->id }}">{{ $division->name }}</option>
                                    @endforeach

                                </select>

                            </div>

                            <div>

                                <label class="block mb-1.5 text-sm font-medium text-slate-700">Tugas Referensi</label>

                                <select name="reference_task_id"
                                    class="w-full px-3 py-2.5 border border-slate-300 rounded-xl focus:outline-none focus:ring-2 focus:ring-teal-500 focus:border-teal-500 transition">

                                    <option value="">— Tidak ada —</option>

                                    @foreach ($previousTasks as $prev)
                                        <option value="{{ $prev->id }}"
                                            {{ old('reference_task_id') == $prev->id ? 'selected' : '' }}>

                                            {{ $prev->title }}

                                        </option>
                                    @endforeach

                                </select>

                            </div>

                        </div>

                    </section>

                </div>

                <div class="min-w-0 space-y-5 lg:col-span-5 lg:row-span-3">
                    {{-- Assignee --}}

                    <section
                        class="p-4 bg-white border shadow-sm border-slate-200 rounded-2xl sm:p-5 lg:sticky lg:top-6">

                        <div class="flex items-center justify-between mb-1">

                            <h3 class="text-sm font-semibold tracking-tight text-slate-800">

                                Assign Ke <span class="text-red-500">*</span>

                            </h3>

                            <span class="text-xs font-medium text-teal-600 bg-teal-50 px-2 py-0.5 rounded-full"
                                x-text="selected.length + ' dipilih'"></span>

                        </div>

                        <p class="mb-3 text-xs text-slate-400">

                            Centang penerima. <span x-show="trackingMode === 'numeric'">Gunakan Target umum untuk pengisian sekaligus, lalu sesuaikan target per orang bila berbeda.</span>
                            <strong x-show="trackingMode === 'numeric' && repeatMode !== 'cumulative' && proportional">Wajib lebih dari nol untuk penilaian proporsional.</strong>

                        </p>

                        <div class="grid min-w-0 grid-cols-1 gap-2 mb-3 sm:grid-cols-2">

                            <select x-model="roleFilter" class="w-full min-w-0 text-sm border-gray-300 rounded-lg"><option value="">Semua role</option><option value="fo">FO</option><option value="manager">AM</option><option value="korwil">Korwil</option><option value="staff">Staff</option><option value="kadiv">Kadiv</option></select>
                            <select x-model="branchFilter" class="w-full min-w-0 text-sm border-gray-300 rounded-lg"><option value="">Semua cabang</option>@foreach($branches as $branch)<option value="{{ $branch->id }}">{{ $branch->name }}</option>@endforeach</select>
                            <input type="text" x-model="search" placeholder="Cari nama..."
                                class="w-full min-w-0 px-3 py-2 text-sm border border-gray-300 rounded-lg sm:col-span-2 focus:outline-none focus:ring-2 focus:ring-teal-500">

                            <label
                                class="flex min-w-0 items-center gap-2 px-3 py-2 text-sm border cursor-pointer border-slate-200 rounded-xl bg-gray-50 sm:col-span-2">

                                <input type="checkbox"
                                    @change="toggleAll(visibleIds(), $event.target.checked)"
                                    class="w-4 h-4 text-teal-600 border-gray-300 rounded focus:ring-teal-500">

                                <span class="font-medium text-gray-600">Pilih hasil filter</span>

                            </label>

                        </div>

                        <div x-show="trackingMode === 'numeric'" x-cloak data-bulk-target class="p-3 mb-3 space-y-3 border border-teal-100 rounded-xl bg-teal-50">
                            <label for="bulk-target" class="block text-sm font-semibold text-teal-900">Target umum <span x-text="unitType === 'currency' ? '(Rp)' : (unitType === 'percent' ? '(%)' : (unit ? '(' + unit + ')' : ''))"></span></label>
                            <input id="bulk-target" type="text" inputmode="decimal" x-model="bulkTarget"
                                @input="bulkTargetMessage = ''; bulkTargetError = ''"
                                placeholder="Contoh: 1000000 atau 1000000,50" aria-describedby="bulk-target-help bulk-target-error"
                                :aria-invalid="bulkTargetError ? 'true' : 'false'"
                                :disabled="trackingMode !== 'numeric'"
                                class="w-full min-w-0 px-3 py-2.5 text-sm border border-gray-300 rounded-lg">
                            <button type="button" @click="applyBulkTarget()"
                                :disabled="!selected.length || missingTargetCount() === 0"
                                :class="!selected.length || missingTargetCount() === 0 ? 'opacity-50 cursor-not-allowed' : 'hover:bg-teal-800'"
                                class="w-full px-3 py-3 text-sm font-semibold text-white bg-teal-700 rounded-lg">
                                Isi target yang kosong (<span x-text="missingTargetCount()"></span>)
                            </button>
                            <p id="bulk-target-help" class="text-xs leading-relaxed text-teal-900">Berlaku untuk semua penerima terpilih, termasuk yang tersembunyi oleh filter. Target yang sudah terisi tetap dipertahankan. Gunakan angka tanpa pemisah ribuan.</p>
                            <p x-show="bulkTargetMessage" x-text="bulkTargetMessage" role="status" class="text-xs font-medium text-teal-800" x-cloak></p>
                            <p id="bulk-target-error" x-show="bulkTargetError" x-text="bulkTargetError" role="alert" class="text-xs font-medium text-red-700" x-cloak></p>
                        </div>

                        <div
                            class="overflow-y-auto border border-gray-200 divide-y divide-gray-100 rounded-lg max-h-80">

                            @forelse ($eligibleAssignees as $assignee)
                                <div x-show="matches(roster.find(p => p.id === '{{ $assignee->id }}'))"
                                    class="px-3 py-2.5">

                                    <div class="flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between">

                                        <label class="flex items-center flex-1 min-w-0 gap-3 cursor-pointer">

                                            <input type="checkbox" name="assignee_ids[]" value="{{ $assignee->id }}"
                                                x-model="selected"
                                                class="w-4 h-4 text-teal-600 border-gray-300 rounded shrink-0 focus:ring-teal-500">

                                            <div class="min-w-0">

                                                <p class="text-sm font-medium truncate text-slate-800">

                                                    {{ $assignee->name }}</p>

                                                @if ($assignee->getRoleNames()->count() > 1)
                                                    <p class="text-xs truncate text-slate-400">

                                                        {{ $assignee->division?->name }} ·

                                                        {{ $assignee->getRoleNames()[1] }}

                                                    </p>
                                                @endif

                                            </div>

                                        </label>

                                        <div x-show="trackingMode === 'numeric' && selected.includes('{{ $assignee->id }}')" x-transition x-cloak
                                            class="flex items-center gap-2 sm:ml-3 sm:shrink-0">

                                            <div class="relative">

                                                <span x-show="unitType === 'currency'"
                                                    class="absolute -translate-y-1/2 left-2.5 top-1/2 text-xs text-slate-400">Rp</span>

                                                <input type="number" step="0.01" min="0"
                                                    :min="trackingMode === 'numeric' && repeatMode !== 'cumulative' && proportional ? 0.01 : 0"
                                                    :required="trackingMode === 'numeric' && repeatMode !== 'cumulative' && proportional && selected.includes('{{ $assignee->id }}')"
                                                    name="individual_targets[{{ $assignee->id }}]"
                                                    x-model="targets[{{ $assignee->id }}]"
                                                    :max="unitType === 'percent' ? 100 : null"
                                                    :class="unitType === 'currency' ? 'pl-8' : 'pl-3'"
                                                    placeholder="Target"
                                                    class="w-28 sm:w-32 pr-2 py-1.5 text-sm border border-slate-300 rounded-xl focus:outline-none focus:ring-2 focus:ring-teal-500 focus:border-teal-500 transition">

                                                <span x-show="unitType === 'percent'"
                                                    class="absolute -translate-y-1/2 right-2.5 top-1/2 text-xs text-slate-400">%</span>

                                            </div>

                                        </div>

                                    </div>

                                    <p class="mt-1 text-xs font-medium text-teal-600 sm:text-right"
                                        x-show="selected.includes('{{ $assignee->id }}') && !isTargetEmpty(targets[{{ $assignee->id }}])"
                                        x-cloak x-text="'Target: ' + fmt(targets[{{ $assignee->id }}])"></p>

                                </div>

                            @empty

                                <p class="py-6 text-sm text-center text-slate-400">Tidak ada orang yang bisa Anda
                                    assign.

                                </p>
                            @endforelse

                        </div>

                        <p class="mt-2 text-xs text-slate-400" x-show="trackingMode === 'numeric' && selected.length > 0" x-cloak>

                            <span x-text="filledTargets"></span> dari <span x-text="selected.length"></span> orang
                            sudah

                            diberi target.

                            <span x-show="trackingMode === 'numeric' && repeatMode !== 'cumulative' && proportional">Target positif wajib untuk penilaian proporsional.</span>
                            <span x-show="trackingMode === 'numeric' && repeatMode !== 'cumulative' && !proportional">Tanpa target, angka lebih dari nol yang diterima dianggap tercapai.</span>

                        </p>

                    </section>


                    <div class="flex items-start gap-2 p-3 text-xs text-blue-700 rounded-lg bg-blue-50">

                        <span>ℹ️</span>

                        <span>Bobot default diterapkan sekaligus. Pastikan total bobot tugas sesuai komposisi KPI divisi.</span>

                    </div>

                </div>

                <div
                    class="sticky bottom-0 z-20 flex justify-end gap-3 px-4 py-3 -mx-4 border-t border-slate-200 bg-white/95 backdrop-blur sm:static sm:bg-transparent sm:border-0 sm:backdrop-blur-none sm:p-0 sm:-mx-0 lg:col-span-12">

                    <a href="{{ route('dashboard') }}"
                        class="px-5 py-2.5 text-sm font-medium text-slate-700 transition bg-slate-100 rounded-xl hover:bg-slate-200 focus:outline-none focus:ring-2 focus:ring-slate-300 focus:ring-offset-2">

                        Batal

                    </a>

                    <button type="submit"
                        class="px-5 py-2.5 text-sm font-semibold text-white transition bg-teal-600 rounded-xl hover:bg-teal-700 focus:outline-none focus:ring-2 focus:ring-teal-500 focus:ring-offset-2 shadow-sm">

                        Simpan Tugas

                    </button>

                </div>

            </form>

        </div>

    </div>

</x-app-layout>
