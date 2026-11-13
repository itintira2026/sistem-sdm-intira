<?php

namespace App\Imports;

use App\Models\ReportTarget;
use App\Services\Target\TargetRowParser;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Maatwebsite\Excel\Concerns\ToCollection;
use Maatwebsite\Excel\Concerns\WithHeadingRow;
use PhpOffice\PhpSpreadsheet\Shared\Date;

class PersonTargetImport implements ToCollection, WithHeadingRow
{
    public array $results = [];
    public array $headerErrors = [];
    public int $successCount = 0;
    public int $failCount = 0;

    // private const INFO = ['username', 'nama', 'bulan'];
    private const INFO = ['username', 'nama', 'bulan', 'catatan'];

    /**
     * @param Collection $subjectsByUsername username (huruf kecil) => User, hanya yang boleh dikelola
     * @param array<int,array<string,array>> $columnsByUser
     * @param array<int,string> $headers
     */
    public function __construct(
        private int $uploadedBy,
        private Carbon $month,
        private Collection $subjectsByUsername,
        private array $columnsByUser,
        private array $headers,
        private TargetRowParser $parser,
    ) {}

    public function collection(Collection $rows)
    {
        if ($rows->isEmpty()) {
            $this->headerErrors[] = 'File kosong.';
            return;
        }

        $keys = collect($rows->first()->keys())->filter(fn($k) => is_string($k) && $k !== '')->values();

        foreach (['username', 'bulan'] as $required) {
            if (! $keys->contains($required)) {
                $this->headerErrors[] = "Kolom '{$required}' tidak ditemukan. Unduh ulang template dari halaman ini.";
                return;
            }
        }

        $unknown = $keys->reject(fn($k) => in_array($k, self::INFO, true) || in_array($k, $this->headers, true));

        if ($unknown->isNotEmpty()) {
            $this->headerErrors[] = 'Kolom ini bukan bagian dari template bulan ini: ' . $unknown->implode(', ')
                . '. Seluruh file ditolak, tidak ada data yang tersimpan.';
            return;
        }

        $expected = $this->month->format('Y-m');

        $wrong = $rows->map(fn($r) => $this->parseMonth($r->get('bulan')))
            ->filter(fn($m) => $m !== null && $m !== $expected)->unique()->values();

        if ($wrong->isNotEmpty()) {
            $this->headerErrors[] = 'File ini berisi bulan ' . $wrong->implode(', ')
                . ", sedangkan halaman memilih {$expected}. Seluruh file ditolak, tidak ada data yang tersimpan.";
            return;
        }

        foreach ($rows as $index => $row) {
            $rowNumber = $index + 2;
            $username = strtolower(trim((string) $row->get('username', '')));
            $noteRaw = trim((string) $row->get('catatan', ''));

            $values = [];

            foreach ($this->headers as $header) {
                $raw = $row->get($header);

                if ($raw === null || trim((string) $raw) === '') {
                    continue; // kosong = tidak diubah
                }

                $values[$header] = $raw;
            }

            if (empty($values)) {
                continue;
            }

            if ($username === '') {
                $this->fail($rowNumber, 'Kolom username kosong.');
                continue;
            }

            if ($this->parseMonth($row->get('bulan')) === null) {
                $this->fail($rowNumber, "Kolom bulan kosong, isi {$expected}.");
                continue;
            }

            $subject = $this->subjectsByUsername->get($username);

            if (! $subject) {
                $this->fail($rowNumber, "Username '{$username}' tidak ditemukan atau bukan orang yang dapat Anda kelola.");
                continue;
            }

            [$attrs, $errors] = $this->parser->parse($values, $this->columnsByUser[$subject->id] ?? []);

            if ($errors) {
                $this->fail($rowNumber, implode(' ', $errors));
                continue;
            }

            DB::transaction(function () use ($subject, $attrs, $noteRaw) {
                foreach ($attrs as $fieldId => $fieldAttrs) {
                    $target = ReportTarget::firstOrNew([
                        'period_month' => $this->month->toDateString(),
                        'field_id'     => $fieldId,
                        'subject_type' => 'user',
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
