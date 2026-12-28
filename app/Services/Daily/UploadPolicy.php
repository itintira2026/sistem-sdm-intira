<?php

namespace App\Services\Daily;

/** Aturan unggah lampiran. Murni: memeriksa metadata, tidak menyentuh file atau database. */
final class UploadPolicy
{
    private const DANGEROUS = [
        'php',
        'phtml',
        'phar',
        'php3',
        'php4',
        'php5',
        'php7',
        'pht',
        'exe',
        'dll',
        'bat',
        'cmd',
        'com',
        'sh',
        'msi',
        'jar',
        'vbs',
        'ps1',
        'js',
        'mjs',
        'html',
        'htm',
        'xhtml',
        'svg',
        'xml',
        'jsp',
        'asp',
        'aspx',
        'cgi',
        'pl',
        'py',
        'rb',
        'xlsm',
        'docm',
        'pptm',
        'zip',
        'rar',
        '7z',
        'htaccess',
    ];

    /**
     * @param array{kinds:array<string,array<int,string>>,mimes:array<string,array<int,string>>,max_kb:array<string,int>,max_per_field:int,max_per_report:int} $rules
     */
    public function __construct(private array $rules) {}

    public function extension(string $name): string
    {
        return strtolower(pathinfo($this->baseName($name), PATHINFO_EXTENSION));
    }

    public function kind(string $extension): ?string
    {
        foreach ($this->rules['kinds'] as $kind => $extensions) {
            if (in_array($extension, $extensions, true)) {
                return $kind;
            }
        }

        return null;
    }

    /** @return string|null pesan error, atau null kalau lolos */
    public function check(string $originalName, string $mime, int $sizeBytes, string $allowedKind = 'any'): ?string
    {
        $name = $this->baseName($originalName);

        if ($name === '') {
            return 'Nama file tidak valid.';
        }

        if ($sizeBytes <= 0) {
            return 'File kosong.';
        }

        $parts = explode('.', strtolower($name));

        if (count($parts) < 2) {
            return 'File harus punya ekstensi.';
        }

        foreach (array_slice($parts, 1) as $part) {
            if (in_array($part, self::DANGEROUS, true)) {
                return "Nama file mengandung ekstensi yang tidak diizinkan ({$part}).";
            }
        }

        $ext = end($parts);
        $kind = $this->kind($ext);

        if ($kind === null) {
            return 'Tipe file tidak diizinkan. Yang diterima: ' . implode(', ', $this->allExtensions()) . '.';
        }

        if ($allowedKind !== 'any' && $kind !== $allowedKind) {
            return $allowedKind === 'image'
                ? 'Field ini hanya menerima gambar (jpg, png).'
                : 'Field ini hanya menerima dokumen (pdf, xlsx, docx).';
        }

        if (! in_array(strtolower($mime), $this->rules['mimes'][$ext] ?? [], true)) {
            return 'Isi file tidak sesuai dengan ekstensinya.';
        }

        $maxKb = (int) ($this->rules['max_kb'][$kind] ?? 0);

        if ($sizeBytes > $maxKb * 1024) {
            return 'Ukuran maksimal ' . round($maxKb / 1024, 1) . ' MB.';
        }

        return null;
    }

    public function withinLimits(int $existingInField, int $existingInReport, int $adding): ?string
    {
        if ($existingInField + $adding > $this->rules['max_per_field']) {
            return "Maksimal {$this->rules['max_per_field']} file per field.";
        }

        if ($existingInReport + $adding > $this->rules['max_per_report']) {
            return "Maksimal {$this->rules['max_per_report']} file per laporan.";
        }

        return null;
    }

    /** Nama untuk tampilan saja. Nama di disk selalu acak (storedName). */
    public function sanitizeName(string $name): string
    {
        $name = $this->baseName($name);
        $name = preg_replace('/[^\p{L}\p{N}\s._()\-]/u', '_', $name) ?? '';
        $name = preg_replace('/\s+/', ' ', $name) ?? '';
        $name = ltrim(trim($name), '.');

        $ext = pathinfo($name, PATHINFO_EXTENSION);
        $stem = pathinfo($name, PATHINFO_FILENAME);

        if (mb_strlen($stem) > 100) {
            $stem = mb_substr($stem, 0, 100);
        }

        return $ext !== '' ? "{$stem}.{$ext}" : $stem;
    }

    public function storedName(string $extension): string
    {
        return bin2hex(random_bytes(16)) . '.' . strtolower($extension);
    }

    /** @return array<int,string> */
    public function allExtensions(): array
    {
        return array_merge(...array_values($this->rules['kinds']));
    }

    private function baseName(string $name): string
    {
        return trim(basename(str_replace(['\\', "\0"], ['/', ''], $name)));
    }
}
