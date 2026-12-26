<?php

namespace App\Imports;

use App\Models\Karyawan;
use App\Models\SimpananAccount;
use App\Models\SimpananTransaction;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Maatwebsite\Excel\Concerns\ToCollection;
use Maatwebsite\Excel\Concerns\WithHeadingRow;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;

class SimpananAccountImport implements WithMultipleSheets
{
    public SimpananSaldoSheetImport $sheetImport;

    public function __construct(
        protected string $mode = 'saldo_awal',
        protected ?int $adminUserId = null,
        protected ?string $sheetName = null
    ) {
        $this->sheetImport = new SimpananSaldoSheetImport($mode, $adminUserId);
    }

    public function sheets(): array
    {
        if ($this->sheetName) {
            return [
                $this->sheetName => $this->sheetImport,
            ];
        }

        return [
            0 => $this->sheetImport,
        ];
    }
}

class SimpananSaldoSheetImport implements ToCollection, WithHeadingRow
{
    public int $createdCount = 0;
    public int $updatedCount = 0;
    public int $skippedCount = 0;
    public array $errors = [];

    public function __construct(
        protected string $mode = 'saldo_awal',
        protected ?int $adminUserId = null
    ) {}

    public function collection(Collection $rows): void
    {
        $allUsers = User::all();
        $usersByUsername = $allUsers->keyBy(fn ($u) => mb_strtolower(trim((string) $u->username)));
        $usersByName = $allUsers->keyBy(fn ($u) => $this->normalizeName($u->name));
        $linkedUserIds = Karyawan::whereNotNull('user_id')->pluck('user_id')->flip();

        DB::transaction(function () use ($rows, $usersByUsername, $usersByName, &$linkedUserIds) {
            foreach ($rows as $index => $row) {
                $kode = trim((string) ($row['id_karyawan'] ?? ''));
                $username = mb_strtolower(trim((string) ($row['username'] ?? '')));
                $nama = trim((string) ($row['nama'] ?? ''));

                if ($kode === '' && $nama === '') {
                    continue;
                }

                if ($nama === '') {
                    $this->skippedCount++;
                    $this->errors[] = 'Baris ' . ($index + 2) . ': Nama kosong.';
                    continue;
                }

                if ($kode === '') {
                    $kode = Karyawan::generateNextKode('KRY');
                }

                $nik = $this->cleanStringNumber($row['nik'] ?? null);
                $wilayah = trim((string) ($row['wilayah'] ?? '')) ?: null;
                $noRekening = $this->cleanStringNumber($row['no_rekening'] ?? null);
                $statusRaw = mb_strtoupper(trim((string) ($row['status'] ?? 'AKTIF')));
                $status = str_contains($statusRaw, 'NON') ? 'NON AKTIF' : 'AKTIF';

                $pokok = $this->parseMoney($row['simpanan_pokok'] ?? 0);
                $wajib = $this->parseMoney($row['simpanan_wajib'] ?? 0);
                $sukarela = $this->parseMoney($row['simpanan_sukarela'] ?? 0);
                $penarikan = $this->parseMoney($row['total_penarikan'] ?? 0);
                $totalSaldo = round($pokok + $wajib + $sukarela, 2);

                $matchedUser = ($username !== '' ? $usersByUsername->get($username) : null)
                    ?? $usersByName->get($this->normalizeName($nama));

                // 1. Cari atau buat master Karyawan
                $karyawan = Karyawan::where('kode_karyawan', $kode)->first();
                if (!$karyawan && $matchedUser) {
                    $karyawan = Karyawan::where('user_id', $matchedUser->id)->first();
                }

                if ($karyawan) {
                    $karyawan->nik = $nik ?: $karyawan->nik;
                    $karyawan->nama = $nama;
                    $karyawan->wilayah = $wilayah ?: $karyawan->wilayah;
                    $karyawan->no_rekening = $noRekening ?: $karyawan->no_rekening;
                    $karyawan->status = $status;

                    if (!$karyawan->user_id && $matchedUser && !$linkedUserIds->has($matchedUser->id)) {
                        $karyawan->user_id = $matchedUser->id;
                        $linkedUserIds->put($matchedUser->id, true);
                    }
                    $karyawan->save();
                } else {
                    $userId = null;
                    if ($matchedUser && !$linkedUserIds->has($matchedUser->id)) {
                        $userId = $matchedUser->id;
                        $linkedUserIds->put($matchedUser->id, true);
                    }

                    $karyawan = Karyawan::create([
                        'user_id' => $userId,
                        'kode_karyawan' => $kode,
                        'nik' => $nik,
                        'nama' => $nama,
                        'wilayah' => $wilayah,
                        'no_rekening' => $noRekening,
                        'status' => $status,
                    ]);
                }

                // 2. Cari atau buat SimpananAccount
                $account = SimpananAccount::where('karyawan_id', $karyawan->id)->first();

                if ($account) {
                    $hasRunningTransactions = $account->transactions()
                        ->where('type', '!=', 'saldo_awal')
                        ->exists();

                    if ($this->mode === 'saldo_awal' && !$hasRunningTransactions && ($totalSaldo > 0 || $penarikan > 0)) {
                        $account->update([
                            'saldo_pokok' => $pokok,
                            'saldo_wajib' => $wajib,
                            'saldo_sukarela' => $sukarela,
                            'total_penarikan' => $penarikan,
                            'total_saldo' => $totalSaldo,
                        ]);

                        $existingSaldoAwal = $account->transactions()->where('type', 'saldo_awal')->first();
                        if ($existingSaldoAwal) {
                            $existingSaldoAwal->update([
                                'tanggal' => now()->toDateString(),
                                'amount_pokok' => $pokok,
                                'amount_wajib' => $wajib,
                                'amount_sukarela' => $sukarela,
                                'total_amount' => $totalSaldo,
                                'saldo_after' => $totalSaldo,
                                'created_by' => $this->adminUserId,
                            ]);
                        } else {
                            SimpananTransaction::create([
                                'simpanan_account_id' => $account->id,
                                'type' => 'saldo_awal',
                                'bulan' => (int) now()->format('n'),
                                'tahun' => (int) now()->format('Y'),
                                'tanggal' => now()->toDateString(),
                                'amount_pokok' => $pokok,
                                'amount_wajib' => $wajib,
                                'amount_sukarela' => $sukarela,
                                'total_amount' => $totalSaldo,
                                'saldo_after' => $totalSaldo,
                                'keterangan' => 'Import Saldo Awal Excel',
                                'created_by' => $this->adminUserId,
                            ]);
                        }
                    }

                    $this->updatedCount++;
                    continue;
                }

                $account = SimpananAccount::create([
                    'karyawan_id' => $karyawan->id,
                    'saldo_pokok' => $this->mode === 'saldo_awal' ? $pokok : 0,
                    'saldo_wajib' => $this->mode === 'saldo_awal' ? $wajib : 0,
                    'saldo_sukarela' => $this->mode === 'saldo_awal' ? $sukarela : 0,
                    'total_penarikan' => $this->mode === 'saldo_awal' ? $penarikan : 0,
                    'total_saldo' => $this->mode === 'saldo_awal' ? $totalSaldo : 0,
                ]);

                if ($this->mode === 'saldo_awal' && ($totalSaldo > 0 || $penarikan > 0)) {
                    SimpananTransaction::create([
                        'simpanan_account_id' => $account->id,
                        'type' => 'saldo_awal',
                        'bulan' => (int) now()->format('n'),
                        'tahun' => (int) now()->format('Y'),
                        'tanggal' => now()->toDateString(),
                        'amount_pokok' => $pokok,
                        'amount_wajib' => $wajib,
                        'amount_sukarela' => $sukarela,
                        'total_amount' => $totalSaldo,
                        'saldo_after' => $totalSaldo,
                        'keterangan' => 'Import Saldo Awal Excel',
                        'created_by' => $this->adminUserId,
                    ]);
                }

                $this->createdCount++;
            }
        });
    }

    private function normalizeName(string $name): string
    {
        $clean = preg_replace('/\s+/', ' ', trim($name));
        return mb_strtoupper(rtrim((string) $clean, '.'));
    }

    private function cleanStringNumber(mixed $val): ?string
    {
        if ($val === null) {
            return null;
        }

        $str = trim((string) $val);
        if ($str === '' || $str === '0') {
            return null;
        }

        if (is_numeric($str) && str_contains($str, '.') && !str_contains(strtoupper($str), 'E')) {
            $str = rtrim(rtrim($str, '0'), '.');
        }

        return $str;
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
