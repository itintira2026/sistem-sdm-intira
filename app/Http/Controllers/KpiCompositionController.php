<?php

namespace App\Http\Controllers;

use App\Models\KpiComposition;
use App\Models\User;
use App\Services\KpiCompositionService;
use App\Services\KpiCompositionAccess;
use App\Services\ReportTemplateService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class KpiCompositionController extends Controller
{
    private function context(Request $request): array
    {
        $data = $request->validate(['month' => 'nullable|date_format:Y-m', 'role' => 'nullable|in:fo,manager,korwil,staff,kadiv', 'user_id' => 'nullable|integer|exists:users,id', 'division' => 'nullable|string']);
        $actor = Auth::user();
        $access = app(KpiCompositionAccess::class);
        $roles = $access->roles($actor);
        abort_unless($roles, 403);
        $role = $data['role'] ?? array_key_first($roles);
        abort_unless(array_key_exists($role, $roles), 403, 'Jabatan ini tidak dapat diatur oleh peran Anda.');
        $templates = app(ReportTemplateService::class);
        $division = null;
        $person = null;
        $people = $access->people($actor, $role);
        if (in_array($role, ['staff', 'kadiv'], true)) {
            $person = isset($data['user_id']) ? User::with(['roles', 'division'])->findOrFail($data['user_id']) : $people->first();
            if ($person) {
                abort_unless($access->canManagePerson($actor, $person, $role), 403, 'Orang ini berada di luar jabatan atau cakupan yang dapat Anda atur.');
                $division = app(\App\Services\UserTemplateService::class)->scoreDivision($person);
                abort_unless($division, 422);
            } else {
                abort_unless($request->isMethod('GET'), 422, 'Tidak ada orang aktif yang dapat diatur untuk jabatan ini.');
            }
        } else {
            $division = $actor->hasRole('superadmin') ? ($data['division'] ?? array_key_first(config('daily_report_fo.score_divisions'))) : $templates->divisionKeyFor($actor);
            abort_unless($division && array_key_exists($division, config('daily_report_fo.score_divisions')), 403);
        }
        $month = $templates->month($data['month'] ?? null);
        $subject = in_array($role, ['staff', 'kadiv'], true) && ! $person ? null : app(KpiCompositionService::class)->subject($role, $person);

        return compact('role', 'person', 'division', 'month', 'subject', 'roles', 'people');
    }

    public function index(Request $request)
    {
        $context = $this->context($request);
        $context['setting'] = $context['subject'] === null ? null
            : app(KpiCompositionService::class)->settings($context['subject'], $context['month'])->get($context['division']);

        return view('kpi-compositions.index', $context);
    }

    public function save(Request $request)
    {
        ['division' => $division, 'month' => $month, 'subject' => $subject] = $this->context($request);
        $data = $request->validate(['task_percent' => 'required|numeric|decimal:0,2|min:0|max:100']);
        abort_unless(app(ReportTemplateService::class)->isMonthEditable(Auth::user(), $month), 403);
        app(KpiCompositionService::class)->assertEditable($month);
        KpiComposition::updateOrCreate(['subject_key' => $subject, 'period_month' => $month, 'division' => $division], $data + ['updated_by' => Auth::id()]);

        return back()->with('success', 'Komposisi tersimpan. Sesuaikan total bobot asli Tugas dan Hasil dengan komposisi ini.');
    }
}
