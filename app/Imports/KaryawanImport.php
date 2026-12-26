<?php

namespace App\Imports;

use App\Models\Karyawan;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Maatwebsite\Excel\Concerns\ToCollection;
use Maatwebsite\Excel\Concerns\WithHeadingRow;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;

class KaryawanImport implements ToCollection, WithHeadingRow
{
    public int $createdCount = 0;
    public int $updatedCount = 0;
    public int $skippedCount = 0;

    public function collection(Collection $rows): void
    {
        $allUsers = User::all();
        $usersByUsername = $allUsers->keyBy(fn ($u) => mb_strtolower(trim((string) $u->username)));
        $usersByName = $allUsers->keyBy(fn ($u) => $this->normalizeName($u->name));
        $linkedUserIds = Karyawan::whereNotNull('user_id')->pluck('user_id')->flip();

        DB::transaction(function () use ($rows, $usersByUsername, $usersByName, &$linkedUserIds) {
            foreach ($rows as $row) {
                $kode = trim((string) ($row['id_karyawan'] ?? ''));
                $username = mb_strtolower(trim((string) ($row['username'] ?? '')));
                $nama = trim((string) ($row['nama'] ?? ''));

                if ($kode === '' && $nama === '') {
                    continue;
                }

                if ($nama === '') {
                    $this->skippedCount++;
                    continue;
                }

                if ($kode === '') {
                    $kode = Karyawan::generateNextKode('KRY');
                }

                $nik = $this->cleanStringNumber($row['nik'] ?? null);
                $wilayah = trim((string) ($row['wilayah'] ?? '')) ?: null;
                $jabatan = trim((string) ($row['jabatan'] ?? '')) ?: null;
                $namaBank = trim((string) ($row['nama_bank'] ?? '')) ?: null;
                $noRekening = $this->cleanStringNumber($row['no_rekening'] ?? null);
                $tanggalMasuk = $this->parseDate($row['tanggal_masuk'] ?? null);
                $tanggalResign = $this->parseDate($row['tanggal_resign'] ?? null);
                $alasanResign = trim((string) ($row['alasan_resign'] ?? '')) ?: null;

                $statusRaw = mb_strtoupper(trim((string) ($row['status'] ?? 'AKTIF')));
                $status = ($tanggalResign !== null || str_contains($statusRaw, 'NON')) ? 'NON AKTIF' : 'AKTIF';

                $matchedUser = ($username !== '' ? $usersByUsername->get($username) : null)
                    ?? $usersByName->get($this->normalizeName($nama));

                $karyawan = Karyawan::where('kode_karyawan', $kode)->first();
                if (!$karyawan && $matchedUser) {
                    $karyawan = Karyawan::where('user_id', $matchedUser->id)->first();
                }

                if ($karyawan) {
                    $karyawan->nik = $nik ?: $karyawan->nik;
                    $karyawan->nama = $nama;
                    $karyawan->wilayah = $wilayah ?: $karyawan->wilayah;
                    $karyawan->jabatan = $jabatan ?: $karyawan->jabatan;
                    $karyawan->nama_bank = $namaBank ?: $karyawan->nama_bank;
                    $karyawan->no_rekening = $noRekening ?: $karyawan->no_rekening;
                    $karyawan->tanggal_masuk = $tanggalMasuk ?: $karyawan->tanggal_masuk;
                    $karyawan->tanggal_resign = $tanggalResign ?: $karyawan->tanggal_resign;
                    $karyawan->alasan_resign = $alasanResign ?: $karyawan->alasan_resign;
                    $karyawan->status = $status;

                    if (!$karyawan->user_id && $matchedUser && !$linkedUserIds->has($matchedUser->id)) {
                        $karyawan->user_id = $matchedUser->id;
                        $linkedUserIds->put($matchedUser->id, true);
                    }

                    $karyawan->save();
                    $this->updatedCount++;
                    continue;
                }

                $userId = null;
                if ($matchedUser && !$linkedUserIds->has($matchedUser->id)) {
                    $userId = $matchedUser->id;
                    $linkedUserIds->put($matchedUser->id, true);
                }

                Karyawan::create([
                    'user_id' => $userId,
                    'kode_karyawan' => $kode,
                    'nik' => $nik,
                    'nama' => $nama,
                    'wilayah' => $wilayah,
                    'jabatan' => $jabatan,
                    'nama_bank' => $namaBank,
                    'no_rekening' => $noRekening,
                    'tanggal_masuk' => $tanggalMasuk,
                    'tanggal_resign' => $tanggalResign,
                    'alasan_resign' => $alasanResign,
                    'status' => $status,
                ]);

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

    private function parseDate(mixed $val): ?string
    {
        if ($val === null || trim((string) $val) === '') {
            return null;
        }

        try {
            if (is_numeric($val)) {
                return Carbon::instance(ExcelDate::excelToDateTimeObject((float) $val))->toDateString();
            }

            return Carbon::parse(trim((string) $val))->toDateString();
        } catch (\Throwable $e) {
            return null;
        }
    }
}
