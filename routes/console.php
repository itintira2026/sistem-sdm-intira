<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('guide-modules:build {--role=* : fo, kadiv, am, korwil, direktur, staff, superadmin; kosong untuk semua} {--module-version=1.1} {--publish : Terbitkan hasil ke perpustakaan modul lokal}', function () {
    $version = $this->option('module-version');
    if (! preg_match('/\A[A-Za-z0-9][A-Za-z0-9._-]{0,23}\z/', $version)) {
        $this->error('Versi tidak valid.');

        return 1;
    }
    $roles = $this->option('role') ?: \App\Support\GuidePdfDocument::ROLES;
    if (array_diff($roles, \App\Support\GuidePdfDocument::ROLES)) {
        $this->error('Sumber PDF tersedia untuk fo, kadiv, am, korwil, direktur, staff, dan superadmin.');

        return 1;
    }
    foreach (array_unique($roles) as $role) {
        $result = app(\App\Support\GuidePdfDocument::class)->build($role, $version, base_path('docs/modul-pengguna/output'));
        $this->info($result['path'].' | '.$result['pages'].' halaman | '.number_format($result['bytes'] / 1048576, 2).' MB');
        if ($this->option('publish')) {
            app(\App\Services\GuideModuleLibrary::class)->publish($role, new \Symfony\Component\HttpFoundation\File\File($result['path']), $version);
            $this->info('Modul '.$role.' diterbitkan.');
        }
    }

    return 0;
})->purpose('Bangun PDF panduan per role dari sumber dan gambar yang disimpan di repository');
