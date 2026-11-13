<?php

namespace App\Services\Daily;

/** Memproses ulang gambar: dekode lalu simpan ulang, sehingga muatan tersembunyi dan metadata hilang. */
final class ImageSanitizer
{
    private const MAX_SIDE = 1920;
    private const MAX_PIXELS = 40_000_000;

    /** @return array{data:string,mime:string,ext:string}|null null = bukan gambar valid */
    public function clean(string $path, string $mime): ?array
    {
        if (! function_exists('imagecreatefromstring') || ! is_file($path)) {
            return null;
        }

        $raw = @file_get_contents($path);
        $info = $raw === false ? false : @getimagesizefromstring($raw);

        if ($info === false || $info[0] < 1 || $info[1] < 1 || $info[0] * $info[1] > self::MAX_PIXELS) {
            return null;
        }

        $isPng = $mime === 'image/png';

        // Isi file harus cocok dengan tipe yang diklaim
        if (($isPng && $info[2] !== IMAGETYPE_PNG) || (! $isPng && $info[2] !== IMAGETYPE_JPEG)) {
            return null;
        }

        $image = @imagecreatefromstring($raw);

        if ($image === false) {
            return null;
        }

        if (! $isPng) {
            $image = $this->orient($image, $path);
        }

        $w = imagesx($image);
        $h = imagesy($image);

        if (max($w, $h) > self::MAX_SIDE) {
            $scale = self::MAX_SIDE / max($w, $h);
            $resized = imagescale($image, max(1, (int) round($w * $scale)), max(1, (int) round($h * $scale)));

            if ($resized !== false) {
                $image = $resized;
            }
        }

        ob_start();

        if ($isPng) {
            imagealphablending($image, false);
            imagesavealpha($image, true);
            imagepng($image, null, 6);
        } else {
            imagejpeg($image, null, 82);
        }

        $data = (string) ob_get_clean();

        if ($data === '') {
            return null;
        }

        return [
            'data' => $data,
            'mime' => $isPng ? 'image/png' : 'image/jpeg',
            'ext'  => $isPng ? 'png' : 'jpg',
        ];
    }

    private function orient(\GdImage $image, string $path): \GdImage
    {
        if (! function_exists('exif_read_data')) {
            return $image;
        }

        $exif = @exif_read_data($path);
        $angle = match ($exif['Orientation'] ?? 1) {
            3 => 180,
            6 => -90,
            8 => 90,
            default => 0,
        };

        if ($angle === 0) {
            return $image;
        }

        $rotated = imagerotate($image, $angle, 0);

        return $rotated === false ? $image : $rotated;
    }
}
