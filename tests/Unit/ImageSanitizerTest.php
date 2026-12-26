<?php

namespace Tests\Unit;

use App\Services\Daily\ImageSanitizer;
use PHPUnit\Framework\TestCase;

class ImageSanitizerTest extends TestCase
{
    private ImageSanitizer $s;

    /** @var array<int,string> */
    private array $temp = [];

    protected function setUp(): void
    {
        parent::setUp();

        if (! function_exists('imagecreatetruecolor')) {
            $this->markTestSkipped('GD tidak tersedia.');
        }

        $this->s = new ImageSanitizer();
    }

    protected function tearDown(): void
    {
        foreach ($this->temp as $path) {
            @unlink($path);
        }

        parent::tearDown();
    }

    private function make(string $type, int $w, int $h): string
    {
        $im = imagecreatetruecolor($w, $h);
        imagefill($im, 0, 0, imagecolorallocate($im, 200, 50, 50));

        $path = tempnam(sys_get_temp_dir(), 'kpi');
        $type === 'png' ? imagepng($im, $path) : imagejpeg($im, $path);

        return $this->temp[] = $path;
    }

    public function test_jpeg_diproses_ulang(): void
    {
        $r = $this->s->clean($this->make('jpg', 100, 80), 'image/jpeg');

        $this->assertNotNull($r);
        $this->assertSame('jpg', $r['ext']);
        $this->assertSame(IMAGETYPE_JPEG, getimagesizefromstring($r['data'])[2]);
    }

    public function test_png_diproses_ulang(): void
    {
        $r = $this->s->clean($this->make('png', 100, 80), 'image/png');

        $this->assertNotNull($r);
        $this->assertSame('png', $r['ext']);
        $this->assertSame(IMAGETYPE_PNG, getimagesizefromstring($r['data'])[2]);
    }

    public function test_gambar_besar_diperkecil_proporsional(): void
    {
        $r = $this->s->clean($this->make('jpg', 3000, 2000), 'image/jpeg');
        $size = getimagesizefromstring($r['data']);

        $this->assertSame(1920, $size[0]);
        $this->assertSame(1280, $size[1]);
    }

    public function test_isi_tidak_cocok_dengan_tipe_ditolak(): void
    {
        $this->assertNull($this->s->clean($this->make('png', 50, 50), 'image/jpeg'));
        $this->assertNull($this->s->clean($this->make('jpg', 50, 50), 'image/png'));
    }

    public function test_bukan_gambar_ditolak(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'kpi');
        file_put_contents($path, '<?php echo 1;');
        $this->temp[] = $path;

        $this->assertNull($this->s->clean($path, 'image/jpeg'));
        $this->assertNull($this->s->clean('/tidak/ada.jpg', 'image/jpeg'));
    }
}
