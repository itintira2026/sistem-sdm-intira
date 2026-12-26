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

class SimpananTemplateExport implements FromCollection, WithHeadings, WithTitle, ShouldAutoSize, WithColumnFormatting, WithStyles
{
    public function __construct(protected string $scope = 'all') {}

    public function title(): string
    {
        return 'SALDO KARYAWAN';
    }

    public function headings(): array
    {
        return [
            'ID Karyawan',
            'Username',
            'NIK',
            'Nama',
            'Wilayah',
            'No. Rekening',
            'Status',
            'Simpanan Pokok',
            'Simpanan Wajib',
            'Simpanan Sukarela',
            'Total Penarikan',
            'Total Saldo',
        ];
    }

    public function collection(): Collection
    {
        $existingKaryawans = Karyawan::with('simpananAccount')->get();
        $karyawanByUser = $existingKaryawans->whereNotNull('user_id')->keyBy('user_id');

        $lastKryNumber = $existingKaryawans
            ->filter(fn ($k) => str_starts_with($k->kode_karyawan, 'KRY'))
            ->map(function ($k) {
                $num = substr($k->kode_karyawan, 3);
                return ctype_digit($num) ? (int) $num : 0;
            })
            ->max() ?? 0;

        $users = User::with('branches')->orderBy('name')->get();
        $rows = collect();

        foreach ($users as $user) {
            $k = $karyawanByUser->get($user->id);
            $acc = $k?->simpananAccount;

            if ($this->scope === 'incomplete' && $k && $acc && !empty($k->nik) && !empty($k->no_rekening)) {
                continue;
            }

            if ($k) {
                $kode = $k->kode_karyawan;
                $nik = $k->nik ?? '';
                $wilayah = $k->wilayah ?? ($user->branches->first()?->name ?? '');
                $noRek = $k->no_rekening ?? '';
                $status = $k->status;
            } else {
                $lastKryNumber++;
                $kode = 'KRY' . str_pad((string) $lastKryNumber, 4, '0', STR_PAD_LEFT);
                $nik = '';
                $wilayah = $user->branches->first()?->name ?? '';
                $noRek = '';
                $status = $user->is_active ? 'AKTIF' : 'NON AKTIF';
            }

            $rows->push([
                $kode,
                $user->username,
                (string) $nik,
                $k?->nama ?? $user->name,
                $wilayah,
                (string) $noRek,
                $status,
                (float) ($acc?->saldo_pokok ?? 0),
                (float) ($acc?->saldo_wajib ?? 0),
                (float) ($acc?->saldo_sukarela ?? 0),
                (float) ($acc?->total_penarikan ?? 0),
                (float) ($acc?->total_saldo ?? 0),
            ]);
        }

        // Sertakan juga karyawan historis (user_id null, misal HISxxxx)
        foreach ($existingKaryawans->whereNull('user_id')->sortBy('nama') as $k) {
            $acc = $k->simpananAccount;

            if ($this->scope === 'incomplete' && $acc && !empty($k->nik) && !empty($k->no_rekening)) {
                continue;
            }

            $rows->push([
                $k->kode_karyawan,
                '',
                (string) ($k->nik ?? ''),
                $k->nama,
                $k->wilayah ?? '',
                (string) ($k->no_rekening ?? ''),
                $k->status,
                (float) ($acc?->saldo_pokok ?? 0),
                (float) ($acc?->saldo_wajib ?? 0),
                (float) ($acc?->saldo_sukarela ?? 0),
                (float) ($acc?->total_penarikan ?? 0),
                (float) ($acc?->total_saldo ?? 0),
            ]);
        }

        return $rows;
    }

    public function columnFormats(): array
    {
        return [
            'B' => NumberFormat::FORMAT_TEXT,
            'C' => NumberFormat::FORMAT_TEXT,
            'F' => NumberFormat::FORMAT_TEXT,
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
