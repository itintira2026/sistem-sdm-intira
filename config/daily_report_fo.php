<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Daily Report FO Configuration
    |--------------------------------------------------------------------------
    */

    /**
     * Timezone mapping untuk Indonesia
     */
    'timezones' => [
        'WIB' => 'Asia/Jakarta',   // UTC+7
        'WITA' => 'Asia/Makassar',  // UTC+8
        'WIT' => 'Asia/Jayapura',  // UTC+9
    ],

    /**
     * Shift schedules and their slots
     */
    'shifts' => [
        'pagi' => [
            'label' => 'Shift Pagi',
            'start_time' => '08:00',
            'end_time' => '16:00',
            'slots' => [
                // 1 => '09:00',
                1 => '13:00',
                2 => '16:00',
                // 1 => '10:00',
                // 2 => '11:30',
                // 3 => '14:00',
                // 4 => '16:00',
            ],
        ],
        'siang' => [
            'label' => 'Shift Siang',
            'start_time' => '13:00',
            'end_time' => '21:00',
            'slots' => [
                1 => '16:00',
                2 => '21:00',
                // 1 => '14:00',
                // 2 => '16:00',
                // 3 => '17:30',
                // 4 => '20:00',
            ],
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Window Timing
    |--------------------------------------------------------------------------
    |
    | Timeline per slot (contoh slot 10:00):
    |   10:00 → 10:15  = Window FO (upload laporan)
    |   10:15 → 10:30  = Window Manager (validasi)
    |   10:30+         = Expired
    |
    */

    // Durasi window FO untuk upload laporan (menit)
    // DIUBAH dari 60 → 15 menit
    // 'upload_window_minutes' => 60,
    'upload_window_minutes' => 180,

    // Durasi window manager untuk validasi (menit, dihitung setelah window FO tutup)
    'validation_window_minutes' => 60,

    /*
    |--------------------------------------------------------------------------
    | Validation Status
    |--------------------------------------------------------------------------
    */
    'validation_statuses' => [
        'pending' => ['label' => 'Menunggu Validasi', 'color' => 'yellow'],
        'approved' => ['label' => 'Disetujui',         'color' => 'green'],
        'rejected' => ['label' => 'Ditolak',           'color' => 'red'],
    ],

    /*
    |--------------------------------------------------------------------------
    | Input Types (master data)
    |--------------------------------------------------------------------------
    */
    'input_types' => [
        'checkbox' => 'Checkbox (Ya/Tidak)',
        'number' => 'Angka',
        'text' => 'Text',
        'photo' => 'Upload Foto',
        'photo_number' => 'Upload Foto + Angka',
        'time' => 'Waktu',
        'file' => 'Lampiran (gambar/dokumen)',
    ],

    /*
    |--------------------------------------------------------------------------
    | Photo Upload Limits
    |--------------------------------------------------------------------------
    */
    'photo_limits' => [
        'min_per_field' => 1,
        'max_per_field' => null,   // unlimited
        'max_file_size' => 5120,   // 5MB in KB
        'allowed_extensions' => ['jpg', 'jpeg', 'png'],
    ],

    /*
    |--------------------------------------------------------------------------
    | Image Compression
    |--------------------------------------------------------------------------
    */
    'image_compression' => [
        'max_width' => 1920,
        'max_height' => 1080,
        'quality' => 80,
    ],

    'formulas' => [
        'ratio'       => 'Rasio (nilai / target)',
        'cap_actual'  => 'Batasi ke realisasi (min(nilai, realisasi) / target)',
        'threshold'   => 'Ambang bertahap (makin lewat batas makin turun)',
        'green_count' => 'Hitung cabang hijau',
        'pass_fail'   => 'Lulus/gagal (kurang sedikit pun = 0%)',
    ],

    'formula_help' => [
        'ratio' => [
            'desc'    => 'Nilai dibagi target, maksimal 100%. Kelebihan di atas target tidak menambah skor.',
            'example' => 'Target akad 6, tercapai 4 jadi 66,7%. Tercapai 8 tetap 100%.',
            'columns' => '<kode>_target',
        ],
        'cap_actual' => [
            'desc'    => 'Nilai yang dihitung adalah yang lebih kecil antara input user dan realisasi dari data resmi, lalu dibagi target. Input yang melebihi realisasi tidak membantu, input yang kurang dari realisasi dihitung apa adanya.',
            'example' => 'Target 3 jt, realisasi 2,4 jt. Input 3,1 jt dihitung 2,4 jt jadi 80%. Input 2 jt dihitung 2 jt jadi 66,7%.',
            'columns' => '<kode>_target dan <kode>_realisasi',
        ],
        'threshold' => [
            'desc'    => 'Ada batas. Untuk "makin kecil makin bagus": di bawah atau sama dengan batas = 100%, melebihi batas skor turun sebesar persen kelebihannya (100% dikurangi kelebihan/batas), minimal 0%. Untuk "makin besar makin bagus": nilai dibagi batas, maksimal 100%.',
            'example' => 'Batas pengeluaran 1 jt: 0,9 jt jadi 100%, 1,2 jt jadi 80%, 1,5 jt jadi 50%, 2 jt atau lebih jadi 0%.',
            'columns' => '<kode>_ambang',
        ],
        'green_count' => [
            'desc'    => 'Jumlah cabang hijau dibagi jumlah cabang yang bertarget hijau. Cabang yang ditandai tidak di upload (misalnya cabang baru) tidak ikut dihitung.',
            'example' => '3 cabang bertarget hijau, 2 di antaranya hijau jadi 66,7%.',
            'columns' => '<kode>_target_hijau (ya/tidak)',
        ],
        'pass_fail' => [
            'desc'    => 'Lulus 100%, gagal 0%, tanpa nilai tengah. "Makin kecil makin bagus" lulus kalau nilai di bawah atau sama dengan batas. "Makin besar makin bagus" lulus kalau nilai di atas atau sama dengan batas. Tepat di batas dianggap lulus.',
            'example' => 'Lelang maksimal 5%: nilai 5 jadi 100%, nilai 5,01 jadi 0%.',
            'columns' => '<kode>_batas',
        ],
    ],

    'input_sources' => [
        'form'   => 'Diisi di form laporan',
        'upload' => 'Diupload Kadiv (tidak muncul di form)',
        'daily' => 'Diisi di laporan harian (AM, Korwil, Staff, Kadiv)',
    ],

    'limit_modes' => [
        'absolute'   => 'Angka tetap',
        'percent_of' => 'Persen dari field lain',
    ],

    'rollups' => [
        'self'    => 'Data sendiri',
        'managed' => 'Jumlah bawahan (cabang yang dipegang)',
        'all'     => 'Jumlah seluruh FO',
    ],

    'auto_sources' => [
        'attendance' => 'Otomatis: kepatuhan laporan harian',
    ],

    // Alias divisi di tabel divisions ke divisi penilaian. Contoh: 'penjualan' => 'bisnis'
    'division_aliases' => [],

    // Siapa boleh menyusun template per orang untuk jenis subjek tertentu
    'template_managers' => [
        'staff' => ['kadiv'],
        'kadiv' => ['direktur_utama', 'direktur_bisnis', 'direktur_operasional'],
    ],

    'user_template_formulas' => ['ratio', 'threshold', 'pass_fail'],

    'score_divisions' => [
        'bisnis'      => 'Bisnis',
        'hr'          => 'HR',
        'finance'     => 'Finance',
        'operasional' => 'Operasional',
    ],

    // Default divisi penilaian kalau score_division di field kosong
    'category_division' => [
        'metrik_bisnis' => 'bisnis',
        'marketing'     => 'bisnis',
        'sdm'           => 'hr',
        'keuangan'      => 'finance',
        'operasional'   => 'operasional',
    ],

    'daily_report' => [
        // Dipakai untuk menentukan "hari ini" bila user tidak punya cabang. Tidak mengubah zona waktu aplikasi.
        'default_timezone' => 'Asia/Makassar',
        'full_access_roles' => ['superadmin', 'owner', 'ketua', 'direktur_utama', 'direktur_bisnis', 'direktur_operasional'],

        'attachments' => [
            'disk'      => 'local',
            'directory' => 'role-daily-reports',
            'kinds'     => [
                'image'    => ['jpg', 'jpeg', 'png'],
                'document' => ['pdf', 'xlsx', 'docx'],
            ],
            // Pasangan ekstensi => mime yang diterima. Mime dibaca dari isi file, bukan dari nama.
            'mimes' => [
                'jpg'  => ['image/jpeg'],
                'jpeg' => ['image/jpeg'],
                'png'  => ['image/png'],
                'pdf'  => ['application/pdf'],
                'xlsx' => ['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'application/zip'],
                'docx' => ['application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'application/zip'],
            ],
            'max_kb'         => ['image' => 5120, 'document' => 10240],
            'max_per_field'  => 5,
            'max_per_report' => 20,
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | History & Other Settings
    |--------------------------------------------------------------------------
    */
    'history_days' => 30,

    'shift_selection' => [
        'storage_key' => 'daily_report_fo_shift',
        'allow_change_per_day' => true,
    ],

    'metric_display' => [
        'mb_omset'        => ['format' => 'rupiah', 'icon' => '💰', 'label' => 'Omset'],
        'mb_revenue'      => ['format' => 'rupiah', 'icon' => '📈', 'label' => 'Revenue'],
        'mb_jumlah_akad'  => ['format' => 'number', 'icon' => '🤝', 'label' => 'Akad'],
        'mb_nasabah_baru' => ['format' => 'number', 'icon' => '🧑', 'label' => 'Nasabah Baru', 'short' => 'NB'],
        'mb_nasabah_lama' => ['format' => 'number', 'icon' => '👥', 'label' => 'Nasabah Lama', 'short' => 'NL'],
    ],

    'division_weights' => [
        // Bobot antar divisi. Hanya divisi yang punya KPI aktif di role itu yang ikut,
        // dan bobotnya dinormalisasi otomatis.
        'default' => [
            'bisnis'      => 25,
            'hr'          => 25,
            'finance'     => 25,
            'operasional' => 25,
        ],
        // Timpa per role bila perlu, misalnya:
        // 'fo' => ['bisnis' => 50, 'operasional' => 50],
        'roles' => [],
    ],
];
