<?php

namespace Database\Seeders;

use App\Models\ReportField;
use App\Models\ReportTarget;
use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * DEVELOPMENT SAJA. Mengisi target dan nilai upload dummy untuk bulan 2026-10.
 * Format tiap baris: kode field => [target, nilai/realisasi]
 *  - nilai/realisasi disimpan di kolom actual
 *  - null = tidak diisi
 */
class KpiDummyUploadSeeder extends Seeder
{
    private const MONTH = '2026-11-01';

    private function data(): array
    {
        return [
            // FO: Hawa
            'fo2@gmail.com' => [
                'mb_revenue'         => [3000000, 2400000],
                'mkt_post_ig_cabang' => [30, null],
                'mkt_post_fb_cabang' => [30, null],
                'mkt_chat_wa_cabang' => [100, null],
                'fin_selisih_kas'    => [null, 0],
                'fin_setoran_telat'  => [null, 1],
                'sdm_hari_hadir'     => [25, 24],
                'sdm_terlambat'      => [null, 4],
                'ops_omset'        => [null, 80000000],
                'ops_npl'          => [null, 1000000],
                'ops_grade_d'      => [null, 500000],
                'ops_fraud'        => [null, 100000],
                'ops_tugas_harian' => [25, 21],
            ],
            // FO: Adam
            'fo3@gmail.com' => [
                'mb_revenue'         => [4000000, 4000000],
                'mkt_post_ig_cabang' => [40, null],
                'mkt_post_fb_cabang' => [40, null],
                'mkt_chat_wa_cabang' => [120, null],
                'fin_selisih_kas'    => [null, 0],
                'fin_setoran_telat'  => [null, 0],
                'sdm_hari_hadir'     => [25, 25],
                'sdm_terlambat'      => [null, 1],
                'ops_omset'        => [null, 85200000],
                'ops_npl'          => [null, 100000],
                'ops_grade_d'      => [null, 10000],
                'ops_fraud'        => [null, 0],
                'ops_tugas_harian' => [25, 25],
            ],
            // FO: Tate
            'fo123' => [
                'mb_revenue'         => [2000000, 2000000],
                'mkt_post_ig_cabang' => [30, null],
                'mkt_post_fb_cabang' => [30, null],
                'mkt_chat_wa_cabang' => [80, null],
                'fin_selisih_kas'    => [null, 0],
                'fin_setoran_telat'  => [null, 2],
                'sdm_hari_hadir'     => [25, 22],
                'sdm_terlambat'      => [null, 2],
                'ops_omset'        => [null, 10000000],
                'ops_npl'          => [null, 10000],
                'ops_grade_d'      => [null, 1000],
                'ops_fraud'        => [null, 0],
                'ops_tugas_harian' => [25, 25],
            ],
            // AM: Geu
            'am2@gmail.com' => [
                'ops_tugas_harian' => [25, 25],
                'sdm_hari_hadir'   => [25, 24],
                'sdm_terlambat'    => [null, 2],
            ],
            // AM: Jue
            'am123' => [
                'ops_tugas_harian' => [25, 23],
                'sdm_hari_hadir'   => [25, 25],
                'sdm_terlambat'    => [null, 3],
            ],
            // Korwil: Hue
            'korwil@gmail.com' => [
                'ops_tugas_harian' => [25, 24],
                'sdm_hari_hadir'   => [25, 23],
                'sdm_terlambat'    => [null, 5],
            ],
        ];
    }

    public function run(): void
    {
        if (! app()->environment('local')) {
            $this->command->error('Seeder ini hanya untuk development (APP_ENV=local).');

            return;
        }

        $fields = ReportField::pluck('id', 'code');
        $written = 0;

        foreach ($this->data() as $username => $values) {
            $user = User::where('username', $username)->first();

            if (! $user) {
                $this->command->warn("User {$username} tidak ditemukan, dilewati.");
                continue;
            }

            foreach ($values as $code => [$target, $actual]) {
                if (! $fields->has($code)) {
                    $this->command->warn("Field {$code} belum ada di master, dilewati.");
                    continue;
                }

                ReportTarget::updateOrCreate(
                    [
                        'period_month' => self::MONTH,
                        'field_id'     => $fields[$code],
                        'subject_type' => 'user',
                        'subject_id'   => $user->id,
                    ],
                    ['target' => $target, 'actual' => $actual, 'uploaded_at' => now()]
                );

                $written++;
            }
        }

        $this->command->info("Selesai: {$written} baris target ditulis.");
    }
}
