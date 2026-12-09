<?php

namespace App\Services\ELearning;

use App\Imports\ELearning\QuestionBankImport;
use App\Models\ELearning\ELearningAssessment;
use App\Models\ELearning\ELearningModule;
use App\Models\ELearning\ELearningQuestion;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Maatwebsite\Excel\Facades\Excel;

class QuestionImportPreviewService
{
    public function __construct(
        private readonly QuestionBankService $questionBank
    ) {}

    /**
     * @return array{header_errors: array<int, string>, rows: array<int, array<string, mixed>>, valid_count: int, error_count: int}
     */
    public function parseUploadedFile(UploadedFile $file): array
    {
        $import = new QuestionBankImport();
        Excel::import($import, $file);

        $rawRows = $import->rows;
        if ($rawRows->isEmpty()) {
            return [
                'header_errors' => ['File Excel kosong atau tidak memiliki baris data.'],
                'rows' => [],
                'valid_count' => 0,
                'error_count' => 0,
            ];
        }

        $firstKeys = collect($rawRows->first()->keys())
            ->map(fn ($k) => trim((string) $k))
            ->filter()
            ->values();

        $missingHeaders = array_values(array_diff(['tipe_tes', 'tipe_soal', 'pertanyaan'], $firstKeys->all()));
        if ($missingHeaders !== []) {
            return [
                'header_errors' => ['Kolom wajib tidak ditemukan: '.implode(', ', $missingHeaders).'. Gunakan template resmi Bank Soal.'],
                'rows' => [],
                'valid_count' => 0,
                'error_count' => 0,
            ];
        }

        $mapped = $rawRows->values()->map(function ($row, int $idx): array {
            return [
                'row_number' => $idx + 2,
                'include' => true,
                'tipe_tes' => strtolower(trim((string) ($row->get('tipe_tes') ?? 'post_test'))),
                'tipe_soal' => strtolower(trim((string) ($row->get('tipe_soal') ?? 'multiple_choice'))),
                'pertanyaan' => trim((string) ($row->get('pertanyaan') ?? '')),
                'poin' => trim((string) ($row->get('poin') ?? '10')),
                'opsi_a' => trim((string) ($row->get('opsi_a') ?? '')),
                'opsi_b' => trim((string) ($row->get('opsi_b') ?? '')),
                'opsi_c' => trim((string) ($row->get('opsi_c') ?? '')),
                'opsi_d' => trim((string) ($row->get('opsi_d') ?? '')),
                'jawaban_benar' => strtoupper(trim((string) ($row->get('jawaban_benar') ?? ''))),
                'panduan_penilaian' => trim((string) ($row->get('panduan_penilaian') ?? '')),
            ];
        })->all();

        return $this->validateRows($mapped);
    }

    /**
     * @param  array<int, array<string, mixed>>  $rows
     * @return array{header_errors: array<int, string>, rows: array<int, array<string, mixed>>, valid_count: int, error_count: int}
     */
    public function validateRows(array $rows): array
    {
        $validated = [];
        $validCount = 0;
        $errorCount = 0;

        foreach (array_values($rows) as $idx => $row) {
            $include = filter_var($row['include'] ?? true, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
            $include = $include ?? true;

            $normalized = [
                'row_number' => (int) ($row['row_number'] ?? ($idx + 2)),
                'include' => $include,
                'tipe_tes' => strtolower(trim((string) ($row['tipe_tes'] ?? ''))),
                'tipe_soal' => strtolower(trim((string) ($row['tipe_soal'] ?? ''))),
                'pertanyaan' => trim((string) ($row['pertanyaan'] ?? '')),
                'poin' => trim((string) ($row['poin'] ?? '')),
                'opsi_a' => trim((string) ($row['opsi_a'] ?? '')),
                'opsi_b' => trim((string) ($row['opsi_b'] ?? '')),
                'opsi_c' => trim((string) ($row['opsi_c'] ?? '')),
                'opsi_d' => trim((string) ($row['opsi_d'] ?? '')),
                'jawaban_benar' => strtoupper(trim((string) ($row['jawaban_benar'] ?? ''))),
                'panduan_penilaian' => trim((string) ($row['panduan_penilaian'] ?? '')),
                'errors' => [],
            ];

            if (! $include) {
                $validated[] = $normalized;
                continue;
            }

            $errors = [];

            if (! in_array($normalized['tipe_tes'], ELearningAssessment::TYPES, true)) {
                $errors[] = 'Tipe tes harus pre_test atau post_test.';
            }

            if (! in_array($normalized['tipe_soal'], ELearningQuestion::TYPES, true)) {
                $errors[] = 'Tipe soal harus multiple_choice, essay, atau file_upload.';
            }

            if ($normalized['pertanyaan'] === '') {
                $errors[] = 'Pertanyaan tidak boleh kosong.';
            }

            $pointsVal = $normalized['poin'] === '' ? '10' : $normalized['poin'];
            if (! is_numeric($pointsVal) || (int) $pointsVal < 1) {
                $errors[] = 'Poin harus berupa angka minimal 1.';
            } else {
                $normalized['poin'] = (string) (int) $pointsVal;
            }

            if ($normalized['tipe_soal'] === 'multiple_choice') {
                $optionMap = [
                    'A' => $normalized['opsi_a'],
                    'B' => $normalized['opsi_b'],
                    'C' => $normalized['opsi_c'],
                    'D' => $normalized['opsi_d'],
                ];

                $filledOptions = array_filter($optionMap, fn (string $val): bool => $val !== '');
                if (count($filledOptions) < 2) {
                    $errors[] = 'Pilihan ganda minimal harus memiliki 2 opsi terisi (Opsi A-D).';
                }

                if (! in_array($normalized['jawaban_benar'], ['A', 'B', 'C', 'D'], true)) {
                    $errors[] = 'Jawaban benar pilihan ganda harus A, B, C, atau D.';
                } elseif (($optionMap[$normalized['jawaban_benar']] ?? '') === '') {
                    $errors[] = "Opsi {$normalized['jawaban_benar']} yang dipilih sebagai jawaban benar masih kosong.";
                }
            }

            $normalized['errors'] = $errors;
            if ($errors === []) {
                $validCount++;
            } else {
                $errorCount++;
            }

            $validated[] = $normalized;
        }

        return [
            'header_errors' => [],
            'rows' => $validated,
            'valid_count' => $validCount,
            'error_count' => $errorCount,
        ];
    }

    /**
     * @param  array<int, array<string, mixed>>  $rows
     */
    public function commitPreviewRows(ELearningModule $module, array $rows): int
    {
        $checked = $this->validateRows($rows);
        if ($checked['error_count'] > 0) {
            throw ValidationException::withMessages([
                'rows' => 'Masih terdapat '.$checked['error_count'].' baris yang belum valid. Perbaiki langsung pada tabel preview sebelum menyimpan.',
            ]);
        }

        $included = array_values(array_filter(
            $checked['rows'],
            fn (array $r): bool => (bool) $r['include']
        ));

        if ($included === []) {
            throw ValidationException::withMessages([
                'rows' => 'Pilih minimal 1 baris soal untuk disimpan.',
            ]);
        }

        return DB::transaction(function () use ($module, $included): int {
            $saved = 0;

            foreach ($included as $row) {
                $assessment = $this->questionBank->getOrCreateAssessment($module, $row['tipe_tes']);

                $options = [];
                $correctIndex = null;
                if ($row['tipe_soal'] === 'multiple_choice') {
                    $letters = ['A' => 'opsi_a', 'B' => 'opsi_b', 'C' => 'opsi_c', 'D' => 'opsi_d'];
                    $idx = 0;
                    foreach ($letters as $letter => $key) {
                        $text = $row[$key];
                        if ($text !== '') {
                            $options[] = ['option_text' => $text];
                            if ($row['jawaban_benar'] === $letter) {
                                $correctIndex = $idx;
                            }
                            $idx++;
                        }
                    }
                }

                $this->questionBank->createQuestion($assessment, [
                    'question_type' => $row['tipe_soal'],
                    'question_text' => $row['pertanyaan'],
                    'points' => (int) $row['poin'],
                    'grading_guide' => $row['panduan_penilaian'],
                    'options' => $options,
                    'correct_option' => $correctIndex,
                ]);

                $saved++;
            }

            return $saved;
        });
    }
}
