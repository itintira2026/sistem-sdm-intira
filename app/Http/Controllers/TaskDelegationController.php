<?php

namespace App\Http\Controllers;

use App\Models\TaskDelegation;
use App\Models\User;
use App\Services\TaskDelegationService;
use Carbon\Carbon;
use Illuminate\Http\Request;

class TaskDelegationController extends Controller
{
    public function store(Request $request, TaskDelegationService $service)
    {
        $data = $request->validate(['korwil_id' => 'required|integer|exists:users,id', 'month' => 'required|date_format:Y-m']);
        $service->issue($request->user(), User::findOrFail($data['korwil_id']), Carbon::parse($data['month'].'-01')->startOfMonth());
        return back()->with('success', 'Delegasi tugas dan bobot FO berhasil diberikan.');
    }

    public function destroy(Request $request, TaskDelegation $delegation, TaskDelegationService $service)
    {
        $service->revoke($request->user(), $delegation);
        return back()->with('success', 'Delegasi dicabut. Tugas dan laporan lama tetap tersimpan.');
    }
}
