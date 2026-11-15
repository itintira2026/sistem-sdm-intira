<?php

namespace App\Http\Controllers;

use App\Models\GuideModule;
use App\Services\GuideModuleLibrary;
use App\Support\GuideModuleRoles;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class GuideModuleController extends Controller
{
    public function index(GuideModuleLibrary $library)
    {
        return view('guide-modules.index', ['modules' => $library->catalog(), 'installed' => $library->installed()]);
    }

    public function store(Request $request, string $role, GuideModuleLibrary $library)
    {
        abort_unless(array_key_exists($role, GuideModuleRoles::LABELS), 404);
        $data = $request->validate(['file' => 'required|file', 'version' => 'required|string|max:24']);
        try {
            $library->publish($role, $request->file('file'), $data['version'], $request->user()->id);
        } catch (ValidationException $e) {
            throw $e;
        } catch (\Throwable $e) {
            report($e);

            return back()->withErrors(['file' => 'Modul belum dapat disimpan. Coba lagi; modul sebelumnya tetap tersedia.'])->withInput($request->only('version'));
        }

        return back()->with('success', 'Modul '.GuideModuleRoles::LABELS[$role].' versi '.$data['version'].' berhasil diterbitkan.');
    }

    public function download(Request $request, string $role, GuideModuleRoles $roles, GuideModuleLibrary $library)
    {
        abort_unless(array_key_exists($role, GuideModuleRoles::LABELS), 404);
        abort_unless($roles->canDownload($request->user(), $role), 403);
        abort_unless($library->installed(), 404, 'Modul PDF belum tersedia.');
        $module = GuideModule::where('role', $role)->firstOrFail();
        abort_unless($module->file_path && Storage::disk('local')->exists($module->file_path), 404, 'Modul PDF belum tersedia.');

        return Storage::disk('local')->download($module->file_path, $module->downloadName(), [
            'Content-Type' => 'application/pdf', 'Cache-Control' => 'private, no-store, max-age=0', 'Pragma' => 'no-cache',
        ]);
    }
}
