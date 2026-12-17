<x-app-layout>
    <x-slot name="visualTheme">elearning</x-slot>
    <x-slot name="pageClass">elearning-ui</x-slot>
    <x-slot name="header">
        <div class="flex flex-col gap-3 w-full max-w-7xl px-4 mx-auto sm:flex-row sm:items-center sm:justify-between sm:px-6">
            <div>
                <p class="text-xs font-bold tracking-wider uppercase text-[#A9803A]">Rekam Jejak &amp; Sertifikasi</p>
                <h1 class="mt-0.5 text-xl font-bold tracking-tight text-slate-900 sm:text-2xl">Riwayat &amp; Sertifikat Saya</h1>
                <p class="mt-1 text-sm text-slate-600">Riwayat pembelajaran, rincian nilai, dan sertifikat kelulusan Anda.</p>
            </div>
            <div class="flex flex-wrap gap-2 shrink-0">
                @if ($canVerify)
                    <a href="{{ route('e-learning-karyawan.certificates.verify') }}" class="el-btn el-btn-secondary">Verifikasi Sertifikat</a>
                @endif
                <a href="{{ route('e-learning-karyawan.learn.index') }}" class="el-btn el-btn-secondary">Kembali ke Belajar Saya</a>
            </div>
        </div>
    </x-slot>

    <main
        class="px-4 py-6 mx-auto space-y-5 max-w-7xl sm:px-6"
        x-data="{
            copyCode(code) {
                if (!code) return;
                if (navigator.clipboard && navigator.clipboard.writeText) {
                    navigator.clipboard.writeText(code).then(() => {
                        if (window.elToast) window.elToast('Kode sertifikat berhasil disalin.', 'success');
                    }).catch(() => this.fallbackCopy(code));
                } else {
                    this.fallbackCopy(code);
                }
            },
            fallbackCopy(code) {
                const input = document.createElement('textarea');
                input.value = code;
                input.style.position = 'fixed';
                input.style.opacity = '0';
                document.body.appendChild(input);
                input.select();
                try {
                    document.execCommand('copy');
                    if (window.elToast) window.elToast('Kode sertifikat berhasil disalin.', 'success');
                } catch (_) {
                    if (window.elToast) window.elToast('Tidak dapat menyalin kode secara otomatis.', 'warning');
                }
                document.body.removeChild(input);
            }
        }"
    >
        @include('e-learning.components.ui-shell')

        @if (session('success'))
            <div class="p-4 text-sm font-medium border rounded-xl border-emerald-200 bg-emerald-50 text-[#0B6B2E]" role="status">
                {{ session('success') }}
            </div>
        @endif

        {{-- Spotlight Banner when redirected after completing a module/post-test --}}
        @if ($highlightedAssignment)
            @php
                $hlTitle = $highlightedAssignment->assignable?->title ?? 'Pembelajaran Intira';
            @endphp
            <section class="p-5 sm:p-6 el-card el-card-gold">
                <div class="flex flex-col gap-4 lg:flex-row lg:items-center lg:justify-between">
                    <div class="space-y-1.5">
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="px-2.5 py-0.5 text-xs font-bold tracking-wide uppercase border rounded-md border-[#E8DEC8] bg-[#FAF6EE] text-[#8B6524]">
                                Pencapaian Terbaru
                            </span>
                            @include('e-learning.components.status-badge', [
                                'status' => $highlightedAssignment->status,
                                'label' => $highlightedAssignment->status === 'waiting_essay_review' ? 'Menunggu Koreksi (Under Review)' : null,
                            ])
                        </div>
                        <h2 class="text-lg font-bold text-slate-900">{{ $hlTitle }}</h2>
                        <p class="text-sm text-slate-600 tabular-nums">
                            Diselesaikan pada {{ $highlightedAssignment->completed_at?->format('d/m/Y H:i') ?? now()->format('d/m/Y H:i') }}
                            @if ($highlightedAssignment->certificate_code)
                                &bull; Kode: <span class="font-mono font-semibold text-slate-900">{{ $highlightedAssignment->certificate_code }}</span>
                            @endif
                        </p>
                    </div>
                    <div class="flex flex-wrap gap-2 shrink-0">
                        @if ($highlightedAssignment->certificate_code)
                            <button type="button" @click="copyCode(@js($highlightedAssignment->certificate_code))" class="el-btn el-btn-gold">
                                Salin Kode
                            </button>
                            <a href="{{ route('e-learning-karyawan.certificates.download', $highlightedAssignment) }}" class="el-btn el-btn-primary">
                                Unduh Sertifikat PDF
                            </a>
                        @endif
                        @if ($nextEventModule)
                            <a href="{{ route('e-learning-karyawan.learn.module', $nextEventModule) }}" class="el-btn el-btn-teal">
                                Modul Berikutnya di Event
                            </a>
                        @endif
                    </div>
                </div>
            </section>
        @endif

        @if ($assignments->isEmpty())
            <section class="p-10 text-center el-card">
                <h2 class="font-bold text-slate-900">Belum ada riwayat</h2>
                <p class="mt-1 text-sm text-slate-600">Penugasan yang telah selesai atau memiliki hasil akan tampil di sini.</p>
            </section>
        @else
            <div class="space-y-4">
                @foreach ($assignments as $assignment)
                    @php
                        $title = $assignment->assignable?->title ?? 'Pembelajaran Intira';
                        $isHighlighted = (int) ($highlightId ?? 0) === (int) $assignment->id;
                    @endphp
                    <article class="p-5 sm:p-6 el-card {{ $isHighlighted ? 'el-card-gold ring-2 ring-[#A9803A]/25' : '' }}">
                        <div class="flex flex-col gap-4 lg:flex-row lg:items-start lg:justify-between">
                            <div class="space-y-2.5 flex-1 min-w-0">
                                <div class="flex flex-wrap items-center gap-2">
                                    @include('e-learning.components.status-badge', [
                                        'status' => $assignment->status,
                                        'label' => $assignment->status === 'waiting_essay_review' ? 'Menunggu Koreksi (Under Review)' : null,
                                    ])
                                    @if ($isHighlighted)
                                        <span class="px-2 py-0.5 text-[11px] font-bold border rounded-md border-[#E8DEC8] bg-[#FAF6EE] text-[#8B6524]">
                                            Baru Selesai
                                        </span>
                                    @endif
                                    <span class="text-xs font-medium text-slate-500 tabular-nums">
                                        {{ $assignment->completed_at?->format('d/m/Y') ?? 'Belum selesai' }}
                                    </span>
                                </div>

                                <h2 class="text-lg font-bold text-slate-900">{{ $title }}</h2>

                                @if ($assignment->parent?->assignable && $assignment->assignable_type === \App\Models\ELearning\ELearningModule::class)
                                    <p class="text-sm text-slate-600">Event: {{ $assignment->parent->assignable->title }}</p>
                                @endif

                                <dl class="grid grid-cols-2 gap-x-6 gap-y-3 pt-3 border-t sm:grid-cols-4 border-slate-100 tabular-nums">
                                    <div>
                                        <dt class="text-xs text-slate-500">Skor Pilihan Ganda</dt>
                                        <dd class="mt-1 font-semibold text-slate-900">{{ $assignment->pg_score !== null ? number_format($assignment->pg_score, 1).'%' : '—' }}</dd>
                                    </div>
                                    <div>
                                        <dt class="text-xs text-slate-500">Skor Esai / Berkas</dt>
                                        <dd class="mt-1 font-semibold text-slate-900">{{ $assignment->essay_score !== null ? number_format($assignment->essay_score, 1).'%' : '—' }}</dd>
                                    </div>
                                    <div>
                                        <dt class="text-xs text-slate-500">Nilai Akhir</dt>
                                        <dd class="mt-1 font-semibold {{ $assignment->status === 'passed' ? 'text-[#0B6B2E]' : 'text-slate-900' }}">
                                            {{ $assignment->final_score !== null ? number_format($assignment->final_score, 1).'%' : '—' }}
                                        </dd>
                                    </div>
                                    <div>
                                        <dt class="text-xs text-slate-500">Kode Sertifikat</dt>
                                        <dd class="mt-1 font-mono text-xs break-all text-slate-700">{{ $assignment->certificate_code ?: '—' }}</dd>
                                    </div>
                                </dl>

                                @php
                                    $submittedAttempts = $assignment->relationLoaded('attempts')
                                        ? $assignment->attempts
                                        : collect();
                                @endphp
                                @if ($submittedAttempts->isNotEmpty())
                                    <div class="flex flex-wrap items-center gap-2 pt-2">
                                        @foreach ($submittedAttempts as $att)
                                            @php
                                                $attTypeLabel = $att->assessment?->type === 'pre_test' ? 'Pre-Test' : 'Post-Test';
                                            @endphp
                                            <a
                                                href="{{ route('e-learning-karyawan.learn.attempt-review', $att) }}"
                                                class="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-semibold border rounded-lg border-slate-200 bg-slate-50 text-slate-700 hover:bg-slate-100 hover:text-slate-900 transition"
                                            >
                                                <span>Lihat Jawaban Saya</span>
                                                <span class="text-slate-400">&bull;</span>
                                                <span class="tabular-nums">{{ $attTypeLabel }} #{{ $att->attempt_number }}</span>
                                            </a>
                                        @endforeach
                                    </div>
                                @endif
                            </div>

                            @if ($assignment->status === 'passed' && $assignment->certificate_code)
                                <div class="flex flex-wrap gap-2 shrink-0">
                                    <button
                                        type="button"
                                        @click="copyCode(@js($assignment->certificate_code))"
                                        class="el-btn el-btn-secondary min-h-[44px]"
                                        title="Salin kode verifikasi sertifikat"
                                    >
                                        Salin Kode
                                    </button>
                                    <a href="{{ route('e-learning-karyawan.certificates.download', $assignment) }}" class="el-btn el-btn-primary min-h-[44px]">
                                        Unduh Sertifikat PDF
                                    </a>
                                </div>
                            @endif
                        </div>
                    </article>
                @endforeach
            </div>

            <div class="pt-2">{{ $assignments->links() }}</div>
        @endif
    </main>
</x-app-layout>
