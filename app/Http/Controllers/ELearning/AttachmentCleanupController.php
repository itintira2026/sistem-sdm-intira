<?php

namespace App\Http\Controllers\ELearning;

use App\Http\Controllers\Controller;
use App\Services\ELearning\AttachmentCleanupService;
use Illuminate\Http\Request;

class AttachmentCleanupController extends Controller
{
    public function __construct(private readonly AttachmentCleanupService $cleanup) {}

    public function index(Request $request)
    {
        abort_unless($request->user()->hasRole('superadmin'), 403);

        return view('e-learning.cleanup.index', [
            'files' => $this->cleanup->inventory(),
        ]);
    }

    public function purge(Request $request)
    {
        abort_unless($request->user()->hasRole('superadmin'), 403);
        $validated = $request->validate([
            'paths' => ['required', 'array', 'min:1', 'max:200'],
            'paths.*' => ['required', 'string', 'max:500'],
        ]);
        $result = $this->cleanup->purge($validated['paths']);

        return redirect()->route('superadmin.e-learning-lampiran.index')->with(
            'success',
            count($result['deleted']).' file dihapus; '.count($result['skipped']).' file dilewati karena sudah tidak eligible atau gagal dihapus.'
        );
    }
}
