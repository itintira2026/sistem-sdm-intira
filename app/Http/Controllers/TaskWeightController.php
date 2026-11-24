<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\PersonalTaskWeightService;
use App\Services\ReportTemplateService;
use App\Services\TaskAssignmentPermissionService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class TaskWeightController extends Controller
{
    public function __construct(private PersonalTaskWeightService $weights, private TaskAssignmentPermissionService $permissions) {}

    private function context(Request $request, User $user): \Carbon\Carbon
    {
        $actor = Auth::user();
        if (app(\App\Services\TaskDelegationService::class)->isDelegate($actor)) {
            $request->validate(['month'=>'required|date_format:Y-m','division_scope'=>'required|integer|exists:divisions,id']);
            $month = app(ReportTemplateService::class)->month($request->input('month'));
            app(\App\Services\TaskDelegationService::class)->authorize($actor, $month, (int)$request->division_scope, collect([$user]));
            return $month;
        }
        abort_unless($actor->hasRole('superadmin') || ($actor->hasRole('kadiv') && $this->permissions->canAssign($actor, $user)), 403, 'Anda tidak berwenang mengatur bobot personal orang ini.');
        $request->validate(['month' => 'nullable|date_format:Y-m']);

        return app(ReportTemplateService::class)->month($request->input('month'));
    }

    public function edit(Request $request, User $user)
    {
        $month = $this->context($request, $user);
        $assignments = $this->weights->assignments($user, Auth::user(), $month, false, $request->integer('division_scope') ?: null);
        $budgets = $this->weights->budgets($user, Auth::user(), $month, $assignments, $request->integer('division_scope') ?: null);

        return view('tasks.weight-reinput', ['targetUser' => $user, 'month' => $month, 'assignments' => $assignments, 'budgets' => $budgets,
            'delegatedWeights' => app(\App\Services\TaskDelegationService::class)->isDelegate(Auth::user()), 'divisionScope'=>$request->integer('division_scope') ?: null,
            'editable' => app(ReportTemplateService::class)->isMonthEditable(Auth::user(), $month)]);
    }

    public function update(Request $request, User $user)
    {
        $month = $this->context($request, $user);
        abort_unless(app(ReportTemplateService::class)->isMonthEditable(Auth::user(), $month), 403, 'Bulan lewat hanya dapat diubah Superadmin.');
        $data = $request->validate(['weights' => 'required|array', 'weights.*' => 'required|numeric|decimal:0,2|min:0|max:100',
            'targets' => 'nullable|array', 'targets.*' => 'nullable|numeric|min:0']);
        $this->weights->save($user, Auth::user(), $month, $data['weights'], $data['targets'] ?? [], $request->integer('division_scope') ?: null);

        return redirect()->route('tasks.weight-reinput', ['user' => $user->id, 'month' => $month->format('Y-m'), 'division_scope'=>$request->integer('division_scope') ?: null])->with('success', 'Bobot personal dan target tersimpan. Penerima lain tetap memakai bobotnya masing-masing.');
    }
}
