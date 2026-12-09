<x-app-layout>
    <x-slot name="visualTheme">elearning</x-slot>
    <x-slot name="pageClass">elearning-ui</x-slot>

    @php
        $initialScores = [];
        foreach ($answers as $ans) {
            $val = old("grades.{$ans->id}.score", $ans->earned_points);
            $initialScores[$ans->id] = $val !== null && $val !== '' ? (float) $val : 0;
        }
        $alreadyGradedCount = $answers->whereNotNull('earned_points')->count();
    @endphp

    <x-slot name="header">
        <div class="flex flex-col gap-3 w-full max-w-7xl px-4 mx-auto sm:flex-row sm:items-center sm:justify-between sm:px-6">
            <div>
                <a href="{{ route('e-learning-karyawan.grading.index') }}" class="text-xs font-bold tracking-wide uppercase text-[#0B6B2E] hover:underline">
                    &larr; Kembali ke Antrean Koreksi
                </a>
                <h1 class="mt-1 text-xl font-bold tracking-tight text-slate-900 sm:text-2xl">Lembar Penilaian Esai &amp; Berkas</h1>
                <p class="mt-1 text-sm text-slate-600">
                    {{ $attempt->assignment->participant_name_snapshot }} &bull;
                    {{ $attempt->assessment->module->title }}
                </p>
            </div>
            <div class="flex items-center gap-2 shrink-0">
                @include('e-learning.components.status-badge', ['status' => 'waiting_review', 'label' => 'Menunggu Koreksi'])
            </div>
        </div>
    </x-slot>

    <main
        class="px-4 py-6 mx-auto space-y-5 max-w-7xl sm:px-6"
        x-data="{
            scores: @js($initialScores),
            pgEarned: {{ json_encode((float) $pgEarnedPoints) }},
            maxPg: {{ json_encode((float) $maxPgPoints) }},
            maxNonPg: {{ json_encode((float) $maxNonPgPoints) }},
            maxTotal: {{ json_encode((float) $maxPoints) }},
            passingGrade: {{ json_encode((float) $passingGrade) }},
            essayEarned() {
                return Object.values(this.scores).reduce((sum, v) => sum + (Number(v) || 0), 0);
            },
            essayPct() {
                return this.maxNonPg > 0 ? (this.essayEarned() / this.maxNonPg) * 100 : 0;
            },
            projectedFinal() {
                return this.maxTotal > 0 ? ((this.pgEarned + this.essayEarned()) / this.maxTotal) * 100 : 0;
            }
        }"
    >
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

        {{-- Live Score Summary Strip --}}
        <section class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-4">
            <article class="p-4 el-card">
                <p class="text-xs font-semibold tracking-wide uppercase text-slate-500">Skor PG Otomatis</p>
                <p class="mt-1 text-2xl font-bold text-slate-900 tabular-nums">
                    {{ $maxPgPoints > 0 && $attempt->pg_score !== null ? number_format($attempt->pg_score, 1).'%' : '—' }}
                </p>
                <p class="mt-0.5 text-xs text-slate-500 tabular-nums">
                    {{ number_format($pgEarnedPoints, 1) }} / {{ number_format($maxPgPoints, 1) }} poin PG
                </p>
            </article>

            <article class="p-4 el-card">
                <p class="text-xs font-semibold tracking-wide uppercase text-slate-500">Skor Esai / File (Input)</p>
                <p class="mt-1 text-2xl font-bold text-[#0D9488] tabular-nums" x-text="essayPct().toFixed(1) + '%'"></p>
                <p class="mt-0.5 text-xs text-slate-500 tabular-nums">
                    <span x-text="essayEarned().toFixed(1)"></span> / {{ number_format($maxNonPgPoints, 1) }} poin manual
                </p>
            </article>

            <article class="p-4 el-card">
                <p class="text-xs font-semibold tracking-wide uppercase text-slate-500">Proyeksi Nilai Akhir</p>
                <p
                    class="mt-1 text-2xl font-bold tabular-nums"
                    :class="projectedFinal() >= passingGrade ? 'text-[#0B6B2E]' : 'text-amber-700'"
                    x-text="projectedFinal().toFixed(1) + '%'"
                ></p>
                <p class="mt-0.5 text-xs text-slate-500 tabular-nums">
                    KKM kelulusan: {{ number_format($passingGrade, 0) }}%
                </p>
            </article>

            <article class="p-4 el-card">
                <p class="text-xs font-semibold tracking-wide uppercase text-slate-500">Status Proyeksi</p>
                <p
                    class="mt-1 text-lg font-bold"
                    :class="projectedFinal() >= passingGrade ? 'text-[#0B6B2E]' : 'text-amber-700'"
                    x-text="projectedFinal() >= passingGrade ? 'Lulus Evaluasi' : 'Belum Memenuhi KKM'"
                ></p>
                <p class="mt-0.5 text-xs text-slate-500 tabular-nums">
                    {{ $answers->count() }} jawaban esai/file ({{ $alreadyGradedCount }} sudah dinilai)
                </p>
            </article>
        </section>

        @if ($answers->isEmpty())
            <section class="p-6 el-card">
                <p class="text-sm text-slate-600">Tidak ada jawaban esai atau berkas untuk dinilai.</p>
            </section>
        @else
            <form method="POST" action="{{ route('e-learning-karyawan.grading.grade', $attempt) }}" class="space-y-5">
                @csrf
                @foreach ($answers as $index => $answer)
                    @php
                        $isFile = $answer->question->question_type === 'file_upload';
                        $ext = $answer->file_path ? strtolower(pathinfo($answer->file_path, PATHINFO_EXTENSION)) : '';
                        $fileSizeLabel = ($answer->file_path && \Illuminate\Support\Facades\Storage::disk('local')->exists($answer->file_path))
                            ? number_format(\Illuminate\Support\Facades\Storage::disk('local')->size($answer->file_path) / 1024, 1).' KB'
                            : null;
                    @endphp
                    <article class="overflow-hidden el-card">
                        <div class="grid grid-cols-1 lg:grid-cols-12">
                            {{-- Left Column: Prompt & Grading Rubric --}}
                            <section class="p-5 space-y-4 border-b lg:col-span-5 border-slate-200/80 lg:border-b-0 lg:border-r bg-slate-50/40 sm:p-6">
                                <div class="flex items-center justify-between gap-3">
                                    <span class="px-2.5 py-1 text-xs font-bold tracking-wide uppercase border rounded-lg border-slate-200 bg-white text-slate-700">
                                        Soal #{{ $index + 1 }} &bull; {{ $isFile ? 'Upload File' : 'Esai' }}
                                    </span>
                                    <span class="px-2.5 py-1 text-xs font-semibold rounded-lg bg-emerald-50 text-[#0B6B2E] tabular-nums">
                                        Maks. {{ $answer->question->points }} poin
                                    </span>
                                </div>

                                <div>
                                    <h2 class="text-xs font-bold tracking-wide uppercase text-slate-500">Pertanyaan</h2>
                                    <p class="mt-2 text-sm leading-6 whitespace-pre-line text-slate-900">{{ $answer->question->question_text }}</p>
                                </div>

                                <div class="p-4 border rounded-xl border-amber-200/80 bg-amber-50/60">
                                    <h3 class="text-xs font-bold tracking-wide uppercase text-amber-900">Rubrik Penilaian</h3>
                                    <p class="mt-2 text-sm leading-6 whitespace-pre-line text-amber-950">
                                        {{ $answer->question->grading_guide ?: 'Tidak ada rubrik tambahan.' }}
                                    </p>
                                </div>
                            </section>

                            {{-- Right Column: Learner Submission & Score Form --}}
                            <section class="p-5 space-y-4 lg:col-span-7 sm:p-6">
                                <div>
                                    <h2 class="text-xs font-bold tracking-wide uppercase text-slate-500">Jawaban Peserta</h2>
                                    @if (!$isFile)
                                        <div class="p-4 mt-2 text-sm leading-6 break-words whitespace-pre-wrap border rounded-xl min-h-32 border-slate-200 bg-slate-50 text-slate-800">
                                            {{ $answer->essay_answer ?: '— (Tidak ada teks jawaban)' }}
                                        </div>
                                    @elseif ($answer->file_path)
                                        <div class="flex flex-col gap-3 p-4 mt-2 border rounded-xl sm:flex-row sm:items-center sm:justify-between border-slate-200 bg-slate-50">
                                            <div class="min-w-0">
                                                <p class="text-sm font-semibold truncate text-slate-900">{{ basename($answer->file_path) }}</p>
                                                <p class="mt-0.5 text-xs text-slate-500 uppercase tabular-nums">
                                                    {{ $ext ?: 'Berkas' }} @if ($fileSizeLabel) &bull; {{ $fileSizeLabel }} @endif
                                                </p>
                                            </div>
                                            <a class="el-btn el-btn-secondary shrink-0" href="{{ route('e-learning-karyawan.grading.answer-file', $answer) }}">
                                                Unduh Berkas Privat
                                            </a>
                                        </div>
                                    @else
                                        <p class="p-4 mt-2 text-sm border rounded-xl border-rose-200 bg-rose-50 text-rose-800">Berkas jawaban tidak ditemukan.</p>
                                    @endif
                                </div>

                                @if ($answer->earned_points !== null)
                                    <div class="p-4 text-sm border rounded-xl border-emerald-200 bg-emerald-50 text-[#0B6B2E]">
                                        <strong>Sudah dinilai:</strong>
                                        <span class="tabular-nums">{{ number_format($answer->earned_points, 2) }} / {{ $answer->question->points }} poin</span>
                                        @if ($answer->grader_note)
                                            <p class="mt-2 text-slate-700">{{ $answer->grader_note }}</p>
                                        @endif
                                    </div>
                                @else
                                    <div class="grid grid-cols-1 gap-4 pt-3 border-t sm:grid-cols-[minmax(0,170px)_1fr] border-slate-100">
                                        <label class="block text-sm font-semibold text-slate-700">
                                            Nilai (0–{{ $answer->question->points }}) <span class="text-rose-600">*</span>
                                            <input
                                                required
                                                type="number"
                                                name="grades[{{ $answer->id }}][score]"
                                                min="0"
                                                max="{{ $answer->question->points }}"
                                                step="0.01"
                                                x-model.number="scores[{{ $answer->id }}]"
                                                value="{{ old("grades.{$answer->id}.score") }}"
                                                class="w-full mt-1.5 el-input tabular-nums"
                                            >
                                        </label>
                                        <label class="block text-sm font-semibold text-slate-700">
                                            Catatan untuk Peserta <span class="font-normal text-slate-500">(opsional)</span>
                                            <textarea
                                                name="grades[{{ $answer->id }}][note]"
                                                rows="2"
                                                placeholder="Berikan umpan balik singkat untuk peserta..."
                                                class="w-full mt-1.5 el-textarea"
                                            >{{ old("grades.{$answer->id}.note") }}</textarea>
                                        </label>
                                    </div>
                                @endif
                            </section>
                        </div>
                    </article>
                @endforeach

                @if ($answers->contains(fn ($answer) => $answer->earned_points === null))
                    <div class="sticky bottom-3 z-20 flex flex-col gap-3 p-4 border shadow-md rounded-2xl border-slate-200/90 bg-white/95 backdrop-blur sm:flex-row sm:items-center sm:justify-between">
                        <p class="text-sm text-slate-600 tabular-nums">
                            Proyeksi Nilai Akhir: <strong class="text-slate-900" x-text="projectedFinal().toFixed(1) + '%'"></strong>
                            (<span x-text="projectedFinal() >= passingGrade ? 'Lulus' : 'Remedial / Gagal'"></span>).
                        </p>
                        <button type="submit" class="w-full sm:w-auto el-btn el-btn-primary">Simpan Semua Penilaian</button>
                    </div>
                @else
                    <div class="p-4 text-sm font-medium border rounded-xl border-emerald-200 bg-emerald-50 text-[#0B6B2E]">
                        Semua jawaban pada attempt ini telah dinilai.
                    </div>
                @endif
            </form>
        @endif
    </main>
</x-app-layout>
