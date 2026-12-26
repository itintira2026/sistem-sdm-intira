<?php

namespace App\Http\Controllers;

use App\Models\TaskEntry;
use App\Services\TaskValidationService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Part D2 — Halaman "Perlu Saya Cek" (bulk check/tolak + alasan).
 * Query exclude has_weight=false (self-record gak pernah masuk antrian ini).
 *
 * CATATAN PERFORMA: canCheck() dicek per-baris di PHP (bukan translasi ke
 * SQL WHERE), karena logic-nya (role + cabang/divisi dinamis) susah
 * diterjemahkan jadi query tunggal.
 */
class TaskCheckQueueController extends Controller
{
    public function index(TaskValidationService $validationService)
    {
        return redirect()->route('task-approve-queue.index');
    }

    public function bulkCheck(Request $request, TaskValidationService $validationService)
    {
        $user = Auth::user();

        $validated = $request->validate([
            'entry_ids' => 'required|array|min:1',
            'entry_ids.*' => 'exists:task_entries,id',
            'result' => 'required|in:checked,rejected',
            'reason' => 'nullable|string|max:500',
        ]);

        if ($validated['result'] === 'rejected' && empty($validated['reason'])) {
            return back()->with('error', 'Alasan wajib diisi kalau menolak.');
        }

        $entries = TaskEntry::with(['taskAssignee.task', 'taskAssignee.user'])
            ->whereIn('id', $validated['entry_ids'])
            ->get();

        $results = $validationService->bulkCheck($user, $entries, $validated['result'], $validated['reason'] ?? null);

        $successCount = collect($results)->where('success', true)->count();
        $failCount = collect($results)->where('success', false)->count();

        return back()->with('success', "{$successCount} entry berhasil diproses" . ($failCount > 0 ? ", {$failCount} gagal." : "."));
    }
}
