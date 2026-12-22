<x-app-layout>
    <x-slot name="visualTheme">elearning</x-slot>
    <x-slot name="pageClass">elearning-ui</x-slot>

    <x-slot name="header">
        <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
            <div>
                <div class="flex flex-wrap items-center gap-2">
                    <h1 class="text-xl font-bold tracking-tight text-slate-900 sm:text-2xl">{{ $module->title }}</h1>
                    <span class="px-2.5 py-1 text-xs font-semibold border rounded-lg border-slate-200 bg-slate-50 text-slate-700 tabular-nums">
                        v{{ $module->version_label }}
                    </span>
                    @include('e-learning.components.status-badge', ['status' => $module->is_active ? 'active' : 'inactive'])
                </div>
                <p class="mt-1 text-sm text-slate-600">
                    Slug: <span class="font-mono text-xs">{{ $module->slug }}</span> &bull;
                    Divisi: {{ $module->ownerDivision?->name ?? $module->division?->name ?? 'Umum' }}
                </p>
                @if (filled($module->version_note))
                    <p class="mt-1 text-xs text-slate-500">Catatan versi: {{ $module->version_note }}</p>
                @endif
            </div>
            <div class="flex flex-wrap items-center gap-2 shrink-0">
                <form method="GET" action="{{ route('e-learning-karyawan.modules.export-csv', $module) }}" class="flex flex-wrap items-center gap-1.5">
                    <label for="module-export-periode" class="sr-only">Periode Bulan (YYYY-MM)</label>
                    <input id="module-export-periode" name="periode" type="month" value="{{ request('periode') }}" class="el-input !min-h-[40px] !py-1.5 !text-xs w-36" title="Filter bulan tugas/selesai (opsional)">
                    <button type="submit" class="el-btn el-btn-secondary !min-h-[40px] !py-1.5 !text-xs">
                        Export CSV Modul
                    </button>
                </form>
                @if ($canManage)
                    <a href="{{ route('e-learning-karyawan.modules.questions.index', $module) }}" class="el-btn el-btn-primary">
                        Kelola Soal
                    </a>
                    <a href="{{ route('e-learning-karyawan.modules.edit', $module) }}" class="el-btn el-btn-secondary">
                        Ubah Modul
                    </a>
                @endif
                <a href="{{ route('e-learning-karyawan.modules.index') }}" class="el-btn el-btn-secondary">
                    Kembali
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

        @if (session('warning'))
            <div class="p-4 text-sm font-medium border rounded-xl border-amber-200 bg-amber-50 text-amber-900" role="status">
                {{ session('warning') }}
            </div>
        @endif

        @if ($errors->any())
            <div class="p-4 text-sm border rounded-xl border-rose-200 bg-rose-50 text-rose-800" role="alert">
                {{ $errors->first() }}
            </div>
        @endif

        @if ($module->content_type === 'youtube' && $module->last_video_error_at)
            <div class="flex flex-col gap-3 p-4 border rounded-xl border-rose-300 bg-rose-50 text-rose-900 sm:flex-row sm:items-center sm:justify-between" role="alert">
                <div>
                    <p class="text-sm font-bold">Kendala Pemutaran Video Terdeteksi</p>
                    <p class="mt-0.5 text-xs">
                        Terakhir dilaporkan pada <strong>{{ $module->last_video_error_at->format('d/m/Y H:i') }}</strong>
                        (Kode: <span class="font-mono font-semibold">{{ $module->last_video_error_code ?: 'unknown' }}</span>).
                        Periksa pengaturan privasi/embed YouTube lalu klik Cek Ulang Akses Video.
                    </p>
                </div>
                <form method="POST" action="{{ route('e-learning-karyawan.modules.recheck-youtube', $module) }}" class="shrink-0">
                    @csrf
                    <button type="submit" class="el-btn el-btn-danger !min-h-[38px] !py-1.5 !px-4 !text-xs">
                        Cek Ulang Akses Video
                    </button>
                </form>
            </div>
        @endif

        <section class="p-5 space-y-3 el-card sm:p-6">
            <h2 class="text-base font-bold text-slate-900">Informasi Materi</h2>
            <p class="text-sm leading-6 text-slate-600">{{ $module->description ?: 'Tidak ada deskripsi tambahan.' }}</p>

            <dl class="grid grid-cols-1 gap-3 pt-4 text-sm border-t sm:grid-cols-3 border-slate-100">
                <div>
                    <dt class="text-xs font-semibold tracking-wide uppercase text-slate-500">Tipe Materi</dt>
                    <dd class="mt-1 font-semibold text-slate-900">{{ strtoupper(str_replace('_', ' ', $module->content_type)) }}</dd>
                </div>
                <div>
                    <dt class="text-xs font-semibold tracking-wide uppercase text-slate-500">Durasi Minimal</dt>
                    <dd class="mt-1 font-semibold text-slate-900 tabular-nums">{{ $module->min_duration_seconds }} detik</dd>
                </div>
                <div>
                    <dt class="text-xs font-semibold tracking-wide uppercase text-slate-500">Status Katalog</dt>
                    <dd class="mt-1 font-semibold text-slate-900">{{ $module->is_active ? 'Aktif' : 'Nonaktif / Arsip' }}</dd>
                </div>
            </dl>

            @if ($module->content_type === 'pdf' && $module->file_path)
                <div class="pt-3">
                    <a href="{{ route('e-learning-karyawan.modules.pdf', $module) }}" class="el-btn el-btn-secondary">
                        Unduh Dokumen PDF Modul
                    </a>
                </div>
            @elseif ($module->content_url)
                <div class="flex flex-wrap items-center justify-between gap-3 pt-3 text-sm">
                    <div>
                        <span class="font-semibold text-slate-700">Tautan Materi:</span>
                        <a href="{{ $module->content_url }}" target="_blank" rel="noopener noreferrer" class="text-[#0B6B2E] underline break-all">
                            {{ $module->content_url }}
                        </a>
                    </div>
                    @if ($module->content_type === 'youtube')
                        <form method="POST" action="{{ route('e-learning-karyawan.modules.recheck-youtube', $module) }}">
                            @csrf
                            <button type="submit" class="el-btn el-btn-secondary !min-h-[38px] !py-1.5 !px-3.5 !text-xs">
                                Cek Ulang Akses Video
                            </button>
                        </form>
                    @endif
                </div>
            @endif
        </section>

        @foreach ($assessments as $assessment)
            <section class="p-5 space-y-4 el-card sm:p-6">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <h2 class="text-base font-bold text-slate-900">
                        {{ $assessment->type === 'pre_test' ? 'Daftar Soal Pre-Test' : 'Daftar Soal Post-Test' }}
                    </h2>
                    <span class="px-2.5 py-1 text-xs font-semibold border rounded-lg border-slate-200 bg-slate-50 text-slate-700 tabular-nums">
                        {{ $assessment->activeQuestions->count() }} Soal
                    </span>
                </div>

                @if ($assessment->type === 'post_test' && $assessment->activeQuestions->isEmpty())
                    <div class="flex items-start gap-2.5 rounded-xl border border-amber-200 bg-amber-50/80 p-3.5 text-sm text-amber-900" role="status">
                        <span class="inline-flex shrink-0 rounded-lg border border-amber-300 bg-amber-100 px-2.5 py-1 text-xs font-bold text-amber-800">Post-Test 0 soal</span>
                        <p>Post-Test aktif tanpa soal; peserta otomatis lulus setelah menyelesaikan materi.</p>
                    </div>
                @endif

                @forelse ($assessment->activeQuestions as $idx => $question)
                    <div class="p-4 border rounded-xl border-slate-200 bg-slate-50/50">
                        <div class="flex flex-wrap items-center gap-2 mb-2">
                            <span class="px-2 py-0.5 text-xs font-semibold border rounded-md border-slate-200 bg-white text-slate-700">
                                {{ strtoupper(str_replace('_', ' ', $question->question_type)) }}
                            </span>
                            <span class="px-2 py-0.5 text-xs font-semibold rounded-md bg-teal-50 text-[#0D9488] tabular-nums">
                                {{ $question->points }} Poin
                            </span>
                        </div>

                        <p class="text-sm font-semibold text-slate-900">{{ $idx + 1 }}. {{ $question->question_text }}</p>

                        @if ($question->question_type === 'multiple_choice')
                            @php $letters = ['A', 'B', 'C', 'D', 'E', 'F']; @endphp
                            <ul class="mt-2.5 space-y-1.5 text-sm text-slate-700">
                                @foreach ($question->options as $oIdx => $option)
                                    <li class="flex items-center gap-2 {{ $canSeeAnswerKeys && $option->is_correct ? 'font-semibold text-[#0B6B2E]' : '' }}">
                                        <span class="font-semibold">{{ $letters[$oIdx] ?? ($oIdx + 1) }}.</span>
                                        <span>{{ $option->option_text }}</span>
                                        @if ($canSeeAnswerKeys && $option->is_correct)
                                            <span class="px-2 py-0.5 text-xs font-semibold border rounded-md border-emerald-200 bg-emerald-50 text-[#0B6B2E]">Benar</span>
                                        @endif
                                    </li>
                                @endforeach
                            </ul>
                        @elseif ($canSeeAnswerKeys && $question->grading_guide)
                            <p class="p-3 mt-2.5 text-xs border rounded-lg border-slate-200 bg-white text-slate-700">
                                <strong>Panduan Penilaian:</strong> {{ $question->grading_guide }}
                            </p>
                        @endif
                    </div>
                @empty
                    <p class="text-sm text-slate-500">Belum ada soal aktif pada sesi ini.</p>
                @endforelse
            </section>
        @endforeach
    </div>
</x-app-layout>
