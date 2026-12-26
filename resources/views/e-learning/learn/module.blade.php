<x-app-layout>
    <x-slot name="visualTheme">elearning</x-slot>
    <x-slot name="pageClass">elearning-ui</x-slot>

    @php
        $branchTz = $timezoneResolver->resolveForAssignment($assignment);
        $tzShort = $timezoneResolver->shortLabel($branchTz);
        $isExhausted = $assignment->status === 'failed';
        $isExpired = $assignment->status !== 'passed' && $assignment->is_overdue;
        $isLocked = $isExhausted || $isExpired;
        $assignerName = $assignment->assigned_by_name_snapshot ?: ($assignment->assignedBy?->name ?? 'Supervisor');
        $elapsedSeconds = $assignment->material_opened_at
            ? (int) $assignment->material_opened_at->copy()->setTimezone(config('app.timezone'))->diffInSeconds(now()->setTimezone(config('app.timezone')))
            : 0;
        $remainingSeconds = max(0, (int) $module->min_duration_seconds - $elapsedSeconds);

        $learnerUser = auth()->user();
        $watermarkName = $learnerUser?->name ?: ($assignment->participant_name_snapshot ?: 'Peserta E-Learning');
        $rawLearnerRole = (string) ($learnerUser?->getRoleNames()->first() ?: ($assignment->participant_role_snapshot ?: 'staff'));
        $watermarkRoleLabel = ['fo' => 'FO', 'manager' => 'Area Manager (AM)', 'korwil' => 'Korwil'][$rawLearnerRole] ?? strtoupper(str_replace('_', ' ', $rawLearnerRole));
        $watermarkBranch = $assignment->participant_branch_snapshot
            ?: ($assignment->assignedBranch?->name
                ?: ($learnerUser?->branches()->first()?->name
                    ?: ($learnerUser?->division?->name ?: 'Head Office')));
        $watermarkRoleBranch = $watermarkRoleLabel.' • '.$watermarkBranch;
        $watermarkAccessAt = now()->setTimezone($branchTz)->format('d/m/Y H:i').' '.$tzShort;
        $youtubeEmbedSrc = $youtubeId
            ? 'https://www.youtube-nocookie.com/embed/'.$youtubeId.'?controls=0&rel=0&modestbranding=1&iv_load_policy=3&disablekb=1&playsinline=1&enablejsapi=1&origin='.urlencode(request()->getSchemeAndHttpHost())
            : null;
    @endphp

    <x-slot name="header">
        <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
            <div>
                <div class="flex flex-wrap items-center gap-2">
                    <h1 class="text-xl font-bold tracking-tight text-slate-900 sm:text-2xl">{{ $module->title }}</h1>
                    <span class="px-2.5 py-1 text-xs font-semibold border rounded-lg border-slate-200 bg-slate-50 text-slate-700 tabular-nums">
                        v{{ $assignment->module_version_label }}
                    </span>
                    @include('e-learning.components.status-badge', ['status' => $assignment->status])
                </div>
                <p class="mt-1 text-sm text-slate-600 tabular-nums">
                    Tipe: <strong class="text-slate-800">{{ strtoupper(str_replace('_', ' ', $module->content_type)) }}</strong>
                    @if ($assignment->due_date)
                        &bull; Tenggat: {{ $assignment->due_date->copy()->setTimezone($branchTz)->format('d/m/Y H:i') }} ({{ $branchTz }})
                    @endif
                </p>
            </div>
            <div class="flex flex-wrap gap-2 shrink-0">
                @if ($assignment->parent)
                    <a href="{{ route('e-learning-karyawan.learn.course', $assignment->parent) }}" class="el-btn el-btn-secondary">
                        Kembali ke Event
                    </a>
                @endif
                <a href="{{ route('e-learning-karyawan.learn.index') }}" class="el-btn el-btn-secondary">
                    Belajar Saya
                </a>
            </div>
        </div>
    </x-slot>

    <div class="max-w-5xl px-4 py-6 mx-auto space-y-5 sm:px-6">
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

        @if ($isLocked)
            <section class="p-6 space-y-4 el-card border-l-4 border-l-rose-600 sm:p-7">
                <div class="flex flex-wrap items-center gap-2">
                    <span class="px-3 py-1 text-xs font-bold border rounded-lg border-rose-200 bg-rose-50 text-rose-800">
                        {{ $isExhausted ? 'Kuota Percobaan Habis' : 'Tenggat Berakhir' }}
                    </span>
                </div>
                <h2 class="text-lg font-bold text-slate-900">
                    {{ $isExhausted ? 'Batas Percobaan Penugasan Telah Habis' : 'Tenggat Waktu Penugasan Telah Berakhir' }}
                </h2>
                <p class="text-sm leading-6 text-slate-600">
                    Akses pengerjaan materi dan tes pada penugasan ini dikunci. Silakan hubungi <strong>{{ $assignerName }}</strong> atau HR untuk meminta {{ $isExhausted ? 'tambahan percobaan (+ Tambah Percobaan)' : 'perpanjangan atau penugasan ulang' }}.
                </p>
                <div class="pt-1">
                    <button type="button" disabled class="el-btn border border-slate-200 bg-slate-100 text-slate-500 cursor-not-allowed">
                        {{ $isExhausted ? 'Kuota Percobaan Habis' : 'Tenggat Berakhir' }}
                    </button>
                </div>
            </section>
        @elseif ($assignment->status === 'pre_test_pending')
            <section class="p-6 space-y-4 text-center el-card sm:p-8">
                <span class="inline-block px-3 py-1 text-xs font-semibold border rounded-lg border-sky-200 bg-sky-50 text-sky-800">
                    Gerbang Pre-Test Wajib
                </span>
                <h2 class="text-lg font-bold text-slate-900">Kerjakan Pre-Test Terlebih Dahulu</h2>
                <p class="max-w-lg mx-auto text-sm leading-6 text-slate-600">
                    Materi modul ini baru dapat dibuka setelah Anda menyelesaikan Pre-Test baseline (1x percobaan).
                </p>
                <a class="el-btn el-btn-primary w-full sm:mx-auto sm:max-w-sm" href="{{ route('e-learning-karyawan.assessments.intro', [$assignment, 'pre_test']) }}">
                    Mulai Pre-Test
                </a>
            </section>
        @else
            {{-- Content Viewer Card --}}
            <section class="p-5 space-y-4 el-card sm:p-6">
                @if ($module->description)
                    <div class="p-4 text-sm leading-6 border rounded-xl border-slate-200/80 bg-slate-50/70 text-slate-700">
                        {{ $module->description }}
                    </div>
                @endif

                @if ($module->content_type === 'youtube')
                    <div
                        class="space-y-4"
                        id="yt-anti-skip-wrapper"
                        x-data="elProtectedYoutubePlayer()"
                        @contextmenu.prevent
                    >
                        <div id="yt-player-stage" x-ref="playerStage" class="space-y-3 el-youtube-stage">
                            <div
                                x-ref="videoContainer"
                                @contextmenu.prevent
                                class="el-youtube-container w-full aspect-video relative overflow-hidden bg-slate-900 rounded-xl border border-slate-800"
                            >
                                @if ($youtubeEmbedSrc)
                                    <iframe
                                        id="el-youtube-player"
                                        src="{{ $youtubeEmbedSrc }}"
                                        title="Materi Video {{ $module->title }}"
                                        tabindex="-1"
                                        allow="autoplay; encrypted-media; fullscreen"
                                        referrerpolicy="strict-origin-when-cross-origin"
                                        class="w-full h-full"
                                    ></iframe>
                                @else
                                    <div id="el-youtube-player" class="flex items-center justify-center w-full h-full text-sm text-slate-400">
                                        URL video YouTube tidak valid.
                                    </div>
                                @endif

                                {{-- 1) Full-Bleed Transparent Click-Shield Overlay (blocks YouTube hover/links & toggles Play/Pause) --}}
                                <div
                                    id="yt-click-shield"
                                    @click="togglePlay()"
                                    @contextmenu.prevent
                                    @dblclick.prevent="toggleFullscreen()"
                                    role="button"
                                    tabindex="0"
                                    @keydown.space.prevent="togglePlay()"
                                    @keydown.enter.prevent="togglePlay()"
                                    aria-label=" Area Video — Klik untuk Putar atau Jeda"
                                    class="absolute inset-0 z-10 cursor-pointer select-none"
                                ></div>

                                {{-- 2) Pause & End Dark Branded Curtain Overlay (completely hides YouTube pause/end cards & title bar) --}}
                                <div
                                    id="yt-curtain-overlay"
                                    x-show="showCurtain && !autoPausedByBlur"
                                    x-transition.opacity.duration.150ms
                                    @contextmenu.prevent
                                    class="absolute inset-0 z-20 flex flex-col items-center justify-center p-6 text-center select-none el-yt-curtain"
                                >
                                    <span class="px-3 py-1 text-[11px] font-bold tracking-wider uppercase border rounded-full border-emerald-500/30 bg-emerald-950/70 text-emerald-300">
                                        E-Learning Intira &bull; Proteksi Materi
                                    </span>

                                    <h3 class="max-w-lg mt-3 text-base font-bold text-white sm:text-lg">
                                        {{ $module->title }}
                                    </h3>

                                    <p
                                        class="mt-1 text-xs text-slate-300 sm:text-sm"
                                        x-text="playerState === 'ended'
                                            ? 'Sesi video selesai ditonton. Anda dapat melanjutkan ke tahap berikutnya di bawah.'
                                            : (playerState === 'paused'
                                                ? 'Pemutaran video sedang dijeda.'
                                                : 'Klik tombol di bawah untuk mulai menonton materi video.')"
                                    >
                                        Klik tombol di bawah untuk mulai menonton materi video.
                                    </p>

                                    <button
                                        type="button"
                                        id="yt-curtain-play-btn"
                                        @click.stop="resumeFromCurtain()"
                                        class="mt-5 el-btn el-btn-primary shadow-lg !px-6"
                                    >
                                        <svg class="w-4 h-4 shrink-0" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                                            <path d="M6.3 2.841A1.5 1.5 0 004 4.11V15.89a1.5 1.5 0 002.3 1.269l9.344-5.89a1.5 1.5 0 000-2.538L6.3 2.84z" />
                                        </svg>
                                        <span x-text="playerState === 'paused' ? 'Lanjutkan Menonton' : 'Putar Video'">Putar Video</span>
                                    </button>
                                </div>

                                {{-- 3) Dynamic Participant Watermark (Screen-Recording Deterrent, shifts every 12-15s) --}}
                                <div
                                    id="yt-participant-watermark"
                                    aria-hidden="true"
                                    :style="watermarkStyle"
                                    class="absolute z-[25] pointer-events-none select-none opacity-25 px-2.5 py-1.5 rounded-lg bg-slate-950/35 text-white text-[10px] sm:text-xs leading-tight font-semibold tracking-wide el-yt-watermark tabular-nums max-w-[78%]"
                                >
                                    <div class="truncate">{{ $watermarkName }}</div>
                                    <div class="truncate text-[9px] sm:text-[11px] font-medium">{{ $watermarkRoleBranch }}</div>
                                    <div class="truncate text-[9px] sm:text-[10px] font-normal" x-text="accessTimestamp">{{ $watermarkAccessAt }}</div>
                                </div>

                                {{-- 4) Auto-Pause Frosted Blur Overlay on Tab / Window Switch --}}
                                <div
                                    id="yt-blur-overlay"
                                    x-show="autoPausedByBlur"
                                    x-cloak
                                    x-transition.opacity.duration.150ms
                                    @contextmenu.prevent
                                    class="absolute inset-0 z-30 flex flex-col items-center justify-center p-6 text-center select-none el-yt-frosted-blur"
                                >
                                    <div class="flex items-center justify-center w-11 h-11 mb-3 border rounded-full border-amber-400/40 bg-amber-500/15 text-amber-300">
                                        <svg class="w-5 h-5" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                                            <path fill-rule="evenodd" d="M5.75 3a.75.75 0 00-.75.75v12.5c0 .414.336.75.75.75h1.5a.75.75 0 00.75-.75V3.75A.75.75 0 007.25 3h-1.5zm7 0a.75.75 0 00-.75.75v12.5c0 .414.336.75.75.75h1.5a.75.75 0 00.75-.75V3.75a.75.75 0 00-.75-.75h-1.5z" clip-rule="evenodd" />
                                        </svg>
                                    </div>

                                    <p class="max-w-md text-sm font-bold text-white sm:text-base">
                                        Video dijeda otomatis karena layar tidak aktif
                                    </p>
                                    <p class="max-w-md mt-1 text-xs text-slate-300">
                                        Tetap fokus pada layar materi ini selama menonton video pembelajaran.
                                    </p>

                                    <button
                                        type="button"
                                        id="yt-blur-resume-btn"
                                        @click.stop="resumeFromCurtain()"
                                        class="mt-4 el-btn el-btn-primary shadow-lg !px-5"
                                    >
                                        Lanjutkan Menonton
                                    </button>
                                </div>

                                {{-- 5) Friendly Error Curtain on YT onError (100/101/150) --}}
                                <div
                                    id="yt-error-overlay"
                                    x-show="videoErrorCode !== null"
                                    x-cloak
                                    @contextmenu.prevent
                                    class="absolute inset-0 z-40 flex flex-col items-center justify-center p-6 text-center select-none el-yt-curtain"
                                >
                                    <p class="max-w-md text-sm font-bold text-white sm:text-base">
                                        Video materi sedang tidak dapat diputar (akses video dibatasi atau sedang diperbarui). Progres Anda tetap aman&mdash;silakan coba lagi nanti atau hubungi atasan/HR.
                                    </p>
                                    <button
                                        type="button"
                                        id="yt-error-reload-btn"
                                        @click.stop="window.location.reload()"
                                        class="mt-4 el-btn el-btn-primary shadow-lg !px-5"
                                    >
                                        Coba Muat Ulang
                                    </button>
                                </div>
                            </div>

                            {{-- Custom HTML Controls Bar (remains visible inside outer fullscreen wrapper) --}}
                            <div class="flex flex-wrap items-center justify-between gap-2 p-3 border rounded-xl border-slate-200/80 bg-slate-50 el-yt-controls-bar">
                                <div class="flex flex-wrap items-center gap-2">
                                    <button
                                        type="button"
                                        id="yt-play-btn"
                                        @click="togglePlay()"
                                        class="el-btn el-btn-primary !min-h-[40px] !py-1.5 !px-3.5 !text-xs"
                                    >
                                        <span x-text="playerState === 'playing' ? 'Jeda' : 'Putar / Jeda'">Putar / Jeda</span>
                                    </button>

                                    <button
                                        type="button"
                                        id="yt-rewind-btn"
                                        @click="rewind10()"
                                        class="el-btn el-btn-secondary !min-h-[40px] !py-1.5 !px-3.5 !text-xs"
                                    >
                                        Mundur 10 Detik
                                    </button>

                                    <button
                                        type="button"
                                        id="yt-mute-btn"
                                        @click="toggleMute()"
                                        :aria-pressed="isMuted.toString()"
                                        class="el-btn el-btn-secondary !min-h-[40px] !py-1.5 !px-3.5 !text-xs"
                                    >
                                        <span x-text="isMuted ? 'Bunyikan' : 'Bisukan'">Bisukan</span>
                                    </button>

                                    <button
                                        type="button"
                                        id="yt-fullscreen-btn"
                                        @click="toggleFullscreen()"
                                        :aria-pressed="isFullscreen.toString()"
                                        class="el-btn el-btn-secondary !min-h-[40px] !py-1.5 !px-3.5 !text-xs"
                                    >
                                        <span x-text="isFullscreen ? 'Keluar Layar Penuh' : 'Layar Penuh'">Layar Penuh</span>
                                    </button>
                                </div>

                                <span class="inline-flex items-center gap-1.5 text-xs font-medium text-slate-600 el-yt-lock-note">
                                    <span class="w-2 h-2 rounded-full bg-[#0D9488]"></span>
                                    Kecepatan terkunci 1x &bull; Anti-skip aktif
                                </span>
                            </div>
                        </div>

                        <form method="POST" action="{{ route('e-learning-karyawan.learn.complete', $assignment) }}">
                            @csrf
                            <input type="hidden" name="video_duration" id="yt-video-duration" value="{{ (int) ($module->youtube_duration_seconds ?? 0) }}">
                            <button type="submit" id="yt-complete-btn"
                                @disabled(!$hasCompletedWatchSession && !in_array($assignment->status, ['post_test_pending', 'passed'], true))
                                class="w-full el-btn el-btn-primary disabled:opacity-50 disabled:cursor-not-allowed">
                                {{ $hasCompletedWatchSession || in_array($assignment->status, ['post_test_pending', 'passed'], true)
                                    ? ($hasActivePostTest ? 'Lanjut ke Post-Test' : 'Tandai Selesai')
                                    : 'Tonton video hingga selesai untuk melanjutkan' }}
                            </button>
                        </form>
                    </div>
                @elseif ($module->content_type === 'pdf')
                    <div class="space-y-4" x-data="{ remaining: {{ $remainingSeconds }} }"
                        x-init="if (remaining > 0) { const t = setInterval(() => { remaining--; if (remaining <= 0) clearInterval(t); }, 1000); }">
                        <div class="overflow-hidden border rounded-xl border-slate-200 bg-slate-100">
                            <iframe src="{{ route('e-learning-karyawan.learn.pdf', $assignment) }}"
                                class="w-full h-[65vh]" title="Dokumen PDF {{ $module->title }}"></iframe>
                        </div>
                        <div class="flex flex-wrap items-center justify-between gap-2 p-3 border rounded-xl border-slate-200/80 bg-slate-50">
                            <a href="{{ route('e-learning-karyawan.learn.pdf', $assignment) }}" target="_blank" class="text-sm font-semibold text-[#0B6B2E] hover:underline">
                                Buka PDF di Tab Baru
                            </a>
                            <span class="text-xs font-semibold text-slate-600 tabular-nums" x-show="remaining > 0">
                                Waktu baca minimal tersisa: <strong class="text-slate-900" x-text="remaining"></strong> detik
                            </span>
                        </div>

                        @if (in_array($assignment->status, ['assigned', 'in_progress'], true))
                            <form method="POST" action="{{ route('e-learning-karyawan.learn.complete', $assignment) }}">
                                @csrf
                                <button type="submit" :disabled="remaining > 0"
                                    class="w-full el-btn el-btn-primary disabled:opacity-50 disabled:cursor-not-allowed">
                                    <span x-show="remaining > 0" class="tabular-nums">Tunggu timer baca selesai (<span x-text="remaining"></span>d)</span>
                                    <span x-show="remaining <= 0">{{ $hasActivePostTest ? 'Selesai Membaca & Lanjut ke Post-Test' : 'Tandai Selesai Belajar' }}</span>
                                </button>
                            </form>
                        @endif
                    </div>
                @elseif ($module->content_type === 'canva')
                    <div class="space-y-4" x-data="{ remaining: {{ $remainingSeconds }} }"
                        x-init="if (remaining > 0) { const t = setInterval(() => { remaining--; if (remaining <= 0) clearInterval(t); }, 1000); }">
                        <div class="overflow-hidden border rounded-xl border-slate-200 aspect-video bg-slate-100">
                            <iframe src="{{ $module->content_url }}" class="w-full h-full" allowfullscreen title="Slide Canva"></iframe>
                        </div>
                        <div class="flex flex-wrap items-center justify-between gap-2 p-3 border rounded-xl border-slate-200/80 bg-slate-50">
                            <a href="{{ $module->content_url }}" target="_blank" rel="noopener noreferrer" class="text-sm font-semibold text-[#0B6B2E] hover:underline">
                                Buka Slide Canva di Tab Baru
                            </a>
                            <span class="text-xs font-semibold text-slate-600 tabular-nums" x-show="remaining > 0">
                                Timer selesai dalam <strong class="text-slate-900" x-text="remaining"></strong> detik
                            </span>
                        </div>

                        @if (in_array($assignment->status, ['assigned', 'in_progress'], true))
                            <form method="POST" action="{{ route('e-learning-karyawan.learn.complete', $assignment) }}">
                                @csrf
                                <button type="submit" :disabled="remaining > 0"
                                    class="w-full el-btn el-btn-primary disabled:opacity-50 disabled:cursor-not-allowed">
                                    <span x-show="remaining > 0" class="tabular-nums">Tunggu timer selesai (<span x-text="remaining"></span>d)</span>
                                    <span x-show="remaining <= 0">{{ $hasActivePostTest ? 'Selesai & Lanjut ke Post-Test' : 'Tandai Selesai Belajar' }}</span>
                                </button>
                            </form>
                        @endif
                    </div>
                @elseif ($module->content_type === 'zoom')
                    <div class="space-y-4" x-data="{ remaining: {{ $remainingSeconds }} }"
                        x-init="if (remaining > 0) { const t = setInterval(() => { remaining--; if (remaining <= 0) clearInterval(t); }, 1000); }">
                        <div class="flex flex-col gap-3 p-4 border rounded-xl sm:flex-row sm:items-center sm:justify-between border-sky-200 bg-sky-50/60">
                            <div>
                                <p class="text-sm font-bold text-slate-900">Tautan Sesi Live Zoom</p>
                                <p class="mt-0.5 text-xs text-slate-600">Ikuti sesi hingga selesai dan catat kode kehadiran dari pemateri.</p>
                            </div>
                            <a href="{{ $module->content_url }}" target="_blank" rel="noopener noreferrer" class="el-btn el-btn-secondary shrink-0">
                                Buka Meeting Zoom
                            </a>
                        </div>

                        @if (in_array($assignment->status, ['assigned', 'in_progress'], true))
                            <form method="POST" action="{{ route('e-learning-karyawan.learn.complete', $assignment) }}" class="space-y-3">
                                @csrf
                                @if (!empty($module->zoom_passcode))
                                    <div>
                                        <label for="zoom_passcode" class="block mb-1.5 text-sm font-semibold text-slate-700">
                                            Kode Kehadiran Sesi Zoom (Passcode) <span class="text-rose-600">*</span>
                                        </label>
                                        <input id="zoom_passcode" name="zoom_passcode" type="text" required
                                            placeholder="Masukkan kode kehadiran yang dibagikan pemateri"
                                            class="w-full el-input">
                                    </div>
                                @endif
                                <button type="submit" :disabled="remaining > 0"
                                    class="w-full el-btn el-btn-primary disabled:opacity-50 disabled:cursor-not-allowed">
                                    <span x-show="remaining > 0" class="tabular-nums">Tunggu timer sesi selesai (<span x-text="remaining"></span>d)</span>
                                    <span x-show="remaining <= 0">{{ $hasActivePostTest ? 'Verifikasi & Lanjut ke Post-Test' : 'Verifikasi Kehadiran & Selesai' }}</span>
                                </button>
                            </form>
                        @endif
                    </div>
                @elseif ($module->content_type === 'assessment_only')
                    <div class="p-5 space-y-4 border rounded-xl border-amber-200/80 bg-amber-50/40">
                        <div>
                            <h2 class="text-base font-bold text-slate-900">Modul Penugasan / Evaluasi Langsung</h2>
                            <p class="mt-1 text-sm text-slate-600">
                                Modul ini tidak memiliki materi bacaan atau video terpisah. Lanjutkan langsung untuk menyelesaikan atau mengerjakan Post-Test.
                            </p>
                        </div>
                        @if (in_array($assignment->status, ['assigned', 'in_progress'], true))
                            <form method="POST" action="{{ route('e-learning-karyawan.learn.complete', $assignment) }}">
                                @csrf
                                <button type="submit" class="w-full sm:w-auto el-btn el-btn-primary">
                                    {{ $hasActivePostTest ? 'Lanjut ke Post-Test' : 'Tandai Tugas Selesai' }}
                                </button>
                            </form>
                        @endif
                    </div>
                @endif
            </section>

            {{-- Status Footer --}}
            @if (in_array($assignment->status, ['post_test_pending', 'remedial'], true) && $hasActivePostTest)
                <section class="flex flex-col gap-4 p-5 border rounded-xl sm:flex-row sm:items-center sm:justify-between border-sky-200 bg-sky-50/70 text-slate-900">
                    <div>
                        <h2 class="text-base font-bold">{{ $assignment->status === 'remedial' ? 'Post-Test Remedial' : 'Materi Selesai — Siap Mengikuti Post-Test' }}</h2>
                        <p class="mt-1 text-sm text-slate-600">
                            {{ $assignment->status === 'remedial' ? 'Anda dapat mencoba kembali selama masih tersedia kuota percobaan.' : 'Lanjutkan untuk mengerjakan evaluasi akhir.' }}
                        </p>
                    </div>
                    <a class="el-btn el-btn-primary shrink-0" href="{{ route('e-learning-karyawan.assessments.intro', [$assignment, 'post_test']) }}">
                        {{ $assignment->status === 'remedial' ? 'Coba Lagi' : 'Mulai Post-Test' }}
                    </a>
                </section>
            @elseif ($assignment->status === 'waiting_essay_review')
                <section class="p-5 border rounded-xl border-amber-200 bg-amber-50/70 text-slate-900">
                    <h2 class="text-base font-bold">Menunggu Penilaian Supervisor</h2>
                    <p class="mt-1 text-sm text-slate-700 tabular-nums">
                        Skor Pilihan Ganda: <strong>{{ $assignment->pg_score !== null ? number_format($assignment->pg_score, 1).'%' : '—' }}</strong>. Jawaban esai/file sedang menunggu pemeriksaan.
                    </p>
                </section>
            @elseif ($assignment->status === 'passed')
                <section class="p-5 space-y-4 el-card el-card-gold">
                    <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                        <div>
                            <p class="text-xs font-bold tracking-wider uppercase text-[#A9803A]">Modul Selesai &amp; Lulus</p>
                            <h2 class="mt-0.5 text-lg font-bold text-slate-900">Selamat! Anda Dinyatakan LULUS</h2>
                            @if ($assignment->certificate_code)
                                <p class="mt-1 text-sm text-slate-700">
                                    Kode Sertifikat: <strong class="font-mono text-slate-900">{{ $assignment->certificate_code }}</strong>
                                </p>
                            @endif
                        </div>
                        <div class="flex flex-wrap gap-2">
                            @if ($assignment->certificate_code)
                                <a href="{{ route('e-learning-karyawan.certificates.download', $assignment) }}" class="el-btn el-btn-primary">
                                    Unduh Sertifikat PDF
                                </a>
                            @endif
                            <a href="{{ route('e-learning-karyawan.certificates.index', ['highlight' => $assignment->id]) }}" class="el-btn el-btn-gold">
                                Lihat di Sertifikat
                            </a>
                            @if ($nextEventModule)
                                <a href="{{ route('e-learning-karyawan.learn.module', $nextEventModule) }}" class="el-btn el-btn-teal">
                                    Modul Berikutnya di Event
                                </a>
                            @endif
                        </div>
                    </div>
                </section>
            @endif
        @endif
    </div>

    @if ($module->content_type === 'youtube' && !$isLocked && $assignment->status !== 'pre_test_pending')
        @if ($youtubeId)
            <script src="https://www.youtube.com/iframe_api" async></script>
        @endif
        <script>
            (function () {
                const videoId = @json($youtubeId);
                const heartbeatUrl = @json(route('e-learning-karyawan.learn.heartbeat', $assignment));
                const reportErrorUrl = @json(route('e-learning-karyawan.learn.report-video-error', $assignment));
                const csrfToken = @json(csrf_token());
                const completedBtnLabel = @json($hasActivePostTest ? 'Lanjut ke Post-Test' : 'Tandai Selesai');
                const initialAccessTimestamp = @json($watermarkAccessAt);
                const branchTz = @json($branchTz);
                const tzShort = @json($tzShort);

                const watermarkPositions = [
                    'top: 10%; left: 6%; transform: translate(0, 0);',
                    'top: 10%; left: 94%; transform: translate(-100%, 0);',
                    'top: 50%; left: 50%; transform: translate(-50%, -50%);',
                    'top: 84%; left: 6%; transform: translate(0, -100%);',
                    'top: 84%; left: 94%; transform: translate(-100%, -100%);',
                    'top: 26%; left: 50%; transform: translate(-50%, 0);'
                ];

                window.elProtectedYoutubePlayer = function () {
                    let maxWatchedSeconds = @json((int) $assignment->max_watched_seconds);
                    let videoDurationSeconds = @json((int) ($module->youtube_duration_seconds ?? 0));
                    let watchLogId = null;
                    let player = null;
                    let guardTimer = null;
                    let syncTimer = null;
                    let watermarkTimer = null;
                    let pendingPlayOnReady = false;
                    let fullscreenGuardUntil = 0;

                    function updateDurationField(duration) {
                        if (duration > 0) {
                            videoDurationSeconds = duration;
                            const input = document.getElementById('yt-video-duration');
                            if (input) input.value = String(duration);
                        }
                    }

                    function sendHeartbeat(currentTime, ended = false) {
                        return fetch(heartbeatUrl, {
                            method: 'POST',
                            headers: {
                                'Content-Type': 'application/json',
                                'Accept': 'application/json',
                                'X-CSRF-TOKEN': csrfToken
                            },
                            body: JSON.stringify({
                                current_time: Math.floor(currentTime),
                                watch_log_id: watchLogId,
                                ended: ended,
                                video_duration: videoDurationSeconds > 0 ? videoDurationSeconds : null
                            })
                        })
                        .then(r => r.ok ? r.json() : null)
                        .then(data => {
                            if (data && data.watch_log_id) {
                                watchLogId = data.watch_log_id;
                                maxWatchedSeconds = Math.max(maxWatchedSeconds, data.max_watched_seconds || 0);
                            }
                        })
                        .catch(() => null);
                    }

                    function stopTimers() {
                        if (guardTimer) {
                            clearInterval(guardTimer);
                            guardTimer = null;
                        }
                        if (syncTimer) {
                            clearInterval(syncTimer);
                            syncTimer = null;
                        }
                    }

                    function formatNowTimestamp() {
                        try {
                            const parts = new Intl.DateTimeFormat('en-GB', {
                                timeZone: branchTz,
                                day: '2-digit',
                                month: '2-digit',
                                year: 'numeric',
                                hour: '2-digit',
                                minute: '2-digit',
                                hour12: false
                            }).formatToParts(new Date());
                            const get = (t) => parts.find(p => p.type === t)?.value || '';
                            return `${get('day')}/${get('month')}/${get('year')} ${get('hour')}:${get('minute')} ${tzShort}`;
                        } catch (_) {
                            return initialAccessTimestamp;
                        }
                    }

                    return {
                        isReady: false,
                        playerState: 'unstarted',
                        isMuted: false,
                        isFullscreen: false,
                        autoPausedByBlur: false,
                        videoErrorCode: null,
                        errorReported: false,
                        watermarkIndex: 0,
                        accessTimestamp: initialAccessTimestamp,

                        get showCurtain() {
                            return this.playerState === 'unstarted'
                                || this.playerState === 'paused'
                                || this.playerState === 'ended';
                        },

                        get watermarkStyle() {
                            return watermarkPositions[this.watermarkIndex % watermarkPositions.length];
                        },

                        init() {
                            this.scheduleWatermarkShift();
                            this.bindFocusAndFullscreenGuards();

                            if (!videoId) return;

                            if (window.YT && typeof window.YT.Player === 'function') {
                                this.mountPlayer();
                            } else {
                                const previousReady = window.onYouTubeIframeAPIReady;
                                window.onYouTubeIframeAPIReady = () => {
                                    if (typeof previousReady === 'function') previousReady();
                                    this.mountPlayer();
                                };
                            }
                        },

                        scheduleWatermarkShift() {
                            const nextDelay = 12000 + Math.floor(Math.random() * 3001); // 12-15 seconds
                            watermarkTimer = setTimeout(() => {
                                let nextIdx = Math.floor(Math.random() * watermarkPositions.length);
                                if (nextIdx === this.watermarkIndex) {
                                    nextIdx = (this.watermarkIndex + 1) % watermarkPositions.length;
                                }
                                this.watermarkIndex = nextIdx;
                                this.accessTimestamp = formatNowTimestamp();
                                this.scheduleWatermarkShift();
                            }, nextDelay);
                        },

                        triggerAutoPauseBlur() {
                            if (Date.now() < fullscreenGuardUntil) return;

                            const wasActive = this.playerState === 'playing' || this.playerState === 'buffering';
                            if (player && typeof player.pauseVideo === 'function') {
                                try {
                                    player.pauseVideo();
                                } catch (_) {}
                            }
                            stopTimers();
                            if (wasActive || this.playerState === 'paused') {
                                this.playerState = 'paused';
                            }
                            this.autoPausedByBlur = true;
                        },

                        bindFocusAndFullscreenGuards() {
                            document.addEventListener('visibilitychange', () => {
                                if (document.hidden || document.visibilityState === 'hidden') {
                                    this.triggerAutoPauseBlur();
                                }
                            });

                            window.addEventListener('blur', () => {
                                if (Date.now() < fullscreenGuardUntil) return;
                                const activeEl = document.activeElement;
                                if (activeEl && activeEl.tagName === 'IFRAME' && this.$refs.videoContainer?.contains(activeEl)) {
                                    window.focus();
                                    return;
                                }
                                this.triggerAutoPauseBlur();
                            });

                            const syncFullscreenState = () => {
                                const fsElement = document.fullscreenElement || document.webkitFullscreenElement || null;
                                this.isFullscreen = Boolean(fsElement && fsElement === this.$refs.playerStage);
                            };

                            document.addEventListener('fullscreenchange', syncFullscreenState);
                            document.addEventListener('webkitfullscreenchange', syncFullscreenState);
                        },

                        mountPlayer() {
                            if (player || !window.YT || typeof window.YT.Player !== 'function') return;
                            const self = this;

                            player = new YT.Player('el-youtube-player', {
                                host: 'https://www.youtube-nocookie.com',
                                playerVars: {
                                    controls: 0,
                                    rel: 0,
                                    modestbranding: 1,
                                    iv_load_policy: 3,
                                    disablekb: 1,
                                    playsinline: 1,
                                    enablejsapi: 1
                                },
                                events: {
                                    onReady: function (e) {
                                        self.isReady = true;
                                        e.target.setPlaybackRate(1);
                                        if (typeof e.target.isMuted === 'function') {
                                            self.isMuted = Boolean(e.target.isMuted());
                                        }
                                        const preciseDuration = typeof e.target.getDuration === 'function'
                                            ? Math.floor(e.target.getDuration())
                                            : 0;
                                        if (preciseDuration > 0) {
                                            updateDurationField(preciseDuration);
                                        }
                                        if (maxWatchedSeconds > 0) {
                                            e.target.seekTo(maxWatchedSeconds, true);
                                        }
                                        if (pendingPlayOnReady && !self.autoPausedByBlur) {
                                            pendingPlayOnReady = false;
                                            e.target.playVideo();
                                        }
                                    },
                                    onPlaybackRateChange: function (e) {
                                        if (e.data !== 1) {
                                            e.target.setPlaybackRate(1);
                                        }
                                    },
                                    onStateChange: function (e) {
                                        if (e.data === YT.PlayerState.PLAYING) {
                                            self.playerState = 'playing';
                                            self.autoPausedByBlur = false;
                                            e.target.setPlaybackRate(1);

                                            const liveDuration = typeof e.target.getDuration === 'function'
                                                ? Math.floor(e.target.getDuration())
                                                : 0;
                                            if (liveDuration > 0 && videoDurationSeconds === 0) {
                                                updateDurationField(liveDuration);
                                            }

                                            if (!guardTimer) {
                                                guardTimer = setInterval(function () {
                                                    if (!player || typeof player.getCurrentTime !== 'function') return;
                                                    if (typeof player.getPlaybackRate === 'function' && player.getPlaybackRate() !== 1) {
                                                        player.setPlaybackRate(1);
                                                    }
                                                    const current = player.getCurrentTime();
                                                    // 5-second buffer tolerance prevents snap-back on network jitter
                                                    if (current > maxWatchedSeconds + 5) {
                                                        player.seekTo(maxWatchedSeconds, true);
                                                        return;
                                                    }
                                                    if (current > maxWatchedSeconds) {
                                                        maxWatchedSeconds = Math.floor(current);
                                                    }
                                                }, 1000);
                                            }

                                            if (!syncTimer) {
                                                syncTimer = setInterval(function () {
                                                    if (!player || typeof player.getCurrentTime !== 'function') return;
                                                    sendHeartbeat(player.getCurrentTime(), false);
                                                }, 10000);
                                            }
                                            sendHeartbeat(player.getCurrentTime(), false);
                                        } else if (e.data === YT.PlayerState.BUFFERING) {
                                            self.playerState = 'buffering';
                                        } else if (e.data === YT.PlayerState.PAUSED) {
                                            self.playerState = 'paused';
                                            stopTimers();
                                        } else if (e.data === YT.PlayerState.ENDED) {
                                            self.playerState = 'ended';
                                            stopTimers();
                                            const duration = typeof player.getDuration === 'function' && player.getDuration() > 0
                                                ? Math.floor(player.getDuration())
                                                : (videoDurationSeconds > 0 ? videoDurationSeconds : maxWatchedSeconds);
                                            updateDurationField(duration);
                                            sendHeartbeat(duration, true).then(function () {
                                                const btn = document.getElementById('yt-complete-btn');
                                                if (btn) {
                                                    btn.disabled = false;
                                                    btn.textContent = completedBtnLabel;
                                                }
                                            });
                                        } else if (e.data === YT.PlayerState.UNSTARTED || e.data === YT.PlayerState.CUED) {
                                            self.playerState = 'unstarted';
                                            stopTimers();
                                        }
                                    },
                                    onError: function (e) {
                                        stopTimers();
                                        self.videoErrorCode = String(e.data ?? 'unknown');
                                        if (!self.errorReported) {
                                            self.errorReported = true;
                                            fetch(reportErrorUrl, {
                                                method: 'POST',
                                                headers: {
                                                    'Content-Type': 'application/json',
                                                    'Accept': 'application/json',
                                                    'X-CSRF-TOKEN': csrfToken
                                                },
                                                body: JSON.stringify({ error_code: self.videoErrorCode })
                                            }).catch(() => null);
                                        }
                                    }
                                }
                            });
                        },

                        resumeFromCurtain() {
                            this.autoPausedByBlur = false;
                            if (!player || !this.isReady || typeof player.playVideo !== 'function') {
                                pendingPlayOnReady = true;
                                return;
                            }
                            if (this.playerState === 'ended' && typeof player.seekTo === 'function') {
                                player.seekTo(0, true);
                            }
                            this.playerState = 'buffering';
                            player.playVideo();
                        },

                        togglePlay() {
                            if (this.autoPausedByBlur) {
                                this.resumeFromCurtain();
                                return;
                            }
                            if (!player || !this.isReady || typeof player.getPlayerState !== 'function') {
                                pendingPlayOnReady = true;
                                return;
                            }
                            const state = player.getPlayerState();
                            if (state === YT.PlayerState.PLAYING || state === YT.PlayerState.BUFFERING) {
                                player.pauseVideo();
                                this.playerState = 'paused';
                            } else {
                                if (state === YT.PlayerState.ENDED && typeof player.seekTo === 'function') {
                                    player.seekTo(0, true);
                                }
                                this.playerState = 'buffering';
                                player.playVideo();
                            }
                        },

                        rewind10() {
                            if (!player || !this.isReady || typeof player.getCurrentTime !== 'function') return;
                            const target = Math.max(0, player.getCurrentTime() - 10);
                            player.seekTo(target, true);
                        },

                        toggleMute() {
                            if (!player || !this.isReady) return;
                            if (typeof player.isMuted === 'function' && player.isMuted()) {
                                player.unMute();
                                this.isMuted = false;
                            } else if (typeof player.mute === 'function') {
                                player.mute();
                                this.isMuted = true;
                            }
                        },

                        toggleFullscreen() {
                            const stage = this.$refs.playerStage;
                            if (!stage) return;
                            fullscreenGuardUntil = Date.now() + 500;

                            const fsElement = document.fullscreenElement || document.webkitFullscreenElement;
                            if (fsElement) {
                                if (document.exitFullscreen) {
                                    document.exitFullscreen().catch(() => {});
                                } else if (document.webkitExitFullscreen) {
                                    document.webkitExitFullscreen();
                                }
                            } else {
                                if (stage.requestFullscreen) {
                                    stage.requestFullscreen().catch(() => {});
                                } else if (stage.webkitRequestFullscreen) {
                                    stage.webkitRequestFullscreen();
                                }
                            }
                        }
                    };
                };
            })();
        </script>
    @endif
</x-app-layout>
