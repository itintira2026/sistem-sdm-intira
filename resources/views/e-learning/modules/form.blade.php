<x-app-layout>
    <x-slot name="visualTheme">elearning</x-slot>
    <x-slot name="pageClass">elearning-ui</x-slot>

    @php
        $isEdit = $module !== null;
        $initialType = old('content_type', $module?->content_type ?? 'youtube');
        $initialUrl = (string) old('content_url', $module?->content_url ?? '');
        $initialYtDuration = (int) old('youtube_duration_seconds', $module?->youtube_duration_seconds ?? 0);
        $initialMinDuration = (int) old('min_duration_seconds', $module?->min_duration_seconds ?? 30);
        $initialMinPercent = ($isEdit && $initialType === 'youtube' && $initialYtDuration > 0)
            ? (int) max(50, min(100, round(($initialMinDuration / $initialYtDuration) * 20) * 5))
            : 100;
        $initialYtState = ($isEdit && $initialType === 'youtube' && $initialUrl !== '' && $initialYtDuration > 0)
            ? 'verified_ok'
            : 'dirty';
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
                <strong>Modul Sudah Digunakan (v{{ $module->version_label }}):</strong> Modul ini sudah memiliki penugasan peserta atau terhubung ke Event yang sudah diterbitkan. Perbaikan typo judul/deskripsi dapat disimpan langsung (<strong>Kecil +0.0.1</strong>), sedangkan perubahan materi, durasi, atau divisi akan membuat versi baru (<strong>Sedang +0.1.0</strong> atau <strong>Besar +1.0.0</strong>) agar riwayat peserta tetap utuh.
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
            x-data="elModuleYoutubeForm({
                contentType: @js($initialType),
                contentUrl: @js($initialUrl),
                ytState: @js($initialYtState),
                ytDurationSeconds: @js($initialYtDuration),
                minDurationSeconds: @js($initialMinDuration),
                minDurationPercent: @js($initialMinPercent),
                checkUrl: @js(route('e-learning-karyawan.modules.check-youtube')),
                csrfToken: @js(csrf_token()),
                willClone: @js($isEdit && $willClone),
                versionTier: @js(old('version_tier', 'minor')),
                currentVersionLabel: @js($module?->version_label ?? '1.0.0'),
                semverTargets: @js($semverTargets ?? ['patch' => '1.0.1', 'minor' => '1.1.0', 'major' => '2.0.0']),
                initialContentUrl: @js($module?->content_url ?? ''),
                eligibleIncompleteCount: @js((int) ($eligibleIncompleteCount ?? 0)),
                migrateIncomplete: @js(old('migrate_incomplete', 'keep')),
            })"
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
                    <div class="flex flex-col gap-2 sm:flex-row">
                        <input
                            id="content_url"
                            name="content_url"
                            type="url"
                            x-model="contentUrl"
                            @input="onUrlInput()"
                            placeholder="https://www.youtube.com/watch?v=... atau /shorts/..."
                            class="flex-1 el-input"
                        >
                        <button
                            type="button"
                            id="yt-fetch-data-btn"
                            x-show="contentType === 'youtube'"
                            @click="verifyYoutube()"
                            :disabled="ytState === 'loading' || !contentUrl.trim()"
                            class="el-btn el-btn-secondary shrink-0 disabled:opacity-50 disabled:cursor-not-allowed"
                        >
                            <svg x-show="ytState === 'loading'" class="w-4 h-4 animate-spin text-[#0B6B2E]" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                                <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                                <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v4a4 4 0 00-4 4H4z"></path>
                            </svg>
                            <span x-text="ytState === 'loading' ? 'Memeriksa video...' : 'Ambil Data Video'">Ambil Data Video</span>
                        </button>
                    </div>

                    {{-- YouTube Verification Status Panels (5 UI States) --}}
                    <div x-show="contentType === 'youtube'" class="mt-3 space-y-3" x-cloak>
                        {{-- 1. Dirty State --}}
                        <div x-show="ytState === 'dirty'" class="p-3.5 text-xs font-medium border rounded-xl border-slate-200 bg-slate-50 text-slate-700">
                            Klik <strong>'Ambil Data Video'</strong> untuk memverifikasi link dan durasi.
                        </div>

                        {{-- 2. Verified OK State --}}
                        <div x-show="ytState === 'verified_ok'" class="p-4 space-y-3 border rounded-xl border-emerald-200 bg-emerald-50/70">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <p class="text-sm font-semibold text-[#0B6B2E] tabular-nums">
                                    Video siap digunakan &mdash; Durasi <span x-text="formattedDuration"></span> (<span x-text="ytDurationSeconds"></span> detik).
                                </p>
                                <button type="button" @click="manualDurationOpen = !manualDurationOpen" class="text-xs font-semibold text-[#0B6B2E] underline">
                                    Ubah durasi manual
                                </button>
                            </div>

                            <div x-show="ytMeta.title || ytMeta.thumbnail_url" class="flex items-center gap-3 p-2.5 bg-white border rounded-xl border-emerald-200/70">
                                <img x-show="ytMeta.thumbnail_url" :src="ytMeta.thumbnail_url" alt="" class="object-cover w-20 h-12 rounded-lg shrink-0">
                                <div class="min-w-0">
                                    <p class="text-xs font-bold truncate text-slate-900" x-text="ytMeta.title"></p>
                                    <p class="text-[11px] text-slate-500">Embed 16:9 terverifikasi (youtube-nocookie.com)</p>
                                </div>
                            </div>

                            <div x-show="ytMeta.embed_url" class="w-full max-w-md overflow-hidden border rounded-xl border-slate-800 aspect-video bg-slate-950">
                                <iframe
                                    :src="ytMeta.embed_url"
                                    title="Pratinjau Video YouTube"
                                    class="w-full h-full border-0"
                                    allow="encrypted-media"
                                    allowfullscreen
                                ></iframe>
                            </div>

                            <div x-show="manualDurationOpen" class="grid grid-cols-2 gap-3 pt-2 border-t border-emerald-200/70">
                                <div>
                                    <label for="yt_manual_minutes_ok" class="block mb-1 text-xs font-semibold text-slate-700">Menit</label>
                                    <input id="yt_manual_minutes_ok" type="number" min="0" max="1440" x-model.number="manualMinutes" @input="syncManualDuration()" class="w-full el-input tabular-nums">
                                </div>
                                <div>
                                    <label for="yt_manual_seconds_ok" class="block mb-1 text-xs font-semibold text-slate-700">Detik</label>
                                    <input id="yt_manual_seconds_ok" type="number" min="0" max="59" x-model.number="manualSeconds" @input="syncManualDuration()" class="w-full el-input tabular-nums">
                                </div>
                            </div>
                        </div>

                        {{-- 3. Partial State (proxy ok or timeout, duration unreadable) --}}
                        <div x-show="ytState === 'partial'" class="p-4 space-y-3 border rounded-xl border-amber-200 bg-amber-50/80 text-amber-950">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <p class="text-sm font-semibold">
                                    Video ditemukan, namun durasi gagal dibaca otomatis. Isi durasi manual untuk melanjutkan.
                                </p>
                                <button type="button" @click="verifyYoutube()" class="el-btn el-btn-secondary !min-h-[36px] !py-1 !px-3 !text-xs">
                                    Coba Ambil Ulang
                                </button>
                            </div>
                            <p x-show="ytMessage" class="text-xs text-amber-800" x-text="ytMessage"></p>
                            <div class="grid grid-cols-2 gap-3">
                                <div>
                                    <label for="yt_manual_minutes" class="block mb-1 text-xs font-semibold text-amber-900">Menit <span class="text-rose-600">*</span></label>
                                    <input id="yt_manual_minutes" type="number" min="0" max="1440" x-model.number="manualMinutes" @input="syncManualDuration()" class="w-full el-input tabular-nums">
                                </div>
                                <div>
                                    <label for="yt_manual_seconds" class="block mb-1 text-xs font-semibold text-amber-900">Detik <span class="text-rose-600">*</span></label>
                                    <input id="yt_manual_seconds" type="number" min="0" max="59" x-model.number="manualSeconds" @input="syncManualDuration()" class="w-full el-input tabular-nums">
                                </div>
                            </div>
                        </div>

                        {{-- 4. Blocked State --}}
                        <div x-show="ytState === 'blocked'" class="p-4 text-sm border rounded-xl border-rose-200 bg-rose-50 text-rose-900" role="alert">
                            <p class="font-bold">Video Tidak Dapat Diputar</p>
                            <p class="mt-1 text-xs leading-5" x-text="ytMessage || 'Video tidak bisa diputar (Pribadi / dihapus / embed dimatikan). Ubah ke \'Tidak Publik (Unlisted)\' dan aktifkan \'Izinkan penyematan\', lalu cek ulang.'"></p>
                        </div>

                        {{-- Hidden probe container for YT.Player duration detection --}}
                        <div class="sr-only" aria-hidden="true">
                            <div id="yt-admin-probe-player"></div>
                        </div>
                    </div>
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
                <div x-show="contentType !== 'assessment_only'" x-cloak class="sm:col-span-2 space-y-2.5">
                    <div x-show="contentType === 'youtube' && Number(ytDurationSeconds) > 0" x-cloak class="p-3.5 border rounded-xl border-emerald-200/80 bg-emerald-50/50 space-y-2">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <label for="min_duration_percent" class="text-xs font-bold text-slate-800">
                                Persentase Durasi Minimal Tonton
                            </label>
                            <span class="px-2 py-0.5 text-xs font-bold rounded-md bg-white border border-emerald-200 text-[#0B6B2E] tabular-nums" x-text="minDurationPercent + '%'"></span>
                        </div>
                        <input
                            id="min_duration_percent"
                            type="range"
                            min="50"
                            max="100"
                            step="5"
                            x-model.number="minDurationPercent"
                            @input="applyMinDurationPercent()"
                            class="w-full accent-[#0B6B2E] cursor-pointer"
                        >
                        <p class="text-xs text-slate-700 tabular-nums">
                            Minimal: <strong x-text="formatSeconds(minDurationSeconds)"></strong>
                            (<span x-text="minDurationSeconds"></span> detik) &mdash;
                            <span x-text="minDurationPercent"></span>% dari <span x-text="formattedDuration"></span>
                        </p>
                    </div>
                    <div class="max-w-xs">
                        <label for="min_duration_seconds" class="block mb-1 text-sm font-semibold text-slate-700">Durasi Minimal Belajar (Detik)</label>
                        <input id="min_duration_seconds" name="min_duration_seconds" type="number" min="0" max="86400"
                            x-model.number="minDurationSeconds"
                            @input="syncPercentFromManualMinDuration()"
                            value="{{ $initialMinDuration }}"
                            class="w-full el-input tabular-nums">
                    </div>
                </div>

                <input
                    id="youtube_duration_seconds"
                    name="youtube_duration_seconds"
                    type="hidden"
                    :value="contentType === 'youtube' ? ytDurationSeconds : ''"
                >

                <div class="flex items-center gap-3 pt-2 sm:col-span-2">
                    <input id="is_public_library" name="is_public_library" type="checkbox" value="1"
                        @checked((bool) old('is_public_library', $module?->is_public_library ?? false))
                        class="w-5 h-5 text-[#0B6B2E] border-slate-300 rounded focus:ring-[#0B6B2E]">
                    <label for="is_public_library" class="text-sm font-medium text-slate-700">
                        Tampilkan di <strong>Pustaka Publik</strong> (dapat dilihat secara read-only oleh Korwil dan Kadiv lintas divisi)
                    </label>
                </div>
            </div>

            @if ($isEdit && $willClone)
                <div class="p-4 space-y-3 border rounded-xl border-slate-200 bg-slate-50/70">
                    <div>
                        <p class="text-sm font-bold text-slate-900">Tingkat Perubahan Versi (Saat ini v{{ $module->version_label }})</p>
                        <p class="text-xs text-slate-600">Pilih tingkat versi sesuai jenis perubahan yang Anda lakukan.</p>
                    </div>
                    <div class="grid grid-cols-1 gap-2.5 sm:grid-cols-3">
                        <label class="flex items-start gap-2.5 p-3 bg-white border rounded-xl cursor-pointer transition"
                            :class="versionTier === 'patch' ? 'border-[#0B6B2E] ring-1 ring-[#0B6B2E]' : 'border-slate-200 hover:border-slate-300'">
                            <input type="radio" name="version_tier" value="patch" x-model="versionTier" class="mt-0.5 text-[#0B6B2E] focus:ring-[#0B6B2E]">
                            <span class="text-xs">
                                <span class="block font-bold text-slate-900">Kecil (+0.0.1) &rarr; v{{ $semverTargets['patch'] ?? '1.0.1' }}</span>
                                <span class="block mt-0.5 text-slate-600">Perbaiki typo judul / deskripsi saja</span>
                            </span>
                        </label>
                        <label class="flex items-start gap-2.5 p-3 bg-white border rounded-xl cursor-pointer transition"
                            :class="versionTier === 'minor' ? 'border-[#0B6B2E] ring-1 ring-[#0B6B2E]' : 'border-slate-200 hover:border-slate-300'">
                            <input type="radio" name="version_tier" value="minor" x-model="versionTier" class="mt-0.5 text-[#0B6B2E] focus:ring-[#0B6B2E]">
                            <span class="text-xs">
                                <span class="block font-bold text-slate-900">Sedang (+0.1.0) &rarr; v{{ $semverTargets['minor'] ?? '1.1.0' }}</span>
                                <span class="block mt-0.5 text-slate-600">Revisi materi, durasi, atau soal</span>
                            </span>
                        </label>
                        <label class="flex items-start gap-2.5 p-3 bg-white border rounded-xl cursor-pointer transition"
                            :class="versionTier === 'major' ? 'border-[#0B6B2E] ring-1 ring-[#0B6B2E]' : 'border-slate-200 hover:border-slate-300'">
                            <input type="radio" name="version_tier" value="major" x-model="versionTier" class="mt-0.5 text-[#0B6B2E] focus:ring-[#0B6B2E]">
                            <span class="text-xs">
                                <span class="block font-bold text-slate-900">Besar (+1.0.0) &rarr; v{{ $semverTargets['major'] ?? '2.0.0' }}</span>
                                <span class="block mt-0.5 text-slate-600">Ganti total SOP / video baru</span>
                            </span>
                        </label>
                    </div>
                    <div>
                        <label for="version_note" class="block mb-1 text-xs font-semibold text-slate-700">Catatan Versi (Opsional)</label>
                        <input id="version_note" name="version_note" type="text" maxlength="255"
                            value="{{ old('version_note') }}"
                            placeholder="Contoh: Perbaiki typo judul atau perbarui video SOP terbaru"
                            class="w-full el-input !text-sm">
                    </div>

                    @if ($module->content_type === 'youtube' && ($eligibleIncompleteCount ?? 0) > 0)
                        <div
                            x-show="contentType === 'youtube' && contentUrl.trim() !== initialContentUrl.trim()"
                            x-cloak
                            class="p-3.5 space-y-2.5 border rounded-xl border-amber-300 bg-amber-50/80"
                        >
                            <p class="text-xs font-bold text-amber-900">
                                Link Video YouTube Diganti ({{ $eligibleIncompleteCount }} peserta aktif belum selesai di versi v{{ $module->version_label }})
                            </p>
                            <div class="space-y-2">
                                <label class="flex items-start gap-2 text-xs text-slate-800 cursor-pointer">
                                    <input type="radio" name="migrate_incomplete" value="keep" x-model="migrateIncomplete" class="mt-0.5 text-[#0B6B2E] focus:ring-[#0B6B2E]">
                                    <span><strong>Biarkan di versi lama</strong> — Peserta yang sudah ditugaskan tetap mengerjakan versi lama.</span>
                                </label>
                                <label class="flex items-start gap-2 text-xs text-slate-800 cursor-pointer">
                                    <input type="radio" name="migrate_incomplete" value="migrate" x-model="migrateIncomplete" class="mt-0.5 text-[#0B6B2E] focus:ring-[#0B6B2E]">
                                    <span><strong>Alihkan peserta aktif yang belum selesai ke versi baru</strong> — Tugas lama ({{ $eligibleIncompleteCount }} peserta aktif) ditandai <em>Dikecualikan</em> dan dibuatkan tugas pengganti di versi baru.</span>
                                </label>
                            </div>
                            <div x-show="migrateIncomplete === 'migrate'" x-cloak class="pt-1">
                                <label for="migration_due_date" class="block mb-1 text-xs font-semibold text-slate-800">
                                    Tenggat Baru <span class="text-rose-600">*</span>
                                </label>
                                <input id="migration_due_date" name="migration_due_date" type="datetime-local"
                                    value="{{ old('migration_due_date') }}"
                                    :required="contentType === 'youtube' && contentUrl.trim() !== initialContentUrl.trim() && migrateIncomplete === 'migrate'"
                                    class="w-full sm:w-72 el-input !text-xs">
                            </div>
                        </div>
                    @endif
                </div>
            @endif

            <div class="flex flex-wrap items-center justify-between gap-3 pt-4 border-t border-slate-100">
                <button
                    type="submit"
                    id="module-submit-btn"
                    :disabled="!canSubmit"
                    class="w-full sm:w-auto el-btn el-btn-primary disabled:opacity-50 disabled:cursor-not-allowed"
                >
                    @if ($isEdit && $willClone)
                        <span x-text="versionTier === 'patch' ? ('Simpan Perubahan (v' + (semverTargets.patch || currentVersionLabel) + ')') : ('Simpan sebagai Versi Baru (v' + (semverTargets[versionTier] || currentVersionLabel) + ')')">
                            Simpan sebagai Versi Baru (v{{ $semverTargets['minor'] ?? $module->version_label }})
                        </span>
                    @elseif ($isEdit)
                        Simpan Perubahan Modul
                    @else
                        Simpan Modul
                    @endif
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

    <script>
        (function () {
            function loadYoutubeApi() {
                if (window.YT && typeof window.YT.Player === 'function') {
                    return Promise.resolve();
                }
                if (window.__elYtApiPromise) {
                    return window.__elYtApiPromise;
                }
                window.__elYtApiPromise = new Promise((resolve) => {
                    const prev = window.onYouTubeIframeAPIReady;
                    window.onYouTubeIframeAPIReady = function () {
                        if (typeof prev === 'function') prev();
                        resolve();
                    };
                    const tag = document.createElement('script');
                    tag.src = 'https://www.youtube.com/iframe_api';
                    tag.async = true;
                    tag.onerror = () => resolve();
                    document.head.appendChild(tag);
                    setTimeout(resolve, 5000);
                });
                return window.__elYtApiPromise;
            }

            window.elModuleYoutubeForm = function (config) {
                const initSec = Number(config.ytDurationSeconds || 0);
                let probePlayer = null;

                return {
                    contentType: config.contentType || 'youtube',
                    contentUrl: config.contentUrl || '',
                    ytState: config.ytState || 'dirty',
                    ytDurationSeconds: initSec,
                    minDurationSeconds: Number(config.minDurationSeconds ?? 30),
                    minDurationPercent: Number(config.minDurationPercent ?? 100),
                    manualMinutes: initSec > 0 ? Math.floor(initSec / 60) : 0,
                    manualSeconds: initSec > 0 ? initSec % 60 : 0,
                    manualDurationOpen: false,
                    ytMessage: '',
                    ytMeta: { title: '', thumbnail_url: '', embed_url: '' },
                    willClone: Boolean(config.willClone),
                    versionTier: config.versionTier || 'minor',
                    currentVersionLabel: config.currentVersionLabel || '1.0.0',
                    semverTargets: config.semverTargets || { patch: '1.0.1', minor: '1.1.0', major: '2.0.0' },
                    initialContentUrl: config.initialContentUrl || '',
                    eligibleIncompleteCount: Number(config.eligibleIncompleteCount || 0),
                    migrateIncomplete: config.migrateIncomplete || 'keep',

                    init() {
                        if (this.willClone) {
                            this.$watch('contentType', () => this.bumpDefaultTierToMinor());
                            const nonTypoSelectors = [
                                '#division_id',
                                '#pdf_file',
                                '#zoom_passcode',
                                '#min_duration_seconds',
                                '#is_public_library',
                            ];
                            nonTypoSelectors.forEach((sel) => {
                                const el = this.$el.querySelector(sel);
                                if (el) {
                                    el.addEventListener('change', () => this.bumpDefaultTierToMinor());
                                }
                            });
                        }
                    },

                    bumpDefaultTierToMinor() {
                        if (this.willClone && this.versionTier === 'patch') {
                            this.versionTier = 'minor';
                        }
                    },

                    get formattedDuration() {
                        return this.formatSeconds(this.ytDurationSeconds);
                    },

                    formatSeconds(raw) {
                        const s = Math.max(0, Number(raw || 0));
                        const mins = Math.floor(s / 60);
                        const secs = s % 60;
                        return String(mins).padStart(2, '0') + ':' + String(secs).padStart(2, '0');
                    },

                    applyMinDurationPercent() {
                        const total = Math.max(0, Number(this.ytDurationSeconds || 0));
                        if (total <= 0) return;
                        this.minDurationSeconds = Math.round(total * (Number(this.minDurationPercent || 100) / 100));
                        this.bumpDefaultTierToMinor();
                    },

                    syncPercentFromManualMinDuration() {
                        const total = Math.max(0, Number(this.ytDurationSeconds || 0));
                        if (this.contentType !== 'youtube' || total <= 0) return;
                        const pct = Math.round((Number(this.minDurationSeconds || 0) / total) * 20) * 5;
                        this.minDurationPercent = Math.max(50, Math.min(100, pct));
                    },

                    get canSubmit() {
                        if (this.contentType !== 'youtube') return true;
                        return (this.ytState === 'verified_ok' || this.ytState === 'partial')
                            && Number(this.ytDurationSeconds) > 0;
                    },

                    onUrlInput() {
                        this.bumpDefaultTierToMinor();
                        if (this.contentType !== 'youtube') return;
                        this.ytState = 'dirty';
                        this.ytDurationSeconds = 0;
                        this.manualMinutes = 0;
                        this.manualSeconds = 0;
                        this.ytMessage = '';
                        this.ytMeta = { title: '', thumbnail_url: '', embed_url: '' };
                    },

                    syncManualDuration() {
                        const mins = Math.max(0, parseInt(this.manualMinutes || 0, 10) || 0);
                        const secs = Math.min(59, Math.max(0, parseInt(this.manualSeconds || 0, 10) || 0));
                        this.ytDurationSeconds = (mins * 60) + secs;
                        if (this.ytDurationSeconds > 0) {
                            this.applyMinDurationPercent();
                        }
                    },

                    async verifyYoutube() {
                        const url = (this.contentUrl || '').trim();
                        if (!url) return;

                        this.ytState = 'loading';
                        this.ytMessage = '';

                        let proxyData;
                        try {
                            const res = await fetch(config.checkUrl, {
                                method: 'POST',
                                headers: {
                                    'Content-Type': 'application/json',
                                    'Accept': 'application/json',
                                    'X-CSRF-TOKEN': config.csrfToken
                                },
                                body: JSON.stringify({ url })
                            });
                            proxyData = await res.json();
                        } catch (_) {
                            this.ytState = 'partial';
                            this.ytMessage = 'Koneksi gagal saat memeriksa video. Isi durasi manual untuk melanjutkan.';
                            return;
                        }

                        if (!proxyData || proxyData.status === 'blocked') {
                            this.ytState = 'blocked';
                            this.ytDurationSeconds = 0;
                            this.ytMessage = proxyData?.message || "Video tidak bisa diputar (Pribadi / dihapus / embed dimatikan). Ubah ke 'Tidak Publik (Unlisted)' dan aktifkan 'Izinkan penyematan', lalu cek ulang.";
                            return;
                        }

                        this.ytMeta = {
                            title: proxyData.title || '',
                            thumbnail_url: proxyData.thumbnail_url || '',
                            embed_url: proxyData.embed_url ? proxyData.embed_url + '?rel=0&modestbranding=1' : ''
                        };

                        if (proxyData.status === 'timeout') {
                            this.ytState = 'partial';
                            this.ytMessage = proxyData.message || 'Koneksi ke YouTube lambat. Isi durasi manual untuk melanjutkan.';
                            return;
                        }

                        const probe = await this.probeDuration(proxyData.video_id);
                        if (probe.errorCode && [100, 101, 150].includes(Number(probe.errorCode))) {
                            this.ytState = 'blocked';
                            this.ytDurationSeconds = 0;
                            this.ytMessage = "Video tidak bisa diputar (Pribadi / dihapus / embed dimatikan). Ubah ke 'Tidak Publik (Unlisted)' dan aktifkan 'Izinkan penyematan', lalu cek ulang.";
                            return;
                        }

                        if (probe.duration > 0) {
                            this.ytDurationSeconds = probe.duration;
                            this.manualMinutes = Math.floor(probe.duration / 60);
                            this.manualSeconds = probe.duration % 60;
                            this.minDurationSeconds = Math.round(probe.duration * (Number(this.minDurationPercent || 100) / 100));
                            this.ytState = 'verified_ok';
                        } else {
                            this.ytState = 'partial';
                            this.ytMessage = 'Durasi gagal dibaca otomatis dalam 8 detik. Isi durasi manual untuk melanjutkan.';
                        }
                    },

                    async probeDuration(videoId) {
                        if (!videoId) return { duration: 0, errorCode: null };
                        await loadYoutubeApi();

                        if (!window.YT || typeof window.YT.Player !== 'function') {
                            return { duration: 0, errorCode: null };
                        }

                        return new Promise((resolve) => {
                            let settled = false;
                            const finish = (res) => {
                                if (settled) return;
                                settled = true;
                                clearTimeout(timer);
                                try {
                                    if (probePlayer && typeof probePlayer.destroy === 'function') {
                                        probePlayer.destroy();
                                    }
                                } catch (_) {}
                                probePlayer = null;
                                const host = document.getElementById('yt-admin-probe-player');
                                if (!host) {
                                    const container = document.querySelector('.sr-only[aria-hidden="true"]');
                                    if (container) {
                                        const div = document.createElement('div');
                                        div.id = 'yt-admin-probe-player';
                                        container.appendChild(div);
                                    }
                                }
                                resolve(res);
                            };

                            const timer = setTimeout(() => finish({ duration: 0, errorCode: null }), 8000);

                            try {
                                probePlayer = new YT.Player('yt-admin-probe-player', {
                                    host: 'https://www.youtube-nocookie.com',
                                    videoId: videoId,
                                    width: '200',
                                    height: '120',
                                    events: {
                                        onReady: (e) => {
                                            const d = typeof e.target.getDuration === 'function'
                                                ? Math.floor(e.target.getDuration())
                                                : 0;
                                            if (d > 0) finish({ duration: d, errorCode: null });
                                        },
                                        onError: (e) => {
                                            finish({ duration: 0, errorCode: e.data });
                                        }
                                    }
                                });
                            } catch (_) {
                                finish({ duration: 0, errorCode: null });
                            }
                        });
                    }
                };
            };
        })();
    </script>
</x-app-layout>
