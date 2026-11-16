<?php

// Decode synthetic Chrome captures using the same installed GD driver as attendance.
require __DIR__.'/../../vendor/autoload.php';

$manager = new Intervention\Image\ImageManager(new Intervention\Image\Drivers\Gd\Driver());
$files = glob(__DIR__.'/../../storage/framework/testing/attendance-review/camera-*.jpg');
if (!$files) {
    throw new RuntimeException('Run verify-browser.mjs first.');
}
foreach ($files as $file) {
    $image = $manager->read(file_get_contents($file), Intervention\Image\Decoders\BinaryImageDecoder::class);
    $webp = (string) $image->toWebp(75);
    $result = getimagesizefromstring($webp);
    if (!$result || $result['mime'] !== 'image/webp' || $result[0] !== 480) {
        throw new RuntimeException('Invalid converted camera photo.');
    }
    echo 'PASS '.basename($file).' -> WebP '.$result[0].'x'.$result[1].PHP_EOL;
}
