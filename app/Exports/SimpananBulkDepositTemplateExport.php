<?php

namespace App\Exports;

use App\Models\SimpananAccount;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class SimpananBulkDepositTemplateExport implements FromCollection, WithHeadings, WithTitle, ShouldAutoSize, WithStyles
{
    public function title(): string
    {
        return 'SETORAN BULANAN';
    }

    public function headings(): array
    {
        return [
            'ID Karyawan',
            'Nama',
            'Wilayah',
            'Nominal Setoran',
            'Keterangan',
        ];
    }

    public function collection(): Collection
    {
        return SimpananAccount::query()
            ->with('karyawan')
            ->join('karyawans', 'karyawans.id', '=', 'simpanan_accounts.karyawan_id')
            ->where('karyawans.status', 'AKTIF')
            ->select('simpanan_accounts.*')
            ->orderBy('karyawans.nama')
            ->get()
            ->map(fn (SimpananAccount $acc) => [
                $acc->kode_karyawan,
                $acc->nama,
                $acc->wilayah ?? '',
                0,
                '',
            ]);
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
