<?php

namespace App\Exports;

use App\Models\Karyawan;
use App\Models\User;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithColumnFormatting;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class KaryawanTemplateExport implements FromCollection, WithHeadings, WithTitle, ShouldAutoSize, WithColumnFormatting, WithStyles
{
    public function __construct(protected string $scope = 'all') {}

    public function title(): string
    {
        return 'DATA KARYAWAN';
    }

    public function headings(): array
    {
        return [
            'ID Karyawan',
            'Username',
            'NIK',
            'Nama',
            'Wilayah',
            'Jabatan',
            'Nama Bank',
            'No. Rekening',
            'Tanggal Masuk',
            'Tanggal Resign',
            'Alasan Resign',
            'Status',
        ];
    }

    public function collection(): Collection
    {
        $existing = Karyawan::all();
        $byUser = $existing->whereNotNull('user_id')->keyBy('user_id');

        $lastKry = $existing
            ->filter(fn ($k) => str_starts_with($k->kode_karyawan, 'KRY'))
            ->map(function ($k) {
                $num = substr($k->kode_karyawan, 3);
                return ctype_digit($num) ? (int) $num : 0;
            })
            ->max() ?? 0;

        $users = User::with('branches')->orderBy('name')->get();
        $rows = collect();

        foreach ($users as $user) {
            $k = $byUser->get($user->id);

            if ($k) {
                if ($this->scope === 'incomplete' && $this->isComplete($k)) {
                    continue;
                }

                $rows->push([
                    $k->kode_karyawan,
                    $user->username,
                    (string) ($k->nik ?? ''),
                    $k->nama,
                    $k->wilayah ?? ($user->branches->first()?->name ?? ''),
                    $k->jabatan ?? '',
                    $k->nama_bank ?? '',
                    (string) ($k->no_rekening ?? ''),
                    $k->tanggal_masuk?->format('Y-m-d') ?? '',
                    $k->tanggal_resign?->format('Y-m-d') ?? '',
                    $k->alasan_resign ?? '',
                    $k->status,
                ]);
            } else {
                $lastKry++;
                $rows->push([
                    'KRY' . str_pad((string) $lastKry, 4, '0', STR_PAD_LEFT),
                    $user->username,
                    '',
                    $user->name,
                    $user->branches->first()?->name ?? '',
                    '',
                    '',
                    '',
                    '',
                    '',
                    '',
                    $user->is_active ? 'AKTIF' : 'NON AKTIF',
                ]);
            }
        }

        // Sertakan data historis (user_id null, misal HISxxxx)
        foreach ($existing->whereNull('user_id')->sortBy('nama') as $k) {
            if ($this->scope === 'incomplete' && $this->isComplete($k)) {
                continue;
            }

            $rows->push([
                $k->kode_karyawan,
                '',
                (string) ($k->nik ?? ''),
                $k->nama,
                $k->wilayah ?? '',
                $k->jabatan ?? '',
                $k->nama_bank ?? '',
                (string) ($k->no_rekening ?? ''),
                $k->tanggal_masuk?->format('Y-m-d') ?? '',
                $k->tanggal_resign?->format('Y-m-d') ?? '',
                $k->alasan_resign ?? '',
                $k->status,
            ]);
        }

        return $rows;
    }

    private function isComplete(Karyawan $k): bool
    {
        return !empty($k->nik) && !empty($k->no_rekening) && !empty($k->tanggal_masuk);
    }

    public function columnFormats(): array
    {
        return [
            'B' => NumberFormat::FORMAT_TEXT,
            'C' => NumberFormat::FORMAT_TEXT,
            'H' => NumberFormat::FORMAT_TEXT,
            'I' => NumberFormat::FORMAT_TEXT,
            'J' => NumberFormat::FORMAT_TEXT,
        ];
    }

    public function styles(Worksheet $sheet): array
    {
        return [
            1 => [
                'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
                'fill' => [
                    'fillType' => Fill::FILL_SOLID,
                    'startColor' => ['rgb' => '0F766E'],
                ],
            ],
        ];
    }
}
