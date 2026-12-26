<?php

namespace Tests\Unit;

use App\Models\GuideModule;
use App\Models\User;
use App\Services\GuideModuleLibrary;
use App\Support\GuideModuleRoles;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class GuideModuleTest extends TestCase
{
    public function test_staff_and_superadmin_modules_use_existing_private_library_and_permissions(): void
    {
        $library = app(GuideModuleLibrary::class);
        foreach (['staff', 'superadmin'] as $role) {
            $library->publish($role, $this->pdf(), '1.0');
        }
        $staff = $this->user(['staff']);
        $admin = $this->user(['superadmin']);
        $this->actingAs($staff)->get(route('guide-modules.download', 'staff'))->assertOk()->assertDownload('Modul_Pengguna_Staff_v1.0.pdf');
        $this->get(route('guide-modules.download', 'superadmin'))->assertForbidden();
        $this->get(route('guide-modules.admin.index'))->assertForbidden();
        $this->get(route('panduan-sistem.index'))->assertOk()->assertSee('Unduh Modul Staff')->assertDontSee('Unduh Modul Superadmin');
        $this->actingAs($admin)->get(route('guide-modules.download', 'superadmin'))->assertOk()->assertDownload('Modul_Pengguna_Superadmin_v1.0.pdf');
        $this->get(route('guide-modules.download', 'staff'))->assertOk();
        $this->get(route('panduan-sistem.index'))->assertOk()->assertSee('Unduh Modul Superadmin');
        foreach (\App\Support\GuidePdfDocument::ROLES as $role) {
            $library->publish($role, $this->pdf(), '1.0');
        }
        foreach (\App\Support\GuidePdfDocument::ROLES as $role) {
            $this->get(route('guide-modules.download', $role))->assertOk();
        }
        $this->assertSame(9, GuideModule::count());
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        foreach (['0001_01_01_000000_create_users_table.php', '2026_01_12_042648_create_permission_tables.php', '2026_11_15_000001_create_guide_modules_table.php'] as $file) {
            (require database_path('migrations/'.$file))->up();
        }
        Storage::fake('local');
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
        $this->withoutVite();
    }

    private function user(array $roles): User
    {
        $id = User::count() + 1;
        $user = User::create(['name' => 'Contoh '.$id, 'username' => 'contoh'.$id, 'email' => 'contoh'.$id.'@example.test', 'password' => 'password', 'is_active' => true]);
        foreach ($roles as $role) {
            $user->assignRole(Role::findOrCreate($role, 'web'));
        }

        return $user;
    }

    private function pdf(): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('panduan.pdf', "%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\n%%EOF");
    }

    public function test_replacement_updates_only_selected_role_and_removes_old_file(): void
    {
        $library = app(GuideModuleLibrary::class);
        $old = $library->publish('fo', $this->pdf(), '1.0');
        $kadiv = $library->publish('kadiv', $this->pdf(), '1.0');
        $actor = $this->user(['superadmin']);
        $this->actingAs($actor)->post(route('guide-modules.admin.store', 'fo'), ['version' => '1.1', 'file' => $this->pdf()])->assertSessionHasNoErrors()->assertRedirect();
        $new = GuideModule::where('role', 'fo')->first();
        $this->assertSame('1.1', $new->version);
        $this->assertSame($actor->id, $new->uploaded_by);
        Storage::disk('local')->assertMissing($old->file_path);
        Storage::disk('local')->assertExists($new->file_path);
        Storage::disk('local')->assertExists($kadiv->file_path);
        $this->assertSame(9, GuideModule::count());
    }

    public function test_metadata_failure_keeps_old_pdf_and_cleans_candidate(): void
    {
        $library = app(GuideModuleLibrary::class);
        $old = $library->publish('fo', $this->pdf(), '1.0');
        DB::unprepared("CREATE TRIGGER fail_publication BEFORE UPDATE ON guide_modules WHEN NEW.version = '2.0' BEGIN SELECT RAISE(ABORT, 'simulated failure'); END");
        try {
            $library->publish('fo', $this->pdf(), '2.0');
            $this->fail('Expected failure');
        } catch (\Illuminate\Database\QueryException $e) {
            $this->assertStringContainsString('simulated failure', $e->getMessage());
        }
        $this->assertSame($old->file_path, $old->fresh()->file_path);
        $this->assertSame([$old->file_path], Storage::disk('local')->allFiles('guide-modules/fo'));
    }

    public function test_download_is_authenticated_role_scoped_and_always_current(): void
    {
        $library = app(GuideModuleLibrary::class);
        $library->publish('fo', $this->pdf(), '1.0');
        $url = route('guide-modules.download', 'fo');
        $this->get($url)->assertRedirect(route('login'));
        $fo = $this->user(['fo']);
        $this->actingAs($fo)->get($url)->assertOk()->assertDownload('Modul_Pengguna_FO_v1.0.pdf');
        $library->publish('fo', $this->pdf(), '1.1');
        $this->get($url)->assertOk()->assertDownload('Modul_Pengguna_FO_v1.1.pdf');
        $this->get(route('guide-modules.download', 'kadiv'))->assertForbidden();
        $this->get(route('guide-modules.download', 'unknown'))->assertNotFound();
        $this->actingAs($this->user(['manager']))->get($url)->assertForbidden();
        $this->actingAs($this->user(['superadmin']))->get($url)->assertOk();
        $this->get(route('guide-modules.download', 'owner'))->assertNotFound();
    }

    public function test_multi_role_mapping_suppresses_am_for_korwil_and_separates_ketua(): void
    {
        $roles = app(GuideModuleRoles::class);
        $this->assertSame(['korwil' => 'Korwil', 'fo' => 'FO'], $roles->assigned($this->user(['manager', 'korwil', 'fo'])));
        $this->assertSame(['am' => 'AM'], $roles->assigned($this->user(['manager'])));
        $this->assertSame(['ketua' => 'Ketua', 'direktur' => 'Direktur'], $roles->assigned($this->user(['ketua', 'direktur_bisnis', 'direktur_utama'])));
        $this->assertFalse($roles->canDownload($this->user(['korwil', 'manager']), 'am'));
    }

    public function test_only_superadmin_can_manage_and_invalid_upload_keeps_previous(): void
    {
        $old = app(GuideModuleLibrary::class)->publish('fo', $this->pdf(), '1.0');
        $this->actingAs($this->user(['kadiv']))->get(route('guide-modules.admin.index'))->assertForbidden();
        $this->post(route('guide-modules.admin.store', 'fo'), ['version' => '2.0', 'file' => $this->pdf()])->assertForbidden();
        $this->actingAs($this->user(['superadmin']))->get(route('guide-modules.admin.index'))->assertOk()->assertSee('Kelola Modul Panduan');
        foreach ([UploadedFile::fake()->createWithContent('palsu.pdf', 'This is plain text'), UploadedFile::fake()->create('besar.pdf', 20481, 'application/pdf')] as $invalid) {
            $this->post(route('guide-modules.admin.store', 'fo'), ['version' => '2.0', 'file' => $invalid])->assertSessionHasErrors('file');
        }
        $this->post(route('guide-modules.admin.store', 'fo'), ['version' => '../2.0', 'file' => $this->pdf()])->assertSessionHasErrors('version');
        $this->assertSame('1.0', $old->fresh()->version);
        Storage::disk('local')->assertExists($old->file_path);
    }

    public function test_role_cards_include_missing_state_and_hide_other_roles(): void
    {
        $fo = $this->user(['fo']);
        $cards = app(GuideModuleLibrary::class)->cards($fo);
        $this->assertCount(1, $cards);
        $this->assertSame('fo', $cards[0]['role']);
        $this->assertFalse((bool) $cards[0]['available']);
        $module = app(GuideModuleLibrary::class)->publish('fo', $this->pdf(), '1.0');
        Storage::disk('local')->delete($module->file_path);
        $this->actingAs($fo)->get(route('guide-modules.download', 'fo'))->assertNotFound();
        $this->get(route('panduan-sistem.index'))->assertOk()->assertSee('Belum tersedia');
    }

    public function test_new_role_publications_are_downloadable_only_by_their_role_and_directors_share_one_module(): void
    {
        $library = app(GuideModuleLibrary::class);
        foreach (['am', 'korwil', 'direktur'] as $role) {
            $library->publish($role, $this->pdf(), '1.0');
        }
        $bindings = [
            [['manager'], 'am', 'AM'], [['manager', 'korwil'], 'korwil', 'Korwil'],
            [['direktur_utama'], 'direktur', 'Direktur'], [['direktur_bisnis'], 'direktur', 'Direktur'], [['direktur_operasional'], 'direktur', 'Direktur'],
            [['direktur_utama', 'direktur_bisnis', 'direktur_operasional'], 'direktur', 'Direktur'],
        ];
        foreach ($bindings as [$roles,$slot,$label]) {
            $user = $this->user($roles);
            $this->assertCount(1, $library->cards($user));
            $this->actingAs($user)->get(route('guide-modules.download', $slot))->assertOk()->assertDownload('Modul_Pengguna_'.$label.'_v1.0.pdf');
            $this->get(route('panduan-sistem.index'))->assertOk()->assertSee('Unduh Modul '.$label);
        }
        $this->actingAs($this->user(['manager', 'korwil']))->get(route('guide-modules.download', 'am'))->assertForbidden();
        $this->actingAs($this->user(['manager']))->get(route('guide-modules.download', 'korwil'))->assertForbidden();
        $this->actingAs($this->user(['ketua']))->get(route('guide-modules.download', 'direktur'))->assertForbidden();
        $this->assertSame(1, GuideModule::where('role', 'direktur')->count());
    }
}
