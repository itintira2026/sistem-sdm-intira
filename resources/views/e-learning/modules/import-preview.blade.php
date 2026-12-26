<x-app-layout>
    <x-slot name="visualTheme">elearning</x-slot>
    <x-slot name="pageClass">elearning-ui</x-slot>

    <x-slot name="header">
        <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
            <div>
                <p class="text-xs font-bold tracking-wider uppercase text-[#0B6B2E]">Impor Massal Bank Soal</p>
                <h1 class="mt-0.5 text-xl font-bold tracking-tight text-slate-900 sm:text-2xl">Impor Soal Excel (Preview &amp; Edit)</h1>
                <p class="mt-1 text-sm text-slate-600">
                    Modul: <strong>{{ $module->title }}</strong> (<span class="tabular-nums">v{{ $module->version_label }}</span>)
                </p>
            </div>
            <div class="flex flex-wrap gap-2 shrink-0">
                <a href="{{ route('e-learning-karyawan.modules.questions.template') }}" class="el-btn el-btn-secondary">Unduh Template</a>
                <a href="{{ route('e-learning-karyawan.modules.questions.index', $module) }}" class="el-btn el-btn-secondary">Kembali ke Bank Soal</a>
            </div>
        </div>
    </x-slot>

    <div class="px-4 py-6 mx-auto space-y-6 max-w-7xl sm:px-6">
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

        @if (!empty($previewState['header_errors']))
            <div class="p-4 text-sm border rounded-xl border-rose-200 bg-rose-50 text-rose-800" role="alert">
                <ul class="pl-5 space-y-1 list-disc">
                    @foreach ($previewState['header_errors'] as $err)
                        <li>{{ $err }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        {{-- Step 1: Upload Excel File --}}
        <section class="p-5 el-card sm:p-6">
            <h2 class="text-base font-bold text-slate-900">Langkah 1: Unggah File Excel / CSV</h2>
            <p class="mt-1 text-xs text-slate-600">File akan diproses terlebih dahulu ke layar Preview &amp; Edit interaktif sebelum disimpan ke database.</p>

            <form method="POST" action="{{ route('e-learning-karyawan.modules.questions.import-preview', $module) }}"
                enctype="multipart/form-data" class="flex flex-col gap-3 mt-4 sm:flex-row sm:items-center">
                @csrf
                <input type="file" name="excel_file" accept=".xlsx,.xls,.csv" required
                    class="flex-1 p-2.5 text-sm border border-dashed rounded-xl border-slate-300 bg-slate-50">
                <button type="submit" class="el-btn el-btn-primary shrink-0">
                    Proses ke Preview
                </button>
            </form>
        </section>

        {{-- Step 2: Interactive Preview & Inline Validation Screen --}}
        @if (!empty($previewState['rows']))
            <section class="p-5 space-y-4 el-card sm:p-6">
                <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                    <div>
                        <h2 class="text-base font-bold text-slate-900">Langkah 2: Preview &amp; Edit Interaktif</h2>
                        <p class="text-xs text-slate-600">Perbaiki baris yang bertanda merah langsung di bawah ini atau hapus centang untuk melewati baris.</p>
                    </div>
                    <div class="flex flex-wrap gap-2 text-xs font-semibold tabular-nums">
                        <span class="px-3 py-1.5 border rounded-lg border-slate-200 bg-slate-50 text-slate-700">
                            Total: {{ count($previewState['rows']) }}
                        </span>
                        <span class="px-3 py-1.5 border rounded-lg border-emerald-200 bg-emerald-50 text-[#0B6B2E]">
                            Valid: {{ $previewState['valid_count'] }}
                        </span>
                        <span class="px-3 py-1.5 border rounded-lg {{ $previewState['error_count'] > 0 ? 'border-rose-200 bg-rose-50 text-rose-700' : 'border-slate-200 bg-slate-50 text-slate-600' }}">
                            Error: {{ $previewState['error_count'] }}
                        </span>
                    </div>
                </div>

                <form method="POST" action="{{ route('e-learning-karyawan.modules.questions.import-confirm', $module) }}" class="space-y-4">
                    @csrf

                    <div class="space-y-3">
                        @foreach ($previewState['rows'] as $idx => $row)
                            @php
                                $hasErrors = !empty($row['errors']);
                                $borderClass = $hasErrors ? 'border-rose-300 bg-rose-50/40' : 'border-slate-200/90 bg-slate-50/40';
                            @endphp
                            <div class="p-4 border rounded-xl {{ $borderClass }}">
                                <input type="hidden" name="rows[{{ $idx }}][row_number]" value="{{ $row['row_number'] }}">

                                <div class="flex flex-wrap items-center justify-between gap-2 pb-3 mb-3 border-b border-slate-200/80">
                                    <label class="inline-flex items-center gap-2 text-sm font-bold text-slate-800 cursor-pointer">
                                        <input type="hidden" name="rows[{{ $idx }}][include]" value="0">
                                        <input type="checkbox" name="rows[{{ $idx }}][include]" value="1"
                                            @checked((bool) ($row['include'] ?? true))
                                            class="w-4 h-4 rounded text-[#0B6B2E] border-slate-300 focus:ring-[#0B6B2E]">
                                        <span class="tabular-nums">Baris #{{ $row['row_number'] }}</span>
                                    </label>
                                    @if ($hasErrors)
                                        <span class="px-2.5 py-1 text-xs font-semibold border rounded-lg border-rose-200 bg-rose-100 text-rose-800">
                                            Perlu Perbaikan
                                        </span>
                                    @else
                                        <span class="px-2.5 py-1 text-xs font-semibold border rounded-lg border-emerald-200 bg-emerald-50 text-[#0B6B2E]">
                                            Siap Disimpan
                                        </span>
                                    @endif
                                </div>

                                @if ($hasErrors)
                                    <ul class="p-3 mb-3 text-xs list-disc list-inside border rounded-lg border-rose-200 bg-rose-50 text-rose-800">
                                        @foreach ($row['errors'] as $err)
                                            <li>{{ $err }}</li>
                                        @endforeach
                                    </ul>
                                @endif

                                <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-6">
                                    <div>
                                        <label class="block mb-1 text-xs font-semibold text-slate-600">Tipe Tes</label>
                                        <select name="rows[{{ $idx }}][tipe_tes]" data-el-select2 data-no-search class="w-full el-select">
                                            <option value="post_test" @selected($row['tipe_tes'] === 'post_test')>post_test</option>
                                            <option value="pre_test" @selected($row['tipe_tes'] === 'pre_test')>pre_test</option>
                                        </select>
                                    </div>
                                    <div>
                                        <label class="block mb-1 text-xs font-semibold text-slate-600">Tipe Soal</label>
                                        <select name="rows[{{ $idx }}][tipe_soal]" data-el-select2 data-no-search class="w-full el-select">
                                            <option value="multiple_choice" @selected($row['tipe_soal'] === 'multiple_choice')>multiple_choice</option>
                                            <option value="essay" @selected($row['tipe_soal'] === 'essay')>essay</option>
                                            <option value="file_upload" @selected($row['tipe_soal'] === 'file_upload')>file_upload</option>
                                        </select>
                                    </div>
                                    <div>
                                        <label class="block mb-1 text-xs font-semibold text-slate-600">Poin</label>
                                        <input type="number" name="rows[{{ $idx }}][poin]" value="{{ $row['poin'] }}" min="1" class="w-full el-input tabular-nums">
                                    </div>
                                    <div class="sm:col-span-2 lg:col-span-3">
                                        <label class="block mb-1 text-xs font-semibold text-slate-600">Pertanyaan</label>
                                        <input type="text" name="rows[{{ $idx }}][pertanyaan]" value="{{ $row['pertanyaan'] }}" class="w-full el-input">
                                    </div>

                                    <div>
                                        <label class="block mb-1 text-xs font-semibold text-slate-600">Opsi A</label>
                                        <input type="text" name="rows[{{ $idx }}][opsi_a]" value="{{ $row['opsi_a'] }}" class="w-full el-input">
                                    </div>
                                    <div>
                                        <label class="block mb-1 text-xs font-semibold text-slate-600">Opsi B</label>
                                        <input type="text" name="rows[{{ $idx }}][opsi_b]" value="{{ $row['opsi_b'] }}" class="w-full el-input">
                                    </div>
                                    <div>
                                        <label class="block mb-1 text-xs font-semibold text-slate-600">Opsi C</label>
                                        <input type="text" name="rows[{{ $idx }}][opsi_c]" value="{{ $row['opsi_c'] }}" class="w-full el-input">
                                    </div>
                                    <div>
                                        <label class="block mb-1 text-xs font-semibold text-slate-600">Opsi D</label>
                                        <input type="text" name="rows[{{ $idx }}][opsi_d]" value="{{ $row['opsi_d'] }}" class="w-full el-input">
                                    </div>
                                    <div>
                                        <label class="block mb-1 text-xs font-semibold text-slate-600">Jawaban Benar</label>
                                        <select name="rows[{{ $idx }}][jawaban_benar]" data-el-select2 data-no-search class="w-full el-select">
                                            <option value="">-</option>
                                            @foreach (['A', 'B', 'C', 'D'] as $letter)
                                                <option value="{{ $letter }}" @selected($row['jawaban_benar'] === $letter)>{{ $letter }}</option>
                                            @endforeach
                                        </select>
                                    </div>
                                    <div>
                                        <label class="block mb-1 text-xs font-semibold text-slate-600">Panduan Penilaian</label>
                                        <input type="text" name="rows[{{ $idx }}][panduan_penilaian]" value="{{ $row['panduan_penilaian'] }}" class="w-full el-input">
                                    </div>
                                </div>
                            </div>
                        @endforeach
                    </div>

                    <div class="flex flex-wrap items-center justify-end gap-3 pt-4 border-t border-slate-200">
                        <button type="submit" class="w-full sm:w-auto el-btn el-btn-primary">
                            Konfirmasi &amp; Simpan ke Bank Soal
                        </button>
                    </div>
                </form>
            </section>
        @endif
    </div>
</x-app-layout>
