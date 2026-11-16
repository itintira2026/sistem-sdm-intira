<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Presensi;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class AttendanceSubmissionTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        $this->travelTo(now()->setDate(2026, 11, 15)->setTime(9, 0));
        (require database_path('migrations/0001_01_01_000000_create_users_table.php'))->up();
        Schema::create('branches', function (Blueprint $table) {
            $table->id(); $table->string('name'); $table->string('code');
            $table->string('timezone'); $table->double('latitude'); $table->double('longitude');
            $table->boolean('is_active')->default(true); $table->timestamps();
        });
        Schema::create('branch_users', function (Blueprint $table) {
            $table->id(); $table->unsignedBigInteger('branch_id'); $table->unsignedBigInteger('user_id');
            $table->boolean('is_manager')->default(false); $table->boolean('is_active')->default(true); $table->timestamps();
        });
        Schema::create('presensis', function (Blueprint $table) {
            $table->id(); $table->unsignedBigInteger('user_id'); $table->unsignedBigInteger('branch_id');
            $table->date('tanggal'); $table->string('status'); $table->time('jam');
            $table->string('photo'); $table->string('photo_outfit')->nullable();
            $table->string('wilayah'); $table->integer('jarak'); $table->string('keterangan'); $table->timestamps();
        });
        Schema::create('closing_cabangs', function (Blueprint $table) {
            $table->id(); $table->unsignedBigInteger('presensi_id');
            $table->string('kategori'); $table->string('foto'); $table->timestamps();
        });
        $branch = Branch::create(['name' => 'Cabang Uji', 'code' => 'TEST', 'timezone' => 'WIB',
            'latitude' => -6.2, 'longitude' => 106.816, 'is_active' => true]);
        $user = User::create(['name' => 'Pengguna Uji', 'username' => 'attendance-test',
            'email' => 'attendance@example.test', 'password' => 'password', 'is_active' => true]);
        $user->branches()->attach($branch->id, ['is_manager' => false, 'is_active' => true]);
        $this->actingAs($user);
        Storage::fake('public');
    }

    private function payload(string $photo, string $status = 'CHECK_IN'): array
    {
        return ['status' => $status, 'latitude' => -6.2, 'longitude' => 106.816, 'photo' => $photo];
    }

    private function cameraPhoto(): string
    {
        // Actual canvas.toDataURL('image/jpeg', 0.8) from Chrome's synthetic camera.
        return 'data:image/jpeg;base64,'.base64_encode(file_get_contents(__DIR__.'/../Fixtures/attendance-camera.jpg'));
    }

    public function test_camera_photo_passes_http_middleware_and_all_four_attendance_actions(): void
    {
        foreach (['CHECK_IN', 'ISTIRAHAT_OUT', 'ISTIRAHAT_IN', 'CHECK_OUT'] as $index => $status) {
            $this->travel(1)->minutes();
            $payload = $this->payload($this->cameraPhoto(), $status);
            if ($status === 'CHECK_IN') {
                $payload['photo_outfit'] = UploadedFile::fake()->image('outfit.jpg', 80, 100);
            }
            if ($status === 'CHECK_OUT') {
                $payload['kategori'] = ['laci'];
                $payload['foto'] = [UploadedFile::fake()->image('closing.png', 100, 80)];
            }
            $this->from(route('absensi.index'))->post(route('absensi.store'), $payload)
                ->assertRedirect(route('absensi.index'))->assertSessionHasNoErrors()
                ->assertSessionHas('success')->assertSessionMissing('error');
            $record = Presensi::latest('id')->firstOrFail();
            $this->assertSame($status, $record->status);
            $this->assertSame($index + 1, Presensi::count());
            $image = getimagesizefromstring(Storage::disk('public')->get($record->photo));
            $this->assertSame('image/webp', $image['mime']);
            $this->assertSame(480, $image[0]);
            if ($status === 'CHECK_IN') {
                Storage::disk('public')->assertExists($record->photo_outfit);
            }
            if ($status === 'CHECK_OUT') {
                Storage::disk('public')->assertExists($record->closingCabangs()->firstOrFail()->foto);
            }
        }
    }

    public function test_check_out_can_follow_check_in_without_a_break(): void
    {
        foreach (['CHECK_IN', 'CHECK_OUT'] as $status) {
            $this->travel(1)->minutes();
            $this->post(route('absensi.store'), $this->payload($this->cameraPhoto(), $status))
                ->assertSessionHas('success')->assertSessionMissing('error');
        }
        $this->assertSame(['CHECK_IN', 'CHECK_OUT'], Presensi::orderBy('id')->pluck('status')->all());
    }

    public static function unreadablePhotos(): array
    {
        return [
            'empty canvas' => ['data:,'],
            'invalid base64' => ['data:image/jpeg;base64,%%broken%%'],
            'empty base64' => ['data:image/jpeg;base64,'],
            'base64 containing text' => ['data:image/jpeg;base64,'.base64_encode('not an image')],
            'truncated jpeg' => ['data:image/jpeg;base64,'.base64_encode("\xff\xd8\xff\xe0\x00\x10JFIF\x00")],
            'color string instead of image' => [base64_encode('red')],
        ];
    }

    #[DataProvider('unreadablePhotos')]
    public function test_unreadable_camera_photo_returns_to_form_without_writing_attendance(string $photo): void
    {
        $this->from(route('absensi.index'))->post(route('absensi.store'), $this->payload($photo))
            ->assertRedirect(route('absensi.index'))
            ->assertSessionHas('error', 'Foto kamera tidak dapat dibaca. Silakan ambil foto ulang lalu coba lagi.');
        $this->assertSame(0, Presensi::count());
        $this->assertSame([], Storage::disk('public')->allFiles());
        // A fresh capture can be submitted after the failed attempt.
        $this->post(route('absensi.store'), $this->payload($this->cameraPhoto()))->assertSessionHas('success');
        $this->assertSame(1, Presensi::count());
    }

    public function test_radius_and_duplicate_check_in_rules_still_apply(): void
    {
        $payload = $this->payload($this->cameraPhoto());
        $payload['latitude'] = -7;
        $this->post(route('absensi.store'), $payload)->assertSessionHas('error');
        $this->assertSame(0, Presensi::count());
        $this->post(route('absensi.store'), $this->payload($this->cameraPhoto()))->assertSessionHas('success');
        $this->post(route('absensi.store'), $this->payload($this->cameraPhoto()))
            ->assertSessionHas('error', 'Anda sudah CHECK IN hari ini.');
        $this->assertSame(1, Presensi::count());
    }
}
