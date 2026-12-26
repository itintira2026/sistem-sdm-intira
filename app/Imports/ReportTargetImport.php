<?php

namespace App\Imports;

use App\Models\Branch;
use App\Models\ReportTarget;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Maatwebsite\Excel\Concerns\ToCollection;
use Maatwebsite\Excel\Concerns\WithHeadingRow;
use PhpOffice\PhpSpreadsheet\Shared\Date;

class ReportTargetImport implements ToCollection, WithHeadingRow
{
    public array $results = [];
    public array $headerErrors = [];
    public int $successCount = 0;
    public int $failCount = 0;

    /** Kolom informasi di template, diabaikan saat import. */
    private const IGNORED = ['nama', 'nama_cabang'];

    public function __construct(
        private int $uploadedBy,
        private string $role,
        private Carbon $month,
        private string $level,
        private array $columnMap,
    ) {}

    public function collection(Collection $rows)
    {
        if ($rows->isEmpty()) {
            $this->headerErrors[] = 'File kosong.';
            return;
        }

        $idColumn = $this->level === 'branch' ? 'kode_cabang' : 'username';

        $keys = collect($rows->first()->keys())
            ->filter(fn($k) => is_string($k) && $k !== '')
            ->values();

        if (! $keys->contains($idColumn)) {
            $this->headerErrors[] = "Kolom '{$idColumn}' tidak ditemukan. Gunakan file template yang diunduh dari halaman ini.";
            return;
        }

        $unknown = $keys->reject(fn($k) => $k === $idColumn
            || $k === 'bulan'
            || $k === 'catatan'
            || in_array($k, self::IGNORED, true)
            || isset($this->columnMap[$k]));

        if ($unknown->isNotEmpty()) {
            $this->headerErrors[] = 'Kolom ini bukan bagian Anda atau bukan KPI di template bulan ini: '
                . $unknown->implode(', ') . '. Seluruh file ditolak, tidak ada data yang tersimpan.';
            return;
        }

        if (! $keys->contains('bulan')) {
            $this->headerErrors[] = "Kolom 'bulan' tidak ditemukan. Unduh ulang template dari halaman ini.";
            return;
        }

        $expected = $this->month->format('Y-m');

        $wrong = $rows->map(fn($r) => $this->parseMonth($r->get('bulan')))
            ->filter(fn($m) => $m !== null && $m !== $expected)
            ->unique()->values();

        if ($wrong->isNotEmpty()) {
            $this->headerErrors[] = 'File ini berisi bulan ' . $wrong->implode(', ')
                . ", sedangkan halaman memilih {$expected}. Seluruh file ditolak, tidak ada data yang tersimpan.";
            return;
        }

        foreach ($rows as $index => $row) {
            $rowNumber = $index + 2;
            $identifier = trim((string) $row->get($idColumn, ''));
            $noteRaw = trim((string) $row->get('catatan', ''));


            $values = [];
            foreach ($this->columnMap as $header => $col) {
                $raw = $row->get($header);

                if ($raw === null || trim((string) $raw) === '') {
                    continue; // kosong = tidak diubah
                }

                $values[$header] = $raw;
            }

            if (empty($values)) {
                continue; // tidak ada yang diisi, lewati tanpa dihitung
            }

            if ($identifier === '') {
                $this->fail($rowNumber, "Kolom {$idColumn} kosong.");
                continue;
            }

            if ($this->parseMonth($row->get('bulan')) === null) {
                $this->fail($rowNumber, "Kolom bulan kosong, isi {$expected}.");
                continue;
            }

            $subject = $this->level === 'branch'
                ? Branch::where('code', $identifier)->first()
                : User::where('username', $identifier)->first();

            if (! $subject) {
                $this->fail($rowNumber, ($this->level === 'branch' ? 'Kode cabang' : 'Username') . " '{$identifier}' tidak ditemukan.");
                continue;
            }

            if ($this->level === 'user' && ! $subject->hasRole($this->role)) {
                $this->fail($rowNumber, "User '{$identifier}' bukan role {$this->role}.");
                continue;
            }

            if ($this->level === 'user' && $this->role === 'manager' && $subject->hasRole('korwil')) {
                $this->fail($rowNumber, "User '{$identifier}' adalah Korwil. Gunakan template role Korwil.");
                continue;
            }

            $attrs = [];
            $errors = [];

            foreach ($values as $header => $raw) {
                $col = $this->columnMap[$header];

                if ($col['kind'] === 'yesno') {
                    $v = strtolower(trim((string) $raw));

                    if (in_array($v, ['ya', 'y', '1', 'true'], true)) {
                        $parsed = 1;
                    } elseif (in_array($v, ['tidak', 't', '0', 'false'], true)) {
                        $parsed = 0;
                    } else {
                        $errors[] = "{$header}: isi 'ya' atau 'tidak'.";
                        continue;
                    }
                } else {
                    if (! is_numeric($raw) || (float) $raw < 0) {
                        $errors[] = "{$header}: harus angka 0 atau lebih, tanpa titik/koma ribuan dan tanpa tanda %.";
                        continue;
                    }

                    $parsed = (float) $raw;
                }

                $attrs[$col['field_id']][$col['attr']] = $parsed;
            }

            if ($errors) {
                $this->fail($rowNumber, implode(' ', $errors));
                continue;
            }

            DB::transaction(function () use ($subject, $attrs, $noteRaw) {
                foreach ($attrs as $fieldId => $fieldAttrs) {
                    $target = ReportTarget::firstOrNew([
                        'period_month' => $this->month->toDateString(),
                        'field_id'     => $fieldId,
                        'subject_type' => $this->level,
                        'subject_id'   => $subject->id,
                    ]);

                    $target->fill($fieldAttrs);
                    if ($noteRaw !== '') {
                        $target->note = $noteRaw === '-' ? null : mb_substr($noteRaw, 0, 255);
                    }
                    $target->uploaded_by = $this->uploadedBy;
                    $target->uploaded_at = now();
                    $target->save();
                }
            });

            $this->successCount++;
        }
    }

    private function fail(int $rowNumber, string $message): void
    {
        $this->failCount++;
        $this->results[] = ['row' => $rowNumber, 'status' => 'error', 'message' => $message];
    }

    private function parseMonth($raw): ?string
    {
        if ($raw === null || trim((string) $raw) === '') {
            return null;
        }

        try {
            if (is_numeric($raw)) {
                return Date::excelToDateTimeObject((float) $raw)->format('Y-m');
            }

            return Carbon::parse(trim((string) $raw))->format('Y-m');
        } catch (\Throwable $e) {
            return 'tidak valid';
        }
    }
}
