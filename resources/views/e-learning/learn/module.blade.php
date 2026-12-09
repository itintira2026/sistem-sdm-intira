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
    @endphp

    <x-slot name="header">
        <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
            <div>
                <div class="flex flex-wrap items-center gap-2">
                    <h1 class="text-xl font-bold tracking-tight text-slate-900 sm:text-2xl">{{ $module->title }}</h1>
                    <span class="px-2.5 py-1 text-xs font-semibold border rounded-lg border-slate-200 bg-slate-50 text-slate-700 tabular-nums">
                        v{{ $assignment->module_version }}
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
                    <div class="space-y-4" id="yt-anti-skip-wrapper">
                        <div class="el-youtube-container w-full aspect-video relative overflow-hidden bg-slate-900 rounded-xl border border-slate-800">
                            <div id="el-youtube-player" class="w-full h-full"></div>
                        </div>

                        <div class="flex flex-wrap items-center justify-between gap-2 p-3 border rounded-xl border-slate-200/80 bg-slate-50">
                            <div class="flex flex-wrap gap-2">
                                <button type="button" id="yt-play-btn" class="el-btn el-btn-primary">Putar / Jeda</button>
                                <button type="button" id="yt-rewind-btn" class="el-btn el-btn-secondary">Mundur 10 Detik</button>
                            </div>
                            <span class="inline-flex items-center gap-1.5 text-xs font-medium text-slate-600">
                                <span class="w-2 h-2 rounded-full bg-[#0D9488]"></span>
                                Kecepatan terkunci 1x &bull; Anti-skip aktif
                            </span>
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

    @if ($module->content_type === 'youtube' && !$isLocked && $assignment->status !== 'pre_test_pending' && $youtubeId)
        <script src="https://www.youtube.com/iframe_api"></script>
        <script>
            (function () {
                const videoId = @json($youtubeId);
                const heartbeatUrl = @json(route('e-learning-karyawan.learn.heartbeat', $assignment));
                const csrfToken = @json(csrf_token());
                let maxWatchedSeconds = @json((int) $assignment->max_watched_seconds);
                let videoDurationSeconds = @json((int) ($module->youtube_duration_seconds ?? 0));
                let watchLogId = null;
                let player = null;
                let guardTimer = null;
                let syncTimer = null;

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
                    });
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

                window.onYouTubeIframeAPIReady = function () {
                    player = new YT.Player('el-youtube-player', {
                        width: '100%',
                        height: '100%',
                        videoId: videoId,
                        playerVars: {
                            controls: 0,
                            disablekb: 1,
                            rel: 0,
                            modestbranding: 1,
                            playsinline: 1
                        },
                        events: {
                            onReady: function (e) {
                                e.target.setPlaybackRate(1);
                                const preciseDuration = typeof e.target.getDuration === 'function'
                                    ? Math.floor(e.target.getDuration())
                                    : 0;
                                if (preciseDuration > 0) {
                                    updateDurationField(preciseDuration);
                                }
                                if (maxWatchedSeconds > 0) {
                                    e.target.seekTo(maxWatchedSeconds, true);
                                }
                            },
                            onPlaybackRateChange: function (e) {
                                if (e.data !== 1) {
                                    e.target.setPlaybackRate(1);
                                }
                            },
                            onStateChange: function (e) {
                                if (e.data === YT.PlayerState.PLAYING) {
                                    const liveDuration = typeof e.target.getDuration === 'function'
                                        ? Math.floor(e.target.getDuration())
                                        : 0;
                                    if (liveDuration > 0 && videoDurationSeconds === 0) {
                                        updateDurationField(liveDuration);
                                    }

                                    if (!guardTimer) {
                                        guardTimer = setInterval(function () {
                                            if (!player || typeof player.getCurrentTime !== 'function') return;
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
                                } else if (e.data === YT.PlayerState.PAUSED) {
                                    stopTimers();
                                } else if (e.data === YT.PlayerState.ENDED) {
                                    stopTimers();
                                    const duration = typeof player.getDuration === 'function' && player.getDuration() > 0
                                        ? Math.floor(player.getDuration())
                                        : (videoDurationSeconds > 0 ? videoDurationSeconds : maxWatchedSeconds);
                                    updateDurationField(duration);
                                    sendHeartbeat(duration, true).then(function () {
                                        const btn = document.getElementById('yt-complete-btn');
                                        if (btn) {
                                            btn.disabled = false;
                                            btn.textContent = @json($hasActivePostTest ? 'Lanjut ke Post-Test' : 'Tandai Selesai');
                                        }
                                    });
                                }
                            }
                        }
                    });
                };

                document.getElementById('yt-play-btn')?.addEventListener('click', function () {
                    if (!player || typeof player.getPlayerState !== 'function') return;
                    if (player.getPlayerState() === YT.PlayerState.PLAYING) {
                        player.pauseVideo();
                    } else {
                        player.playVideo();
                    }
                });

                document.getElementById('yt-rewind-btn')?.addEventListener('click', function () {
                    if (!player || typeof player.getCurrentTime !== 'function') return;
                    const target = Math.max(0, player.getCurrentTime() - 10);
                    player.seekTo(target, true);
                });
            })();
        </script>
    @endif
</x-app-layout>
