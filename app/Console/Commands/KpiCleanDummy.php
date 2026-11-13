<?php

namespace App\Console\Commands;

use App\Models\DailyReportFo;
use App\Models\KpiResultSnapshot;
use App\Models\ReportTarget;
use App\Models\RoleDailyReport;
use App\Models\RoleDailyReportAttachment;
use Illuminate\Console\Command;

class KpiCleanDummy extends Command
{
    protected $signature = 'kpi:clean-dummy {--execute : Benar-benar menghapus. Tanpa ini hanya menghitung}';

    protected $description = 'Membersihkan data uji KPI dan laporan FO di development. Master, template, user, dan cabang tidak disentuh.';

    public function handle(): int
    {
        if (! app()->environment('local')) {
            $this->error('Perintah ini hanya untuk development (APP_ENV=local).');

            return self::FAILURE;
        }

        $this->table(['Akan dihapus', 'Jumlah'], [
            ['Laporan FO (beserta detail, foto, dan validasi)', DailyReportFo::count()],
            ['Laporan harian AM/Korwil/Staff/Kadiv', RoleDailyReport::count()],
            ['Lampiran laporan harian (file ikut dihapus)', RoleDailyReportAttachment::count()],
            ['Target dan nilai upload', ReportTarget::count()],
            ['Hasil KPI yang dibekukan', KpiResultSnapshot::count()],
        ]);

        $this->line('Tidak disentuh: master field, kategori, template, user, cabang, role, divisi, hari kerja.');

        if (! $this->option('execute')) {
            $this->info('Mode hitung saja. Tambahkan --execute untuk menghapus.');

            return self::SUCCESS;
        }

        if ($this->ask('Sudah mencadangkan database? Ketik HAPUS untuk melanjutkan') !== 'HAPUS') {
            $this->warn('Dibatalkan.');

            return self::FAILURE;
        }

        // Lewat model supaya file foto dan lampiran ikut terhapus
        RoleDailyReport::query()->chunkById(100, fn($rows) => $rows->each->delete());
        DailyReportFo::query()->chunkById(100, fn($rows) => $rows->each->delete());
        ReportTarget::query()->delete();
        KpiResultSnapshot::query()->delete();

        $this->info('Selesai.');

        return self::SUCCESS;
    }
}
