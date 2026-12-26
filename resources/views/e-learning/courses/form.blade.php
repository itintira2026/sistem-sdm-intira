<x-app-layout>
    <x-slot name="visualTheme">elearning</x-slot>
    <x-slot name="pageClass">elearning-ui</x-slot>

    @php
        $isEdit = $course !== null;
        $isLockedPublished = $isEdit && $course->status !== 'draft';
        $currentDivisions = collect(old('division_ids', $selectedDivisionIds))->map(fn ($id) => (int) $id)->all();
    @endphp

    <x-slot name="header">
        <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
            <div>
                <p class="text-xs font-bold tracking-wider uppercase text-[#0B6B2E]">Inisiasi Program</p>
                <h1 class="mt-0.5 text-xl font-bold tracking-tight text-slate-900 sm:text-2xl">
                    {{ $isEdit ? 'Ubah Event / Course Besar' : 'Buat Event / Course Besar Baru' }}
                </h1>
                <p class="mt-1 text-sm text-slate-600">
                    Kunci 1 target role peserta dan undang divisi terkait untuk mengisi modulnya masing-masing.
                </p>
            </div>
            <a href="{{ $isEdit ? route('e-learning-karyawan.courses.show', $course) : route('e-learning-karyawan.courses.index') }}" class="el-btn el-btn-secondary shrink-0">
                Kembali
            </a>
        </div>
    </x-slot>

    <div class="max-w-4xl px-4 py-6 mx-auto space-y-5 sm:px-6">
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

        <form method="POST"
            action="{{ $isEdit ? route('e-learning-karyawan.courses.update', $course) : route('e-learning-karyawan.courses.store') }}"
            class="p-5 space-y-6 el-card sm:p-6">
            @csrf
            @if ($isEdit)
                @method('PUT')
            @endif

            {{-- Section 1: Identitas & Sasaran Event --}}
            <div class="space-y-4">
                <h2 class="text-sm font-bold tracking-wide uppercase text-slate-500">1. Identitas &amp; Sasaran Event</h2>
                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <div class="sm:col-span-2">
                        <label for="title" class="block mb-1 text-sm font-semibold text-slate-700">Judul Event <span class="text-rose-600">*</span></label>
                        <input id="title" name="title" type="text" required value="{{ old('title', $course?->title) }}"
                            placeholder="Contoh: Program Onboarding Nasional Q4 2026" class="w-full el-input">
                    </div>

                    <div class="sm:col-span-2">
                        <label for="target_role" class="block mb-1 text-sm font-semibold text-slate-700">Target Role Peserta (Tunggal) <span class="text-rose-600">*</span></label>
                        @if ($isLockedPublished)
                            <input type="text" disabled value="{{ strtoupper(str_replace('_', ' ', $course->target_role)) }}" class="w-full bg-slate-50 el-input">
                        @else
                            <select id="target_role" name="target_role" required data-el-select2 data-placeholder="-- Pilih 1 Role Target --" class="w-full el-select">
                                <option value="">-- Pilih 1 Role Target --</option>
                                @foreach ($targetRoles as $role)
                                    <option value="{{ $role }}" @selected(old('target_role', $course?->target_role) === $role)>
                                        {{ $role === 'manager' ? 'Area Manager (AM)' : ($role === 'fo' ? 'FO' : strtoupper(str_replace('_', ' ', $role))) }}
                                    </option>
                                @endforeach
                            </select>
                        @endif
                    </div>

                    <div class="sm:col-span-2">
                        <label for="description" class="block mb-1 text-sm font-semibold text-slate-700">Deskripsi Event</label>
                        <textarea id="description" name="description" rows="3" class="w-full el-textarea"
                            placeholder="Jelaskan sasaran pembelajaran dan instruksi untuk Kadiv divisi terkait...">{{ old('description', $course?->description) }}</textarea>
                    </div>
                </div>
            </div>

            {{-- Section 2: Jadwal & Tenggat Waktu --}}
            <div class="pt-5 space-y-4 border-t border-slate-100">
                <h2 class="text-sm font-bold tracking-wide uppercase text-slate-500">2. Jadwal Pelaksanaan &amp; Tenggat</h2>
                <div class="grid grid-cols-1 gap-4 p-4 border rounded-xl sm:grid-cols-3 border-slate-200/80 bg-slate-50/60">
                    <div>
                        <label for="module_selection_deadline" class="block mb-1 text-xs font-semibold text-slate-700">Tenggat Pengisian Kadiv</label>
                        <input id="module_selection_deadline" name="module_selection_deadline" type="datetime-local"
                            value="{{ old('module_selection_deadline', $course?->module_selection_deadline?->format('Y-m-d\TH:i')) }}"
                            class="w-full bg-white el-input tabular-nums">
                    </div>

                    <div>
                        <label for="start_date" class="block mb-1 text-xs font-semibold text-slate-700">Tanggal Mulai Event</label>
                        <input id="start_date" name="start_date" type="date"
                            value="{{ old('start_date', $course?->start_date?->format('Y-m-d')) }}"
                            class="w-full bg-white el-input tabular-nums">
                    </div>

                    <div>
                        <label for="end_date" class="block mb-1 text-xs font-semibold text-slate-700">Tenggat Selesai Peserta</label>
                        <input id="end_date" name="end_date" type="date"
                            value="{{ old('end_date', $course?->end_date?->format('Y-m-d')) }}"
                            class="w-full bg-white el-input tabular-nums">
                    </div>
                </div>
            </div>

            {{-- Section 3: Multi-Division Mention Picker --}}
            @unless ($isLockedPublished)
                <div class="pt-5 space-y-3 border-t border-slate-100">
                    <h2 class="text-sm font-bold tracking-wide uppercase text-slate-500">3. Mention Divisi Kontributor</h2>
                    <div>
                        <label for="division_ids" class="block mb-1.5 text-sm font-semibold text-slate-700">
                            Mention / Undang Divisi Terkait <span class="text-rose-600">*</span>
                        </label>
                        <select id="division_ids" name="division_ids[]" multiple required data-el-select2 data-placeholder="Pilih satu atau lebih divisi terkait..." class="w-full el-select">
                            @foreach ($divisions as $division)
                                <option value="{{ $division->id }}" @selected(in_array($division->id, $currentDivisions, true))>
                                    {{ $division->name }}
                                </option>
                            @endforeach
                        </select>
                        <p class="mt-1.5 text-xs text-slate-500">
                            Setiap divisi yang diundang akan mendapatkan tab khusus untuk memilih modul wajib/opsional oleh Kadiv terkait.
                        </p>
                    </div>
                </div>
            @endunless

            <div class="flex flex-wrap items-center justify-end gap-3 pt-4 border-t border-slate-100">
                <button type="submit" class="w-full sm:w-auto el-btn el-btn-primary">
                    {{ $isEdit ? 'Simpan Perubahan Event' : 'Simpan Draft Event' }}
                </button>
            </div>
        </form>
    </div>
</x-app-layout>
