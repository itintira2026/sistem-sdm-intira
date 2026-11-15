<?php

namespace App\Services;

use App\Models\GuideModule;
use App\Models\User;
use App\Support\GuideModuleRoles;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Symfony\Component\HttpFoundation\File\File;

class GuideModuleLibrary
{
    public function __construct(private GuideModuleRoles $roles) {}

    public function installed(): bool
    {
        return Schema::hasTable('guide_modules');
    }

    public function cards(User $user): array
    {
        return $this->catalog($this->roles->assigned($user));
    }

    public function catalog(?array $labels = null): array
    {
        $labels ??= GuideModuleRoles::LABELS;
        $records = $this->installed() ? GuideModule::with('uploader')->whereIn('role', array_keys($labels))->get()->keyBy('role') : collect();
        $disk = Storage::disk('local');
        $cards = [];
        foreach ($labels as $role => $label) {
            $module = $records->get($role);
            $cards[] = ['role' => $role, 'label' => $label, 'module' => $module,
                'available' => $module?->file_path && $disk->exists($module->file_path)];
        }

        return $cards;
    }

    /** The same atomic replacement is used by admin uploads and initial publication. */
    public function publish(string $role, File $file, string $version, ?int $actorId = null): GuideModule
    {
        abort_unless(array_key_exists($role, GuideModuleRoles::LABELS), 404);
        Validator::make(['file' => $file, 'version' => $version], [
            'file' => 'required|file|mimes:pdf|mimetypes:application/pdf|max:20480',
            'version' => ['required', 'string', 'max:24', 'regex:/\A[A-Za-z0-9][A-Za-z0-9._-]*\z/'],
        ], ['file.max' => 'PDF maksimal 20 MB.', 'file.mimes' => 'Unggah berkas PDF yang valid.',
            'file.mimetypes' => 'Unggah berkas PDF yang valid.', 'version.regex' => 'Gunakan versi seperti 1.0 atau 1.1 tanpa spasi.'])->validate();
        if (file_get_contents($file->getPathname(), false, null, 0, 5) !== '%PDF-') {
            throw ValidationException::withMessages(['file' => 'Isi berkas bukan PDF yang valid.']);
        }
        if (! $this->installed()) {
            throw new RuntimeException('Penyimpanan modul belum dipasang. Jalankan migrasi modul panduan.');
        }

        $disk = Storage::disk('local');
        $path = 'guide-modules/'.$role.'/'.Str::uuid().'.pdf';
        try {
            $stored = $disk->putFileAs('guide-modules/'.$role, $file, basename($path));
            if (! $stored) {
                throw new RuntimeException('PDF gagal disimpan.');
            }
            [$module, $oldPath] = DB::transaction(function () use ($role, $file, $version, $actorId, $path) {
                $module = GuideModule::where('role', $role)->lockForUpdate()->firstOrFail();
                $oldPath = $module->file_path;
                $name = $file instanceof UploadedFile ? $file->getClientOriginalName() : $file->getFilename();
                $module->fill(['file_path' => $path, 'original_name' => mb_substr(basename(str_replace('\\', '/', $name)), 0, 255),
                    'version' => $version, 'file_size' => $file->getSize(), 'uploaded_by' => $actorId, 'published_at' => now()])->save();

                return [$module, $oldPath];
            });
        } catch (\Throwable $e) {
            $disk->delete($path);
            throw $e;
        }

        // A cleanup failure must never delete the new, already committed publication.
        if ($oldPath && $oldPath !== $path) {
            try {
                $disk->delete($oldPath);
            } catch (\Throwable $e) {
                report($e);
            }
        }

        return $module;
    }
}
