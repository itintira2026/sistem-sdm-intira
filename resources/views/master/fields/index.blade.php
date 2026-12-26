<x-app-layout>
    <x-slot name="header">
        <h2 class="text-xl font-semibold text-gray-800">⚙️ Field Laporan</h2>
        <p class="mt-1 text-sm text-gray-500">
            @if ($isSuper)
                Semua divisi.
            @else
                Divisi {{ $myDivision?->name }}: Anda mengelola field divisi Anda dan hanya melihat field Umum.
            @endif
        </p>
    </x-slot>

    @php
        $sourceLabels = ['form' => 'Form FO', 'upload' => 'Upload Kadiv', 'daily' => 'Laporan harian'];
        $inp = 'px-3 py-2 text-sm border border-gray-300 rounded-lg focus:ring-2 focus:ring-teal-500';
        $flt = $filters;
        $filtered =
            $flt['q'] !== '' ||
            $flt['category_id'] ||
            $flt['source'] ||
            $flt['status'] ||
            $flt['catalog'] !== 'available' ||
            $flt['data'] ||
            $flt['division'] ||
            $flt['sort'] !== 'default';
    @endphp

    <div class="py-8">
        <div class="mx-auto max-w-7xl sm:px-6 lg:px-8">
            <div class="p-4 mb-4 text-sm text-teal-900 bg-teal-50 border border-teal-100 rounded-lg">
                <strong>Indikator sudah tidak relevan?</strong> Gunakan <strong>Arsipkan dari katalog</strong> agar tidak ditawarkan untuk template baru. Template yang sudah memakai indikator ini tetap berjalan, termasuk isian dan penilaiannya. Arsip dapat dipulihkan. Nonaktifkan hanya untuk indikator yang belum dipakai dan belum memiliki data.
            </div>

            @if (session('success'))
                <div class="p-4 mb-4 text-green-700 bg-green-100 rounded-lg">{{ session('success') }}</div>
            @endif
            @if (session('error'))
                <div class="p-4 mb-4 text-red-700 bg-red-100 rounded-lg">{{ session('error') }}</div>
            @endif
            @if ($errors->any())
                <div class="p-4 mb-4 text-red-700 bg-red-100 rounded-lg">
                    <ul class="ml-4 list-disc">
                        @foreach ($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">

                {{-- TABEL --}}
                <div class="lg:col-span-2">
                    <div class="overflow-hidden bg-white rounded-lg shadow-sm">

                        <form method="GET" action="{{ route('master.fields.index') }}"
                            class="flex flex-wrap items-end gap-2 px-5 py-4 border-b border-gray-100">
                            <div class="flex-1 min-w-[10rem]">
                                <label class="block mb-1 text-xs font-medium text-gray-500">Cari</label>
                                <input type="text" name="q" value="{{ $flt['q'] }}"
                                    placeholder="Nama atau kode" class="w-full {{ $inp }}">
                            </div>
                            <div>
                                <label class="block mb-1 text-xs font-medium text-gray-500">Kategori</label>
                                <select name="category_id" onchange="this.form.submit()" class="{{ $inp }}">
                                    <option value="">Semua</option>
                                    @foreach ($categories as $cat)
                                        <option value="{{ $cat->id }}"
                                            {{ $flt['category_id'] == $cat->id ? 'selected' : '' }}>{{ $cat->name }}
                                        </option>
                                    @endforeach
                                </select>
                            </div>
                            @if ($isSuper)
                                <div>
                                    <label class="block mb-1 text-xs font-medium text-gray-500">Divisi</label>
                                    <select name="division" onchange="this.form.submit()" class="{{ $inp }}">
                                        <option value="">Semua</option>
                                        <option value="umum" {{ $flt['division'] === 'umum' ? 'selected' : '' }}>Umum
                                        </option>
                                        @foreach ($divisions as $d)
                                            <option value="{{ $d->id }}"
                                                {{ (string) $flt['division'] === (string) $d->id ? 'selected' : '' }}>
                                                {{ $d->name }}</option>
                                        @endforeach
                                    </select>
                                </div>
                            @endif
                            <div>
                                <label class="block mb-1 text-xs font-medium text-gray-500">Sumber</label>
                                <select name="source" onchange="this.form.submit()" class="{{ $inp }}">
                                    <option value="">Semua</option>
                                    @foreach ($sourceLabels as $key => $label)
                                        <option value="{{ $key }}"
                                            {{ $flt['source'] === $key ? 'selected' : '' }}>{{ $label }}
                                        </option>
                                    @endforeach
                                </select>
                            </div>
                            <div>
                                <label class="block mb-1 text-xs font-medium text-gray-500">Status</label>
                                <select name="status" onchange="this.form.submit()" class="{{ $inp }}">
                                    <option value="">Semua</option>
                                    <option value="active" {{ $flt['status'] === 'active' ? 'selected' : '' }}>Aktif
                                    </option>
                                    <option value="inactive" {{ $flt['status'] === 'inactive' ? 'selected' : '' }}>
                                        Nonaktif</option>
                                </select>
                            </div>
                            <div>
                                <label class="block mb-1 text-xs font-medium text-gray-500">Katalog</label>
                                <select name="catalog" onchange="this.form.submit()" class="{{ $inp }}">
                                    <option value="available" @selected($flt['catalog'] === 'available')>Tersedia</option>
                                    <option value="archived" @selected($flt['catalog'] === 'archived')>Diarsipkan</option>
                                    <option value="all" @selected($flt['catalog'] === 'all')>Semua</option>
                                </select>
                            </div>
                            <div>
                                <label class="block mb-1 text-xs font-medium text-gray-500">Data</label>
                                <select name="data" onchange="this.form.submit()" class="{{ $inp }}">
                                    <option value="">Semua</option>
                                    <option value="ada" {{ $flt['data'] === 'ada' ? 'selected' : '' }}>🔒 Sudah ada
                                        data</option>
                                    <option value="belum" {{ $flt['data'] === 'belum' ? 'selected' : '' }}>Belum ada
                                        data</option>
                                </select>
                            </div>
                            <div>
                                <label class="block mb-1 text-xs font-medium text-gray-500">Urutkan</label>
                                <select name="sort" onchange="this.form.submit()" class="{{ $inp }}">
                                    <option value="default" {{ $flt['sort'] === 'default' ? 'selected' : '' }}>Urutan
                                        form</option>
                                    <option value="name" {{ $flt['sort'] === 'name' ? 'selected' : '' }}>Nama A-Z
                                    </option>
                                    <option value="active" {{ $flt['sort'] === 'active' ? 'selected' : '' }}>Aktif dulu
                                    </option>
                                    <option value="newest" {{ $flt['sort'] === 'newest' ? 'selected' : '' }}>Terbaru
                                    </option>
                                </select>
                            </div>
                            <button type="submit"
                                class="px-4 py-2 text-sm text-white bg-teal-600 rounded-lg hover:bg-teal-700">Cari</button>
                            @if ($filtered)
                                <a href="{{ route('master.fields.index') }}"
                                    class="px-3 py-2 text-sm text-gray-600 border border-gray-300 rounded-lg hover:bg-gray-50">Reset</a>
                            @endif
                        </form>

                        <div class="px-5 py-2 text-xs text-gray-400 border-b border-gray-100">{{ $fields->count() }}
                            field ditampilkan</div>

                        <div class="overflow-x-auto">
                            <table class="w-full text-sm">
                                <thead class="text-xs text-gray-500 uppercase bg-gray-50">
                                    <tr>
                                        <th class="px-4 py-3 text-left">Nama Field</th>
                                        <th class="px-4 py-3 text-left">Divisi</th>
                                        <th class="px-4 py-3 text-left">Kategori</th>
                                        <th class="px-4 py-3 text-left">Tipe / Sumber</th>
                                        <th class="px-4 py-3 text-center">Wajib</th>
                                        <th class="px-4 py-3 text-center">Status</th>
                                        <th class="px-4 py-3 text-left">Data</th>
                                        <th class="px-4 py-3 text-center">Aksi</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-gray-100">
                                    @forelse ($fields as $field)
                                        <tr class="hover:bg-gray-50">
                                            <td class="px-4 py-3">
                                                <p class="font-medium text-gray-800">{{ $field->name }}</p>
                                                @if($field->archived_at)<span class="inline-block mt-1 px-2 py-0.5 text-xs text-amber-800 bg-amber-50 rounded">Diarsipkan dari katalog</span>@endif
                                                <code class="text-xs text-gray-400">{{ $field->code }}</code>
                                                @if ($field->help_text)
                                                    <p class="text-xs italic text-gray-400 mt-0.5">
                                                        {{ $field->help_text }}</p>
                                                @endif
                                            </td>
                                            <td class="px-4 py-3">
                                                @if ($field->ownerDivision)
                                                    <span
                                                        class="px-2 py-0.5 text-xs text-indigo-700 bg-indigo-100 rounded-full">{{ $field->ownerDivision->name }}</span>
                                                @else
                                                    <span
                                                        class="px-2 py-0.5 text-xs text-gray-600 bg-gray-100 rounded-full">Umum</span>
                                                @endif
                                            </td>
                                            <td class="px-4 py-3 text-xs text-gray-600">
                                                {{ $field->category->name ?? '-' }}</td>
                                            <td class="px-4 py-3">
                                                <p class="text-xs text-gray-700">
                                                    {{ $inputTypes[$field->input_type] ?? $field->input_type }}</p>
                                                <p class="text-[11px] text-gray-400">
                                                    {{ $sourceLabels[$field->input_source] ?? $field->input_source }}
                                                </p>
                                            </td>
                                            <td class="px-4 py-3 text-center">{{ $field->is_required ? '✅' : '—' }}
                                            </td>
                                            <td class="px-4 py-3 text-center">
                                                @if ($field->is_active)
                                                    <span
                                                        class="px-2 py-0.5 text-xs font-semibold text-green-700 bg-green-100 rounded-full">Aktif</span>
                                                @else
                                                    <span
                                                        class="px-2 py-0.5 text-xs font-semibold text-gray-500 bg-gray-100 rounded-full">Nonaktif</span>
                                                @endif
                                            </td>
                                            <td class="px-4 py-3 space-y-1">
                                                @if ($field->locked)
                                                    <span
                                                        class="inline-block px-2 py-0.5 text-[11px] font-semibold text-red-700 bg-red-100 rounded-full"
                                                        title="Laporan FO: {{ $field->details_count }} · Upload: {{ $field->targets_count }} · Isian harian: {{ $field->daily_entries_count }} · Lampiran: {{ $field->daily_attachments_count }}">
                                                        🔒 Ada data
                                                    </span>
                                                @endif
                                                @if ($field->used_in_template)
                                                    <span
                                                        class="inline-block px-2 py-0.5 text-[11px] font-semibold text-blue-700 bg-blue-100 rounded-full"
                                                        title="Dipakai di {{ $field->template_items_count }} item template">
                                                        📌 Dipakai template
                                                    </span>
                                                @endif
                                                @if (!$field->locked && !$field->used_in_template)
                                                    <span class="text-[11px] text-gray-400">Belum dipakai</span>
                                                @endif
                                            </td>
                                            <td class="px-4 py-3 text-center">
                                                @if ($field->can_manage)
                                                    <div class="flex flex-wrap justify-center gap-2">
                                                        <button type="button"
                                                            onclick="openEditField({{ $field->toJson() }})"
                                                            class="px-2 py-1 text-xs text-blue-700 rounded bg-blue-50 hover:bg-blue-100">Edit</button>
                                                        <form method="POST" action="{{ route($field->archived_at ? 'master.fields.restore' : 'master.fields.archive', $field) }}"
                                                            onsubmit="return confirm('{{ $field->archived_at ? 'Pulihkan indikator ke katalog? Status aktif tidak berubah dan tidak otomatis masuk ke template.' : 'Arsipkan dari katalog? Template yang sudah memakai indikator ini, data, dan penilaiannya tetap berjalan.' }}')">
                                                            @csrf
                                                            <button type="submit" class="px-2 py-1 text-xs text-amber-800 rounded bg-amber-50 hover:bg-amber-100">{{ $field->archived_at ? 'Pulihkan' : 'Arsipkan dari katalog' }}</button>
                                                        </form>
                                                        @if ($field->deletable)
                                                            <form method="POST"
                                                                action="{{ route('master.fields.destroy', $field->id) }}"
                                                                onsubmit="return confirm('Hapus field {{ $field->name }}?')">
                                                                @csrf @method('DELETE')
                                                                <button type="submit"
                                                                    class="px-2 py-1 text-xs text-red-700 rounded bg-red-50 hover:bg-red-100">Hapus</button>
                                                            </form>
                                                        @else
                                                            <button type="button" disabled
                                                                title="Sudah dipakai atau memiliki data. Gunakan Arsipkan dari katalog."
                                                                class="px-2 py-1 text-xs text-gray-400 bg-gray-100 rounded cursor-not-allowed">Hapus</button>
                                                        @endif
                                                    </div>
                                                @else
                                                    <span class="text-xs text-gray-400">Hanya lihat</span>
                                                @endif
                                            </td>
                                        </tr>
                                    @empty
                                        <tr>
                                            <td colspan="8" class="p-10 text-center text-gray-400">Tidak ada field
                                                untuk filter ini.</td>
                                        </tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>

                {{-- FORM --}}
                <div class="lg:col-span-1">
                    <div class="sticky p-5 bg-white rounded-lg shadow-sm top-4" id="fieldFormCard">
                        <h3 class="mb-4 font-semibold text-gray-800" id="fieldFormTitle">➕ Tambah Field</h3>

                        <form id="fieldForm" method="POST" action="{{ route('master.fields.store') }}">
                            @csrf
                            <span id="fieldMethodField"></span>

                            <div class="space-y-3">
                                <div id="lockNote" class="hidden p-2 text-xs text-red-700 rounded bg-red-50">
                                    🔒 Field ini sudah punya data. Kode, tipe, level, cara kumpul, dan sumber nilai
                                    tidak bisa diubah.
                                    Arsipkan dari katalog dan buat indikator baru untuk kebutuhan berikutnya.
                                </div>

                                <div>
                                    <label class="block mb-1 text-xs font-medium text-gray-600">Nama Field <span
                                            class="text-red-500">*</span></label>
                                    <input type="text" name="name" id="fInputName" required
                                        class="w-full {{ $inp }}" placeholder="e.g. Omset Harian">
                                </div>

                                <div>
                                    <label class="block mb-1 text-xs font-medium text-gray-600">Kode <span
                                            class="text-red-500">*</span></label>
                                    <input type="text" name="code" id="fInputCode" required
                                        class="w-full {{ $inp }}" placeholder="e.g. mb_omset">
                                </div>

                                @if ($isSuper)
                                    <div>
                                        <label class="block mb-1 text-xs font-medium text-gray-600">Divisi Pemilik
                                            <span class="text-red-500">*</span></label>
                                        <select name="owner_division_id" id="fInputOwner" required
                                            class="w-full {{ $inp }}">
                                            <option value="">Pilih divisi pemilik</option>
                                            <option value="umum">Umum (semua divisi)</option>
                                            @foreach ($divisions as $d)
                                                <option value="{{ $d->id }}">{{ $d->name }}</option>
                                            @endforeach
                                        </select>
                                        <p class="mt-0.5 text-xs text-gray-400">Kadiv hanya mengelola field divisinya.
                                            Field Umum hanya diubah superadmin.</p>
                                    </div>
                                @else
                                    <div class="p-2 text-xs text-indigo-700 rounded bg-indigo-50">
                                        Divisi pemilik: <strong>{{ $myDivision?->name }}</strong> (otomatis)
                                    </div>
                                @endif

                                <div>
                                    <label class="block mb-1 text-xs font-medium text-gray-600">Kategori</label>
                                    <select name="category_id" id="fInputCategory"
                                        class="w-full {{ $inp }}">
                                        <option value="">Otomatis: KPI
                                            {{ $myDivision?->name ?? 'divisi pemilik' }}</option>
                                        @foreach ($categories as $cat)
                                            <option value="{{ $cat->id }}">{{ $cat->name }}</option>
                                        @endforeach
                                    </select>
                                </div>

                                <div>
                                    <label class="block mb-1 text-xs font-medium text-gray-600">Tipe Input <span
                                            class="text-red-500">*</span></label>
                                    <select name="input_type" id="fInputType" required
                                        class="w-full {{ $inp }}">
                                        <option value="">Pilih Tipe</option>
                                        @foreach ($inputTypes as $key => $label)
                                            <option value="{{ $key }}">{{ $label }}</option>
                                        @endforeach
                                    </select>
                                </div>

                                <div>
                                    <label class="block mb-1 text-xs font-medium text-gray-600">Sumber Nilai</label>
                                    <select name="input_source" id="fInputSource"
                                        class="w-full {{ $inp }}">
                                        @foreach (config('daily_report_fo.input_sources') as $key => $label)
                                            <option value="{{ $key }}">{{ $label }}</option>
                                        @endforeach
                                    </select>
                                    <p class="mt-0.5 text-xs text-gray-400">Pilih "Diupload Kadiv" untuk data yang
                                        tidak diisi FO (misal NPL, Grade D, Fraud).</p>
                                </div>

                                <div>
                                    <label class="block mb-1 text-xs font-medium text-gray-600">Jenis Lampiran</label>
                                    <select name="file_kind" id="fInputFileKind" class="w-full {{ $inp }}">
                                        <option value="any">Bebas (gambar dan dokumen)</option>
                                        <option value="image">Gambar saja (jpg, png)</option>
                                        <option value="document">Dokumen saja (pdf, xlsx, docx)</option>
                                    </select>
                                    <p class="mt-0.5 text-xs text-gray-400">Hanya berlaku untuk tipe Lampiran.</p>
                                </div>

                                <div class="grid grid-cols-2 gap-3">
                                    <div>
                                        <label class="block mb-1 text-xs font-medium text-gray-600">Level Input</label>
                                        <select name="level" id="fInputLevel" class="w-full {{ $inp }}">
                                            <option value="user">Per orang</option>
                                            <option value="branch">Per cabang</option>
                                        </select>
                                    </div>
                                    <div>
                                        <label class="block mb-1 text-xs font-medium text-gray-600">Cara Kumpul</label>
                                        <select name="collect_mode" id="fInputCollect"
                                            class="w-full {{ $inp }}">
                                            <option value="sum">Dijumlah</option>
                                            <option value="latest">Nilai terakhir</option>
                                        </select>
                                    </div>
                                </div>

                                <div>
                                    <label class="block mb-1 text-xs font-medium text-gray-600">Rumus Skor</label>
                                    <select name="formula" id="fInputFormula" class="w-full {{ $inp }}">
                                        <option value="">Tidak dinilai</option>
                                        @foreach (config('daily_report_fo.formulas') as $key => $label)
                                            <option value="{{ $key }}">{{ $label }}</option>
                                        @endforeach
                                    </select>
                                    <p id="fFormulaHelp" class="mt-1 text-xs text-gray-500"></p>
                                </div>

                                <div class="{{ $isSuper ? 'grid grid-cols-2 gap-3' : '' }}">
                                    <div>
                                        <label class="block mb-1 text-xs font-medium text-gray-600">Arah</label>
                                        <select name="direction" id="fInputDirection"
                                            class="w-full {{ $inp }}">
                                            <option value="higher_better">Makin besar makin bagus</option>
                                            <option value="lower_better">Makin kecil makin bagus</option>
                                        </select>
                                    </div>
                                    @if ($isSuper)
                                        <div>
                                            <label class="block mb-1 text-xs font-medium text-gray-600">Divisi
                                                Penilaian</label>
                                            <select name="score_division" id="fInputDivision"
                                                class="w-full {{ $inp }}">
                                                <option value="">Ikut divisi pemilik</option>
                                                @foreach (config('daily_report_fo.score_divisions') as $key => $label)
                                                    <option value="{{ $key }}">{{ $label }}</option>
                                                @endforeach
                                            </select>
                                        </div>
                                    @endif
                                </div>

                                <div>
                                    <label class="block mb-1 text-xs font-medium text-gray-600">Help Text</label>
                                    <input type="text" name="help_text" id="fInputHelp"
                                        class="w-full {{ $inp }}"
                                        placeholder="Petunjuk pengisian (opsional)">
                                </div>

                                <div>
                                    <label class="block mb-1 text-xs font-medium text-gray-600">Urutan</label>
                                    <input type="number" name="order" id="fInputOrder" min="0"
                                        value="0" class="w-full {{ $inp }}">
                                </div>

                                <div class="flex items-center gap-4">
                                    <label class="flex items-center gap-2 text-sm text-gray-700">
                                        <input type="checkbox" name="is_required" id="fInputRequired" value="1"
                                            class="w-4 h-4 text-teal-600 border-gray-300 rounded">
                                        Wajib Diisi
                                    </label>
                                    <label class="flex items-center gap-2 text-sm text-gray-700">
                                        <input type="checkbox" name="is_active" id="fInputActive" value="1"
                                            checked class="w-4 h-4 text-teal-600 border-gray-300 rounded">
                                        <input type="hidden" name="is_active" id="fActiveKeep" value="1" disabled>
                                        Aktif
                                    </label>
                                </div>
                                <p id="activeLockNote" class="hidden text-xs text-amber-800">Status aktif dikunci karena indikator sudah dipakai atau memiliki data. Gunakan Arsipkan dari katalog untuk menyembunyikannya dari pilihan baru.</p>
                            </div>

                            <div class="flex gap-2 mt-5">
                                <button type="submit"
                                    class="flex-1 px-4 py-2 text-sm text-white bg-teal-600 rounded-lg hover:bg-teal-700">💾
                                    Simpan</button>
                                <button type="button" onclick="resetFieldForm()"
                                    class="px-4 py-2 text-sm text-gray-600 border border-gray-300 rounded-lg hover:bg-gray-50">Reset</button>
                            </div>
                        </form>
                    </div>
                </div>

            </div>
        </div>
    </div>

    <script>
        const FORMULA_HELP = @json(config('daily_report_fo.formula_help'));
        const LOCKABLE = ['fInputType', 'fInputLevel', 'fInputCollect', 'fInputSource'];

        function showFormulaHelp() {
            const h = FORMULA_HELP[document.getElementById('fInputFormula').value];
            document.getElementById('fFormulaHelp').innerHTML = h ?
                `${h.desc}<br><span class="text-gray-400">Contoh: ${h.example}</span>` :
                'Field tidak ikut dinilai.';
        }

        function setLock(locked) {
            document.getElementById('fInputCode').readOnly = locked;
            document.getElementById('lockNote').classList.toggle('hidden', !locked);

            LOCKABLE.forEach(id => {
                const el = document.getElementById(id);
                el.style.pointerEvents = locked ? 'none' : '';
                el.style.opacity = locked ? '0.6' : '';
            });
        }

        function setIfPresent(id, value) {
            const el = document.getElementById(id);
            if (el) el.value = value;
        }

        function openEditField(field) {
            document.getElementById('fieldFormTitle').textContent = '✏️ Edit Field';
            document.getElementById('fieldForm').action = '/master/fields/' + field.id;
            document.getElementById('fieldMethodField').innerHTML = '<input type="hidden" name="_method" value="PUT">';

            document.getElementById('fInputName').value = field.name;
            document.getElementById('fInputCode').value = field.code;
            document.getElementById('fInputCategory').value = field.category_id;
            document.getElementById('fInputType').value = field.input_type;
            document.getElementById('fInputSource').value = field.input_source ?? 'form';
            document.getElementById('fInputFileKind').value = (field.validation_rules && field.validation_rules.kind) ||
                'any';
            document.getElementById('fInputLevel').value = field.level ?? 'user';
            document.getElementById('fInputCollect').value = field.collect_mode ?? 'sum';
            document.getElementById('fInputFormula').value = field.formula ?? '';
            document.getElementById('fInputDirection').value = field.direction ?? 'higher_better';
            document.getElementById('fInputHelp').value = field.help_text ?? '';
            document.getElementById('fInputOrder').value = field.order ?? 0;
            document.getElementById('fInputRequired').checked = field.is_required == 1;
            document.getElementById('fInputActive').checked = field.is_active == 1;
            setActiveLock(field.is_active && (field.locked || field.used_in_template));

            setIfPresent('fInputOwner', field.owner_division_id ?? 'umum');
            setIfPresent('fInputDivision', field.score_division ?? '');

            setLock(!!field.locked);
            showFormulaHelp();

            document.getElementById('fieldFormCard').scrollIntoView({
                behavior: 'smooth'
            });
        }

        function resetFieldForm() {
            document.getElementById('fieldFormTitle').textContent = '➕ Tambah Field';
            document.getElementById('fieldForm').action = '{{ route('master.fields.store') }}';
            document.getElementById('fieldMethodField').innerHTML = '';
            document.getElementById('fieldForm').reset();
            document.getElementById('fInputActive').checked = true;
            setActiveLock(false);

            setLock(false);
            showFormulaHelp();
        }

        document.getElementById('fInputFormula').addEventListener('change', showFormulaHelp);
        function setActiveLock(locked) {
            document.getElementById('fInputActive').disabled = !!locked;
            document.getElementById('fActiveKeep').disabled = !locked;
            document.getElementById('activeLockNote').classList.toggle('hidden', !locked);
        }
        document.addEventListener('DOMContentLoaded', showFormulaHelp);
    </script>
</x-app-layout>
