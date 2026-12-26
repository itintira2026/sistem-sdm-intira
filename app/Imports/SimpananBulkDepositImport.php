<?php

namespace App\Imports;

use App\Models\Karyawan;
use App\Models\SimpananAccount;
use App\Models\SimpananSetting;
use App\Models\SimpananTransaction;
use App\Services\SimpananService;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Maatwebsite\Excel\Concerns\ToCollection;
use Maatwebsite\Excel\Concerns\WithHeadingRow;

class SimpananBulkDepositImport implements ToCollection, WithHeadingRow
{
    public int $processedCount = 0;
    public int $skippedCount = 0;
    public float $totalAmount = 0.0;

    public function __construct(
        protected string $tanggal,
        protected bool $skipAlreadyDeposited,
        protected ?string $defaultKeterangan,
        protected int $adminUserId
    ) {}

    public function collection(Collection $rows): void
    {
        $service = app(SimpananService::class);
        $date = Carbon::parse($this->tanggal);
        $bulan = (int) $date->format('n');
        $tahun = (int) $date->format('Y');
        $periode = sprintf('%04d-%02d', $tahun, $bulan);

        DB::transaction(function () use ($rows, $service, $date, $bulan, $tahun, $periode) {
            $setting = SimpananSetting::current();

            foreach ($rows as $row) {
                $kode = trim((string) ($row['id_karyawan'] ?? ''));
                $nominal = $this->parseMoney($row['nominal_setoran'] ?? 0);

                if ($kode === '' || $nominal <= 0) {
                    continue;
                }

                $karyawan = Karyawan::where('kode_karyawan', $kode)->first();
                if (!$karyawan) {
                    $this->skippedCount++;
                    continue;
                }

                $account = SimpananAccount::where('karyawan_id', $karyawan->id)->lockForUpdate()->first();
                if (!$account) {
                    $account = SimpananAccount::create([
                        'karyawan_id' => $karyawan->id,
                        'saldo_pokok' => 0,
                        'saldo_wajib' => 0,
                        'saldo_sukarela' => 0,
                        'total_penarikan' => 0,
                        'total_saldo' => 0,
                    ]);
                }

                if ($this->skipAlreadyDeposited) {
                    $existsThisMonth = SimpananTransaction::where('simpanan_account_id', $account->id)
                        ->where('bulan', $bulan)
                        ->where('tahun', $tahun)
                        ->whereIn('type', ['setoran_manual', 'setoran_payroll'])
                        ->exists();

                    if ($existsThisMonth) {
                        $this->skippedCount++;
                        continue;
                    }
                }

                $wajibPaid = $service->getWajibPaidForMonth($account->id, $bulan, $tahun);
                $alloc = $service->calculateAllocation($nominal, (float) $account->saldo_pokok, $setting, $wajibPaid);

                $account->saldo_pokok = round((float) $account->saldo_pokok + $alloc['pokok'], 2);
                $account->saldo_wajib = round((float) $account->saldo_wajib + $alloc['wajib'], 2);
                $account->saldo_sukarela = round((float) $account->saldo_sukarela + $alloc['sukarela'], 2);
                $account->total_saldo = round(
                    (float) $account->saldo_pokok + (float) $account->saldo_wajib + (float) $account->saldo_sukarela,
                    2
                );
                $account->last_activity_period = $periode;
                $account->save();

                $ketRow = trim((string) ($row['keterangan'] ?? ''));
                $keterangan = $ketRow !== '' ? $ketRow : ($this->defaultKeterangan ?: "Setoran Bulanan {$periode}");

                SimpananTransaction::create([
                    'simpanan_account_id' => $account->id,
                    'type' => 'setoran_manual',
                    'bulan' => $bulan,
                    'tahun' => $tahun,
                    'tanggal' => $date->toDateString(),
                    'amount_pokok' => $alloc['pokok'],
                    'amount_wajib' => $alloc['wajib'],
                    'amount_sukarela' => $alloc['sukarela'],
                    'total_amount' => $nominal,
                    'saldo_after' => $account->total_saldo,
                    'keterangan' => $keterangan,
                    'created_by' => $this->adminUserId,
                ]);

                $this->processedCount++;
                $this->totalAmount += $nominal;
            }
        });
    }

    private function parseMoney(mixed $val): float
    {
        if ($val === null || $val === '') {
            return 0.0;
        }

        if (is_numeric($val)) {
            return round((float) $val, 2);
        }

        $cleaned = preg_replace('/[^0-9.\-]/', '', str_replace(',', '', (string) $val));

        return is_numeric($cleaned) ? round((float) $cleaned, 2) : 0.0;
    }
}
