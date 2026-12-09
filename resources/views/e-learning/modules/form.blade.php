<x-app-layout>
    <x-slot name="visualTheme">elearning</x-slot>
    <x-slot name="pageClass">elearning-ui</x-slot>

    @php
        $isEdit = $module !== null;
        $initialType = old('content_type', $module?->content_type ?? 'youtube');
    @endphp

    <x-slot name="header">
        <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
            <div>
                <p class="text-xs font-bold tracking-wider uppercase text-[#0B6B2E]">Bank Materi</p>
                <h1 class="mt-0.5 text-xl font-bold tracking-tight text-slate-900 sm:text-2xl">
                    {{ $isEdit ? 'Ubah Modul Materi' : 'Tambah Modul Materi Baru' }}
                </h1>
                <p class="mt-1 text-sm text-slate-600">
                    {{ $isEdit ? 'Perbarui detail materi. Perubahan pada modul yang sudah dipakai akan otomatis membuat versi baru.' : 'Buat modul pembelajaran baru untuk Bank Materi & Soal.' }}
                </p>
            </div>
            <div class="flex flex-wrap gap-2 shrink-0">
                @if ($isEdit)
                    <a href="{{ route('e-learning-karyawan.modules.questions.index', $module) }}" class="el-btn el-btn-secondary">
                        Kelola Soal
                    </a>
                @endif
                <a href="{{ route('e-learning-karyawan.modules.index') }}" class="el-btn el-btn-secondary">
                    Kembali ke Daftar
                </a>
            </div>
        </div>
    </x-slot>

    <div class="max-w-4xl px-4 py-6 mx-auto space-y-5 sm:px-6">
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

        @if ($isEdit && $willClone)
            <div class="p-4 text-sm border rounded-xl border-amber-200 bg-amber-50/80 text-amber-900">
                <strong>Mode Clone-on-Edit Aktif:</strong> Modul ini sudah memiliki penugasan peserta atau terhubung ke Event yang sudah diterbitkan. Menyimpan perubahan akan membuat versi baru (<strong>v{{ $module->version + 1 }}</strong>) dengan slug baru, menyalin soal aktifnya, dan menonaktifkan versi lama (<strong>v{{ $module->version }}</strong>) agar riwayat peserta tetap utuh.
            </div>
        @endif

        @if ($isEdit && $hasEmptyActivePostTest)
            <div class="flex items-start gap-2.5 p-4 text-sm border rounded-xl border-amber-200 bg-amber-50/80 text-amber-900" role="status">
                <span class="inline-flex shrink-0 rounded-lg border border-amber-300 bg-amber-100 px-2.5 py-1 text-xs font-bold text-amber-800">Perlu perhatian</span>
                <p>Post-Test modul ini aktif tetapi belum memiliki soal aktif. Peserta akan otomatis lulus setelah menyelesaikan materi.</p>
            </div>
        @endif

        <form method="POST"
            action="{{ $isEdit ? route('e-learning-karyawan.modules.update', $module) : route('e-learning-karyawan.modules.store') }}"
            enctype="multipart/form-data"
            x-data="{ contentType: '{{ $initialType }}' }"
            class="p-5 space-y-5 el-card sm:p-6">
            @csrf
            @if ($isEdit)
                @method('PUT')
            @endif

            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                <div class="sm:col-span-2">
                    <label for="title" class="block mb-1 text-sm font-semibold text-slate-700">Judul Modul <span class="text-rose-600">*</span></label>
                    <input id="title" name="title" type="text" required value="{{ old('title', $module?->title) }}"
                        placeholder="Contoh: SOP Pelayanan Nasabah Cabang"
                        class="w-full el-input">
                </div>

                <div>
                    <label for="content_type" class="block mb-1 text-sm font-semibold text-slate-700">Tipe Materi <span class="text-rose-600">*</span></label>
                    <select id="content_type" name="content_type" x-model="contentType" data-el-select2 data-no-search class="w-full el-select">
                        <option value="youtube">Video YouTube</option>
                        <option value="pdf">Dokumen PDF (Maks. 15 MB)</option>
                        <option value="canva">Slide / Embed Canva</option>
                        <option value="zoom">Sesi Zoom</option>
                        <option value="assessment_only">Tugas / Asesmen Saja (Tanpa Materi)</option>
                    </select>
                </div>

                <div>
                    <label for="division_id" class="block mb-1 text-sm font-semibold text-slate-700">Divisi Terkait</label>
                    @if ($isNonHrKadiv)
                        <input type="hidden" name="division_id" value="{{ auth()->user()->division_id }}">
                        <input type="text" disabled value="{{ auth()->user()->division?->name ?? 'Divisi Anda' }}" class="w-full bg-slate-50 el-input">
                    @else
                        <select id="division_id" name="division_id" data-el-select2 data-placeholder="Umum / Lintas Divisi" class="w-full el-select">
                            <option value="">Umum / Lintas Divisi</option>
                            @foreach ($divisions as $division)
                                <option value="{{ $division->id }}" @selected((string) old('division_id', $module?->division_id ?? $module?->owner_division_id) === (string) $division->id)>
                                    {{ $division->name }}
                                </option>
                            @endforeach
                        </select>
                    @endif
                </div>

                <div class="sm:col-span-2">
                    <label for="description" class="block mb-1 text-sm font-semibold text-slate-700">Deskripsi Ringkas</label>
                    <textarea id="description" name="description" rows="3" class="w-full el-textarea"
                        placeholder="Jelaskan tujuan pembelajaran dan cakupan materi...">{{ old('description', $module?->description) }}</textarea>
                </div>

                {{-- Conditional URL for YouTube / Canva / Zoom --}}
                <div class="sm:col-span-2" x-show="['youtube', 'canva', 'zoom'].includes(contentType)" x-cloak>
                    <label for="content_url" class="block mb-1 text-sm font-semibold text-slate-700">
                        <span x-show="contentType === 'youtube'">URL Video YouTube <span class="text-rose-600">*</span></span>
                        <span x-show="contentType === 'canva'">URL Embed / Tautan Canva <span class="text-rose-600">*</span></span>
                        <span x-show="contentType === 'zoom'">Tautan Meeting Zoom <span class="text-rose-600">*</span></span>
                    </label>
                    <input id="content_url" name="content_url" type="url" value="{{ old('content_url', $module?->content_url) }}"
                        placeholder="https://..." class="w-full el-input">
                </div>

                {{-- Conditional PDF Upload --}}
                <div class="sm:col-span-2" x-show="contentType === 'pdf'" x-cloak>
                    <label for="pdf_file" class="block mb-1 text-sm font-semibold text-slate-700">
                        Unggah File PDF (Privat, Maks. 15 MB)
                        @if (!$isEdit || !$module?->file_path)
                            <span class="text-rose-600">*</span>
                        @endif
                    </label>
                    @if ($isEdit && $module?->file_path)
                        <p class="mb-2 text-xs text-slate-600">
                            File aktif saat ini: <a href="{{ route('e-learning-karyawan.modules.pdf', $module) }}" class="font-semibold text-[#0B6B2E] underline">Unduh PDF saat ini</a>. Kosongkan jika tetap menggunakan file yang sama.
                        </p>
                    @endif
                    <input id="pdf_file" name="pdf_file" type="file" accept=".pdf,application/pdf"
                        class="block w-full p-2.5 text-sm border border-dashed rounded-xl border-slate-300 bg-slate-50">
                </div>

                {{-- Conditional Zoom Passcode --}}
                <div x-show="contentType === 'zoom'" x-cloak>
                    <label for="zoom_passcode" class="block mb-1 text-sm font-semibold text-slate-700">Kode Kehadiran / Passcode Zoom</label>
                    <input id="zoom_passcode" name="zoom_passcode" type="text" value="{{ old('zoom_passcode', $module?->zoom_passcode) }}"
                        placeholder="Opsional, misal: INTIRA2026" class="w-full el-input">
                </div>

                {{-- Duration controls --}}
                <div x-show="contentType !== 'assessment_only'" x-cloak>
                    <label for="min_duration_seconds" class="block mb-1 text-sm font-semibold text-slate-700">Durasi Minimal Belajar (Detik)</label>
                    <input id="min_duration_seconds" name="min_duration_seconds" type="number" min="0" max="86400"
                        value="{{ old('min_duration_seconds', $module?->min_duration_seconds ?? 30) }}"
                        class="w-full el-input tabular-nums">
                </div>

                <div x-show="contentType === 'youtube'" x-cloak>
                    <label for="youtube_duration_seconds" class="block mb-1 text-sm font-semibold text-slate-700">Durasi Video YouTube (Detik)</label>
                    <input id="youtube_duration_seconds" name="youtube_duration_seconds" type="number" min="0" max="86400"
                        value="{{ old('youtube_duration_seconds', $module?->youtube_duration_seconds) }}"
                        placeholder="Contoh: 180" class="w-full el-input tabular-nums">
                </div>

                <div class="flex items-center gap-3 pt-2 sm:col-span-2">
                    <input id="is_public_library" name="is_public_library" type="checkbox" value="1"
                        @checked((bool) old('is_public_library', $module?->is_public_library ?? false))
                        class="w-5 h-5 text-[#0B6B2E] border-slate-300 rounded focus:ring-[#0B6B2E]">
                    <label for="is_public_library" class="text-sm font-medium text-slate-700">
                        Tampilkan di <strong>Pustaka Publik</strong> (dapat dilihat secara read-only oleh Korwil dan Kadiv lintas divisi)
                    </label>
                </div>
            </div>

            <div class="flex flex-wrap items-center justify-between gap-3 pt-4 border-t border-slate-100">
                <button type="submit" class="w-full sm:w-auto el-btn el-btn-primary">
                    {{ $isEdit ? ($willClone ? 'Simpan sebagai Versi Baru (v'.($module->version + 1).')' : 'Simpan Perubahan Modul') : 'Simpan Modul' }}
                </button>
            </div>
        </form>

        @if ($isEdit && $module->is_active)
            <form method="POST" action="{{ route('e-learning-karyawan.modules.deactivate', $module) }}"
                data-el-confirm="Nonaktifkan modul ini dari katalog aktif? Riwayat peserta lama tetap aman."
                data-el-confirm-title="Nonaktifkan Modul"
                data-el-confirm-btn="Ya, Nonaktifkan"
                data-el-confirm-variant="danger"
                class="flex flex-col gap-3 p-4 border sm:flex-row sm:items-center sm:justify-between rounded-xl border-rose-200 bg-rose-50/50">
                @csrf
                <div class="text-sm text-rose-900">
                    <strong>Nonaktifkan Modul:</strong> Modul disembunyikan dari katalog dan penugasan baru tanpa menghapus riwayat.
                </div>
                <button type="submit" class="el-btn el-btn-danger shrink-0">
                    Nonaktifkan
                </button>
            </form>
        @endif
    </div>
</x-app-layout>
