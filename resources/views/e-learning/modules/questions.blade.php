<x-app-layout>
    <x-slot name="visualTheme">elearning</x-slot>
    <x-slot name="pageClass">elearning-ui</x-slot>

    <x-slot name="header">
        <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
            <div>
                <p class="text-xs font-bold tracking-wider uppercase text-[#0B6B2E]">Bank Soal Modul</p>
                <div class="flex flex-wrap items-center gap-2 mt-0.5">
                    <h1 class="text-xl font-bold tracking-tight text-slate-900 sm:text-2xl">Kelola Soal: {{ $module->title }}</h1>
                    <span class="px-2.5 py-1 text-xs font-semibold border rounded-lg border-slate-200 bg-slate-50 text-slate-700 tabular-nums">
                        v{{ $module->version_label }}
                    </span>
                </div>
                <p class="mt-1 text-sm text-slate-600">
                    Atur sesi Pre-Test/Post-Test, tambah soal (Pilihan Ganda, Esai, Upload File), atau ekspor/impor Bank Soal.
                </p>
            </div>
            <div class="flex flex-wrap gap-2 shrink-0">
                <a href="{{ route('e-learning-karyawan.modules.edit', $module) }}" class="el-btn el-btn-secondary">Edit Modul</a>
                <a href="{{ route('e-learning-karyawan.modules.index') }}" class="el-btn el-btn-secondary">Daftar Modul</a>
            </div>
        </div>
    </x-slot>

    @php
        $preTestQuestions = $preTest?->activeQuestions ?? collect();
        $postTestQuestions = $postTest?->activeQuestions ?? collect();
        $preTestCount = $preTestQuestions->count();
        $postTestCount = $postTestQuestions->count();
        $postTestTotalPoints = (int) $postTestQuestions->sum('points');
        $postTestUniquePoints = $postTestQuestions->pluck('points')->unique()->values();
        $postTestEqualWeight = $postTestCount > 0 && $postTestUniquePoints->count() === 1;
        $initialTab = in_array($activeTab ?? null, ['pre_test', 'post_test'], true) ? $activeTab : 'post_test';
        $initialPassingGrade = (int) ($postTest?->passing_grade ?? 80);
    @endphp

    <div
        class="px-4 py-6 mx-auto space-y-6 max-w-7xl sm:px-6"
        x-data="{
            activeTab: @js($initialTab),
            kkmValue: @js($initialPassingGrade),
            postTestCount: @js($postTestCount),
            postTestTotalPoints: @js($postTestTotalPoints),
            postTestEqualWeight: @js($postTestEqualWeight),
            switchTab(tab) {
                this.activeTab = tab;
                const url = new URL(window.location.href);
                url.searchParams.set('tab', tab);
                window.history.replaceState({}, '', url.toString());
            },
            get requiredPoints() {
                const kkm = Math.max(0, Math.min(100, Number(this.kkmValue) || 0));
                return Math.ceil((this.postTestTotalPoints * kkm) / 100);
            },
            get kkmWarning() {
                const kkm = Math.max(0, Math.min(100, Number(this.kkmValue) || 0));
                if (this.postTestCount === 0 || this.postTestTotalPoints <= 0) {
                    return 'Belum ada poin soal aktif pada Post-Test. Peserta akan otomatis lulus (auto-pass) jika Post-Test aktif dengan 0 soal.';
                }
                if (this.postTestEqualWeight && this.postTestCount > 0) {
                    const neededCorrect = Math.ceil((this.postTestCount * kkm) / 100);
                    if (neededCorrect >= this.postTestCount && kkm < 100) {
                        return `Dengan ${this.postTestCount} soal berbobot sama dan KKM ${kkm}%, peserta wajib menjawab benar ${neededCorrect}/${this.postTestCount} (100%) untuk lulus.`;
                    }
                }
                return '';
            }
        }"
    >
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

        {{-- Toolbar Export / Import --}}
        <section class="flex flex-col gap-3 p-4 el-card sm:p-5 sm:flex-row sm:items-center sm:justify-between">
            <div>
                <h2 class="text-sm font-bold text-slate-900">Alat Excel &amp; PDF Bank Soal</h2>
                <p class="mt-0.5 text-xs text-slate-600">Unduh template, impor massal melalui layar Preview &amp; Edit interaktif, atau ekspor bank soal aktif.</p>
            </div>
            <div class="flex flex-wrap gap-2 shrink-0">
                <a href="{{ route('e-learning-karyawan.modules.questions.template') }}" class="el-btn el-btn-secondary">
                    Template Excel
                </a>
                <a href="{{ route('e-learning-karyawan.modules.questions.import', $module) }}" class="el-btn el-btn-primary">
                    Impor Excel (Preview)
                </a>
                <a href="{{ route('e-learning-karyawan.modules.questions.export-excel', $module) }}" class="el-btn el-btn-secondary">
                    Ekspor Excel
                </a>
                <a href="{{ route('e-learning-karyawan.modules.questions.export-pdf', $module) }}" class="el-btn el-btn-secondary">
                    Ekspor PDF
                </a>
            </div>
        </section>

        {{-- Calm Notice when Post-Test active with 0 questions --}}
        @if (($postTest?->is_active ?? false) && $postTestCount === 0)
            <div class="flex items-start gap-3 p-4 text-sm border rounded-xl border-amber-200 bg-amber-50/80 text-amber-900" role="status">
                <span class="px-2.5 py-0.5 text-xs font-bold border rounded-md border-amber-300 bg-amber-100 text-amber-800 shrink-0">Informasi Post-Test</span>
                <p>Post-Test berstatus <strong>Aktif</strong> namun saat ini memiliki <strong>0 soal</strong>. Peserta yang menyelesaikan materi modul ini akan langsung dinyatakan lulus (auto-pass) sampai minimal 1 soal Post-Test ditambahkan atau sesi Post-Test dinonaktifkan.</p>
            </div>
        @endif

        {{-- Tab Switcher: Pre-Test | Post-Test --}}
        <div class="inline-flex p-1 border rounded-xl border-slate-200 bg-slate-100/80" role="tablist" aria-label="Pilih sesi tes">
            <button
                type="button"
                role="tab"
                :aria-selected="activeTab === 'pre_test'"
                @click="switchTab('pre_test')"
                :class="activeTab === 'pre_test' ? 'bg-white text-[#0B6B2E] shadow-sm' : 'text-slate-600 hover:text-slate-900'"
                class="px-4 py-2 text-sm font-semibold rounded-lg transition tabular-nums"
            >
                Pre-Test ({{ $preTestCount }})
            </button>
            <button
                type="button"
                role="tab"
                :aria-selected="activeTab === 'post_test'"
                @click="switchTab('post_test')"
                :class="activeTab === 'post_test' ? 'bg-white text-[#0B6B2E] shadow-sm' : 'text-slate-600 hover:text-slate-900'"
                class="px-4 py-2 text-sm font-semibold rounded-lg transition tabular-nums"
            >
                Post-Test ({{ $postTestCount }})
            </button>
        </div>

        {{-- Assessment Settings (Pre-Test & Post-Test) --}}
        <div>
            {{-- Pre-Test Settings --}}
            <form x-show="activeTab === 'pre_test'" x-cloak method="POST" action="{{ route('e-learning-karyawan.modules.assessments.update', [$module, 'pre_test']) }}" class="p-5 space-y-4 el-card">
                @csrf
                @method('PUT')
                <div class="flex items-center justify-between gap-2">
                    <div>
                        <h2 class="text-base font-bold text-slate-900">Pengaturan Pre-Test (Baseline)</h2>
                        <p class="text-xs text-slate-500">Selalu 1x kesempatan tanpa batas lulus (KKM).</p>
                    </div>
                    <label class="inline-flex items-center gap-2 text-sm font-semibold text-slate-700">
                        <input type="checkbox" name="is_active" value="1" @checked($preTest?->is_active ?? false) class="w-4 h-4 rounded text-[#0B6B2E] border-slate-300 focus:ring-[#0B6B2E]">
                        Aktif
                    </label>
                </div>

                <div class="grid grid-cols-1 gap-3 sm:grid-cols-3">
                    <div>
                        <label class="block mb-1 text-xs font-semibold text-slate-600">Batas Waktu (Menit)</label>
                        <input type="number" name="time_limit_minutes" min="1" max="300" value="{{ $preTest?->time_limit_minutes ?? 10 }}" class="w-full el-input tabular-nums">
                    </div>
                    <label class="flex items-center gap-2 pt-5 text-sm text-slate-700">
                        <input type="checkbox" name="shuffle_questions" value="1" @checked($preTest?->shuffle_questions ?? true) class="w-4 h-4 rounded text-[#0B6B2E] border-slate-300 focus:ring-[#0B6B2E]">
                        Acak Soal
                    </label>
                    <label class="flex items-center gap-2 pt-5 text-sm text-slate-700">
                        <input type="checkbox" name="shuffle_options" value="1" @checked($preTest?->shuffle_options ?? true) class="w-4 h-4 rounded text-[#0B6B2E] border-slate-300 focus:ring-[#0B6B2E]">
                        Acak Opsi
                    </label>
                </div>

                <button type="submit" class="el-btn el-btn-secondary">Simpan Pengaturan Pre-Test</button>
            </form>

            {{-- Post-Test Settings --}}
            <form x-show="activeTab === 'post_test'" x-cloak method="POST" action="{{ route('e-learning-karyawan.modules.assessments.update', [$module, 'post_test']) }}" class="p-5 space-y-4 el-card">
                @csrf
                @method('PUT')
                <div class="flex items-center justify-between gap-2">
                    <div>
                        <h2 class="text-base font-bold text-slate-900">Pengaturan Post-Test (Kelulusan)</h2>
                        <p class="text-xs text-slate-500">Berlaku untuk attempt baru; nilai lama tidak dihitung ulang.</p>
                    </div>
                    <label class="inline-flex items-center gap-2 text-sm font-semibold text-slate-700">
                        <input type="checkbox" name="is_active" value="1" @checked($postTest?->is_active ?? true) class="w-4 h-4 rounded text-[#0B6B2E] border-slate-300 focus:ring-[#0B6B2E]">
                        Aktif
                    </label>
                </div>

                <div class="grid grid-cols-1 gap-3 sm:grid-cols-3">
                    <div>
                        <div class="flex items-center justify-between mb-1">
                            <label for="post_test_kkm" class="text-xs font-semibold text-slate-600">KKM (0-100)</label>
                            <button type="button" @click="kkmValue = 80" class="text-[11px] font-semibold text-[#0B6B2E] hover:underline">Set 80</button>
                        </div>
                        <input id="post_test_kkm" type="number" name="passing_grade" min="0" max="100" x-model.number="kkmValue" value="{{ $initialPassingGrade }}" class="w-full el-input tabular-nums">
                    </div>
                    <div>
                        <label class="block mb-1 text-xs font-semibold text-slate-600">Maks. Percobaan (0 = bebas)</label>
                        <input type="number" name="max_attempts" min="0" max="50" value="{{ $postTest?->max_attempts ?? 3 }}" class="w-full el-input tabular-nums">
                    </div>
                    <div>
                        <label class="block mb-1 text-xs font-semibold text-slate-600">Waktu (Menit)</label>
                        <input type="number" name="time_limit_minutes" min="1" max="300" value="{{ $postTest?->time_limit_minutes ?? 20 }}" class="w-full el-input tabular-nums">
                    </div>
                </div>

                {{-- Smart KKM Guidance (Non-blocking) --}}
                <div class="p-3 space-y-1.5 text-xs border rounded-xl border-slate-200 bg-slate-50/80 tabular-nums">
                    <p class="text-slate-700">
                        Total Poin Soal Aktif: <strong class="text-slate-900">{{ $postTestTotalPoints }} poin</strong> ({{ $postTestCount }} soal).
                        <template x-if="postTestTotalPoints > 0">
                            <span>
                                Dengan KKM <strong x-text="kkmValue"></strong>%, peserta wajib meraih minimal
                                <strong class="text-[#0B6B2E]" x-text="requiredPoints"></strong> dari
                                <strong>{{ $postTestTotalPoints }}</strong> poin.
                            </span>
                        </template>
                    </p>
                    <p x-show="kkmWarning !== ''" x-cloak class="px-2.5 py-1.5 font-medium border rounded-lg border-amber-200 bg-amber-50 text-amber-900" x-text="kkmWarning"></p>
                </div>

                <div class="flex flex-wrap items-center gap-4">
                    <label class="flex items-center gap-2 text-sm text-slate-700">
                        <input type="checkbox" name="shuffle_questions" value="1" @checked($postTest?->shuffle_questions ?? true) class="w-4 h-4 rounded text-[#0B6B2E] border-slate-300 focus:ring-[#0B6B2E]">
                        Acak Soal
                    </label>
                    <label class="flex items-center gap-2 text-sm text-slate-700">
                        <input type="checkbox" name="shuffle_options" value="1" @checked($postTest?->shuffle_options ?? true) class="w-4 h-4 rounded text-[#0B6B2E] border-slate-300 focus:ring-[#0B6B2E]">
                        Acak Opsi
                    </label>
                </div>

                <button type="submit" class="el-btn el-btn-secondary">Simpan Pengaturan Post-Test</button>
            </form>
        </div>

        {{-- Add New Question Form --}}
        <section class="p-5 el-card sm:p-6" x-data="{ qType: '{{ old('question_type', 'multiple_choice') }}' }">
            <h2 class="text-base font-bold text-slate-900">Tambah Soal Baru</h2>
            <form method="POST" action="{{ route('e-learning-karyawan.modules.questions.store', $module) }}" class="mt-4 space-y-4">
                @csrf

                <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
                    <div>
                        <label class="block mb-1 text-sm font-semibold text-slate-700">Sesi Tes</label>
                        <select name="assessment_type" data-el-select2 data-no-search class="w-full el-select">
                            <option value="post_test" @selected(old('assessment_type', 'post_test') === 'post_test')>Post-Test</option>
                            <option value="pre_test" @selected(old('assessment_type') === 'pre_test')>Pre-Test</option>
                        </select>
                    </div>
                    <div>
                        <label class="block mb-1 text-sm font-semibold text-slate-700">Tipe Soal</label>
                        <select name="question_type" x-model="qType" data-el-select2 data-no-search class="w-full el-select">
                            <option value="multiple_choice">Pilihan Ganda</option>
                            <option value="essay">Esai</option>
                            <option value="file_upload">Upload File</option>
                        </select>
                    </div>
                    <div>
                        <label class="block mb-1 text-sm font-semibold text-slate-700">Bobot Poin</label>
                        <input type="number" name="points" min="1" max="1000" required value="{{ old('points', 10) }}" class="w-full el-input tabular-nums">
                    </div>
                </div>

                <div>
                    <label class="block mb-1 text-sm font-semibold text-slate-700">Pertanyaan <span class="text-rose-600">*</span></label>
                    <textarea name="question_text" rows="3" required class="w-full el-textarea" placeholder="Tulis pertanyaan dengan jelas...">{{ old('question_text') }}</textarea>
                </div>

                {{-- MCQ Options --}}
                <div x-show="qType === 'multiple_choice'" x-cloak class="p-4 space-y-3 border rounded-xl border-slate-200 bg-slate-50/70">
                    <p class="text-xs font-semibold uppercase text-slate-600">Pilihan Jawaban (Pilih tepat 1 jawaban benar)</p>
                    @foreach (['A', 'B', 'C', 'D'] as $idx => $letter)
                        <div class="flex flex-col gap-2 sm:flex-row sm:items-center">
                            <label class="inline-flex items-center gap-2 shrink-0 min-h-[44px] px-3 rounded-xl bg-white border border-slate-200 cursor-pointer has-[:checked]:border-[#0B6B2E] has-[:checked]:bg-emerald-50">
                                <input type="radio" name="correct_option" value="{{ $idx }}" @checked((string) old('correct_option', '0') === (string) $idx) class="accent-[#0B6B2E]">
                                <span class="text-sm font-semibold text-slate-800">Benar ({{ $letter }})</span>
                            </label>
                            <input type="text" name="options[{{ $idx }}][option_text]" value="{{ old("options.$idx.option_text") }}"
                                placeholder="Isi teks opsi {{ $letter }}..." class="flex-1 el-input">
                        </div>
                    @endforeach
                </div>

                {{-- Essay / File Grading Guide --}}
                <div x-show="qType !== 'multiple_choice'" x-cloak>
                    <label class="block mb-1 text-sm font-semibold text-slate-700">Panduan Penilaian / Rubrik</label>
                    <textarea name="grading_guide" rows="2" class="w-full el-textarea" placeholder="Kriteria penilaian untuk korektor...">{{ old('grading_guide') }}</textarea>
                </div>

                <button type="submit" class="el-btn el-btn-primary">+ Tambah Soal</button>
            </form>
        </section>

        {{-- Existing Questions Lists --}}
        @foreach ([['key' => 'pre_test', 'label' => 'Daftar Soal Pre-Test', 'assessment' => $preTest], ['key' => 'post_test', 'label' => 'Daftar Soal Post-Test', 'assessment' => $postTest]] as $section)
            <section x-show="activeTab === '{{ $section['key'] }}'" x-cloak class="p-5 space-y-4 el-card sm:p-6">
                <div class="flex items-center justify-between">
                    <h2 class="text-base font-bold text-slate-900">{{ $section['label'] }}</h2>
                    <span class="px-2.5 py-1 text-xs font-semibold border rounded-lg border-slate-200 bg-slate-50 text-slate-700 tabular-nums">
                        {{ $section['assessment']?->activeQuestions?->count() ?? 0 }} Soal Aktif
                    </span>
                </div>

                @if (!$section['assessment'] || $section['assessment']->activeQuestions->isEmpty())
                    <p class="text-sm text-slate-500">Belum ada soal aktif pada sesi ini.</p>
                @else
                    <div class="space-y-3">
                        @foreach ($section['assessment']->activeQuestions as $idx => $question)
                            @php
                                $hasAnswers = $question->attempt_answers_count > 0;
                                $letters = ['A', 'B', 'C', 'D'];
                            @endphp
                            <div class="p-4 border rounded-xl border-slate-200/90 bg-slate-50/50"
                                x-data="{ editing: false, editType: '{{ $question->question_type }}' }">
                                <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
                                    <div class="space-y-1.5">
                                        <div class="flex flex-wrap items-center gap-2">
                                            <span class="px-2 py-0.5 text-xs font-semibold border rounded-md border-slate-200 bg-white text-slate-700">
                                                {{ strtoupper(str_replace('_', ' ', $question->question_type)) }}
                                            </span>
                                            <span class="px-2 py-0.5 text-xs font-semibold rounded-md bg-teal-50 text-[#0D9488] tabular-nums">
                                                {{ $question->points }} Poin
                                            </span>
                                            @if ($hasAnswers)
                                                <span class="px-2 py-0.5 text-xs font-semibold border rounded-md border-amber-200 bg-amber-50 text-amber-800 tabular-nums">
                                                    Sudah Dijawab ({{ $question->attempt_answers_count }}) &bull; Clone-on-Edit
                                                </span>
                                            @endif
                                        </div>
                                        <p class="text-sm font-semibold text-slate-900">{{ $idx + 1 }}. {{ $question->question_text }}</p>
                                    </div>

                                    <div class="flex flex-wrap gap-2 shrink-0">
                                        <button type="button" @click="editing = !editing" class="el-btn el-btn-secondary">
                                            <span x-text="editing ? 'Tutup Edit' : 'Edit'">Edit</span>
                                        </button>
                                        <form method="POST" action="{{ route('e-learning-karyawan.modules.questions.destroy', [$module, $question]) }}"
                                            data-el-confirm="Nonaktifkan soal ini? Riwayat jawaban peserta yang sudah ada tetap aman."
                                            data-el-confirm-title="Nonaktifkan Soal"
                                            data-el-confirm-btn="Ya, Nonaktifkan"
                                            data-el-confirm-variant="danger">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="px-3.5 py-2 text-xs font-semibold border rounded-xl border-rose-200 bg-rose-50 text-rose-700 hover:bg-rose-100 min-h-[44px]">
                                                Nonaktifkan
                                            </button>
                                        </form>
                                    </div>
                                </div>

                                @if ($question->question_type === 'multiple_choice')
                                    <ul class="mt-3 space-y-1.5 text-sm text-slate-700">
                                        @foreach ($question->options as $oIdx => $opt)
                                            <li class="flex items-center gap-2 {{ $opt->is_correct ? 'font-semibold text-[#0B6B2E]' : '' }}">
                                                <span class="font-semibold">{{ $letters[$oIdx] ?? ($oIdx + 1) }}.</span>
                                                <span>{{ $opt->option_text }}</span>
                                                @if ($opt->is_correct)
                                                    <span class="px-2 py-0.5 text-xs font-semibold border rounded-md border-emerald-200 bg-emerald-50 text-[#0B6B2E]">Benar</span>
                                                @endif
                                            </li>
                                        @endforeach
                                    </ul>
                                @elseif ($question->grading_guide)
                                    <p class="p-3 mt-3 text-xs bg-white border rounded-xl border-slate-200 text-slate-700">
                                        <strong>Rubrik:</strong> {{ $question->grading_guide }}
                                    </p>
                                @endif

                                {{-- Inline Edit Panel --}}
                                <form x-show="editing" x-cloak method="POST"
                                    action="{{ route('e-learning-karyawan.modules.questions.update', [$module, $question]) }}"
                                    class="p-4 mt-4 space-y-3 bg-white border rounded-xl border-slate-200">
                                    @csrf
                                    @method('PUT')

                                    @if ($hasAnswers)
                                        <p class="p-3 text-xs border rounded-lg border-amber-200 bg-amber-50 text-amber-900">
                                            Soal ini sudah memiliki jawaban peserta. Menyimpan perubahan akan membuat soal aktif baru dan menonaktifkan versi lama.
                                        </p>
                                    @endif

                                    <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                                        <div>
                                            <label class="block mb-1 text-xs font-semibold text-slate-600">Tipe Soal</label>
                                            <select name="question_type" x-model="editType" class="w-full el-select">
                                                <option value="multiple_choice">Pilihan Ganda</option>
                                                <option value="essay">Esai</option>
                                                <option value="file_upload">Upload File</option>
                                            </select>
                                        </div>
                                        <div>
                                            <label class="block mb-1 text-xs font-semibold text-slate-600">Poin</label>
                                            <input type="number" name="points" min="1" max="1000" value="{{ $question->points }}" class="w-full el-input tabular-nums">
                                        </div>
                                    </div>

                                    <div>
                                        <label class="block mb-1 text-xs font-semibold text-slate-600">Pertanyaan</label>
                                        <textarea name="question_text" rows="2" required class="w-full el-textarea">{{ $question->question_text }}</textarea>
                                    </div>

                                    <div x-show="editType === 'multiple_choice'" class="space-y-2">
                                        @php
                                            $existingOptions = $question->options->values();
                                            $correctIdx = $existingOptions->search(fn ($o) => (bool) $o->is_correct);
                                        @endphp
                                        @foreach ([0, 1, 2, 3] as $oIdx)
                                            <div class="flex flex-col gap-2 sm:flex-row sm:items-center">
                                                <label class="inline-flex items-center gap-2 shrink-0 min-h-[44px] px-3 rounded-xl bg-slate-50 border border-slate-200 cursor-pointer has-[:checked]:border-[#0B6B2E] has-[:checked]:bg-emerald-50">
                                                    <input type="radio" name="correct_option" value="{{ $oIdx }}" @checked($correctIdx === $oIdx) class="accent-[#0B6B2E]">
                                                    <span class="text-xs font-semibold">{{ $letters[$oIdx] }} Benar</span>
                                                </label>
                                                <input type="text" name="options[{{ $oIdx }}][option_text]"
                                                    value="{{ $existingOptions->get($oIdx)?->option_text ?? '' }}"
                                                    placeholder="Opsi {{ $letters[$oIdx] }}" class="flex-1 el-input">
                                            </div>
                                        @endforeach
                                    </div>

                                    <div x-show="editType !== 'multiple_choice'">
                                        <label class="block mb-1 text-xs font-semibold text-slate-600">Panduan Penilaian</label>
                                        <textarea name="grading_guide" rows="2" class="w-full el-textarea">{{ $question->grading_guide }}</textarea>
                                    </div>

                                    <button type="submit" class="el-btn el-btn-primary">
                                        {{ $hasAnswers ? 'Simpan sebagai Versi Baru' : 'Simpan Perubahan' }}
                                    </button>
                                </form>
                            </div>
                        @endforeach
                    </div>
                @endif
            </section>
        @endforeach
    </div>
</x-app-layout>
