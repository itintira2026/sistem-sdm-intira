<x-app-layout>
    <x-slot name="visualTheme">elearning</x-slot>
    <x-slot name="pageClass">elearning-ui</x-slot>
    <x-slot name="header">
        <div class="flex flex-col gap-3 w-full max-w-7xl px-4 mx-auto sm:flex-row sm:items-center sm:justify-between sm:px-6">
            <div>
                <p class="text-xs font-bold tracking-wider uppercase text-[#0D9488]">Evaluasi Manual</p>
                <h1 class="mt-0.5 text-xl font-bold tracking-tight text-slate-900 sm:text-2xl">Antrean Koreksi Esai &amp; Berkas</h1>
                <p class="mt-1 text-sm text-slate-600">Tinjau jawaban peserta dan rubrik sebelum menetapkan nilai akhir.</p>
            </div>
            <a href="{{ route('e-learning-karyawan.assignments.index') }}" class="el-btn el-btn-secondary shrink-0">
                Kembali ke Penugasan
            </a>
        </div>
    </x-slot>

    <main class="px-4 py-6 mx-auto space-y-5 max-w-7xl sm:px-6">
        @include('e-learning.components.ui-shell')

        @if (session('success'))
            <div role="status" class="p-4 text-sm font-medium border rounded-xl border-emerald-200 bg-emerald-50 text-[#0B6B2E]">
                {{ session('success') }}
            </div>
        @endif

        @if ($attempts->isEmpty())
            <section class="p-10 text-center el-card">
                <h2 class="text-base font-bold text-slate-900">Antrean kosong</h2>
                <p class="mt-1 text-sm text-slate-600">Tidak ada jawaban esai atau berkas yang menunggu penilaian.</p>
            </section>
        @else
            <div class="grid grid-cols-1 gap-4 md:grid-cols-2 xl:grid-cols-3">
                @foreach ($attempts as $attempt)
                    <article class="flex flex-col justify-between p-5 space-y-4 el-card el-hover-lift border-l-4 border-l-amber-500">
                        <div class="space-y-3">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                @include('e-learning.components.status-badge', ['status' => 'waiting_review', 'label' => 'Menunggu Penilaian'])
                                <span class="text-xs font-medium text-slate-500 tabular-nums">
                                    {{ $attempt->submitted_at?->format('d/m/Y H:i') ?? $attempt->created_at->format('d/m/Y H:i') }}
                                </span>
                            </div>

                            <div>
                                <h2 class="text-base font-bold text-slate-900">{{ $attempt->assignment->participant_name_snapshot }}</h2>
                                <p class="text-xs font-medium text-slate-500">
                                    {{ strtoupper(str_replace('_', ' ', $attempt->assignment->participant_role_snapshot)) }} &bull;
                                    {{ $attempt->assignment->participant_branch_snapshot ?: 'Head Office' }}
                                </p>
                            </div>

                            <div class="p-3 border rounded-xl border-slate-200/80 bg-slate-50/70">
                                <p class="text-sm font-semibold text-slate-900">{{ $attempt->assessment->module->title }}</p>
                                <dl class="grid grid-cols-2 gap-2 pt-2 mt-2 text-xs border-t border-slate-200/70 tabular-nums">
                                    <div>
                                        <dt class="text-slate-500">Total Jawaban</dt>
                                        <dd class="font-semibold text-slate-800">{{ $attempt->answers_count ?? $attempt->answers->count() }} item</dd>
                                    </div>
                                    <div>
                                        <dt class="text-slate-500">Skor PG Otomatis</dt>
                                        <dd class="font-semibold text-slate-800">{{ $attempt->pg_score !== null ? number_format($attempt->pg_score, 1).'%' : '—' }}</dd>
                                    </div>
                                </dl>
                            </div>
                        </div>

                        <a class="w-full el-btn el-btn-primary" href="{{ route('e-learning-karyawan.grading.show', $attempt) }}">
                            Buka Lembar Penilaian
                        </a>
                    </article>
                @endforeach
            </div>
        @endif
    </main>
</x-app-layout>
