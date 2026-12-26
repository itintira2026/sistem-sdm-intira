<?php

namespace Tests\Unit;

use App\Services\Daily\UploadPolicy;
use PHPUnit\Framework\TestCase;

class UploadPolicyTest extends TestCase
{
    private function policy(): UploadPolicy
    {
        return new UploadPolicy([
            'kinds' => ['image' => ['jpg', 'jpeg', 'png'], 'document' => ['pdf', 'xlsx', 'docx']],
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
        ]);
    }

    public function test_gambar_valid_lolos(): void
    {
        $this->assertNull($this->policy()->check('foto.jpg', 'image/jpeg', 1_000_000, 'image'));
        $this->assertNull($this->policy()->check('FOTO.JPG', 'image/jpeg', 1_000_000, 'image'));
    }

    public function test_dokumen_valid_lolos_termasuk_mime_zip(): void
    {
        $this->assertNull($this->policy()->check('laporan.pdf', 'application/pdf', 2_000_000, 'document'));
        $this->assertNull($this->policy()->check('data.xlsx', 'application/zip', 2_000_000, 'document'));
    }

    public function test_php_menyamar_sebagai_gambar_ditolak(): void
    {
        $this->assertNotNull($this->policy()->check('shell.php.jpg', 'image/jpeg', 1000, 'image'));
        $this->assertNotNull($this->policy()->check('shell.jpg.php', 'image/jpeg', 1000, 'any'));
    }

    public function test_svg_dan_html_ditolak(): void
    {
        $this->assertNotNull($this->policy()->check('a.svg', 'image/svg+xml', 1000));
        $this->assertNotNull($this->policy()->check('a.html', 'text/html', 1000));
        $this->assertNotNull($this->policy()->check('.htaccess', 'text/plain', 1000));
    }

    public function test_mime_tidak_cocok_ekstensi_ditolak(): void
    {
        $this->assertSame(
            'Isi file tidak sesuai dengan ekstensinya.',
            $this->policy()->check('a.jpg', 'text/html', 1000)
        );
    }

    public function test_batas_ukuran(): void
    {
        $max = 5120 * 1024;

        $this->assertNull($this->policy()->check('a.jpg', 'image/jpeg', $max, 'image'));
        $this->assertNotNull($this->policy()->check('a.jpg', 'image/jpeg', $max + 1, 'image'));
    }

    public function test_file_kosong_dan_tanpa_ekstensi_ditolak(): void
    {
        $this->assertSame('File kosong.', $this->policy()->check('a.jpg', 'image/jpeg', 0));
        $this->assertSame('File harus punya ekstensi.', $this->policy()->check('readme', 'text/plain', 10));
    }

    public function test_jenis_field_dibatasi(): void
    {
        $this->assertNotNull($this->policy()->check('a.pdf', 'application/pdf', 1000, 'image'));
        $this->assertNull($this->policy()->check('a.pdf', 'application/pdf', 1000, 'any'));
        $this->assertNotNull($this->policy()->check('a.jpg', 'image/jpeg', 1000, 'document'));
    }

    public function test_batas_jumlah(): void
    {
        $p = $this->policy();

        $this->assertNull($p->withinLimits(4, 10, 1));
        $this->assertSame('Maksimal 5 file per field.', $p->withinLimits(5, 10, 1));
        $this->assertSame('Maksimal 20 file per laporan.', $p->withinLimits(0, 20, 1));
    }

    public function test_nama_dibersihkan(): void
    {
        $p = $this->policy();

        $this->assertSame('pass wd_script_.jpg', $p->sanitizeName('../../etc/pass wd<script>.jpg'));
        $this->assertSame('foto.png', $p->sanitizeName('C:\\Users\\x\\foto.png'));
        $this->assertSame('rahasia.pdf', $p->sanitizeName('.rahasia.pdf'));
    }

    public function test_nama_di_disk_acak_dan_ekstensi_kecil(): void
    {
        $p = $this->policy();
        $a = $p->storedName('JPG');

        $this->assertMatchesRegularExpression('/^[0-9a-f]{32}\.jpg$/', $a);
        $this->assertNotSame($a, $p->storedName('JPG'));
    }
}
