<?php

namespace App\Http\Controllers;

use App\Models\ReportTemplateItem;
use App\Models\User;
use App\Services\ReportTemplateService;
use App\Services\Template\WeightRule;
use App\Services\UserTemplateService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class UserTemplateController extends Controller
{
    private const KINDS = ['staff' => 'Staff', 'kadiv' => 'Kadiv'];

    public function __construct(
        private ReportTemplateService $templates,
        private UserTemplateService $users,
        private WeightRule $weights,
    ) {}

    public function index(Request $request)
    {
        $viewer = Auth::user();
        $kinds = $this->users->kindsFor($viewer);

        abort_if(empty($kinds), 403, 'Anda tidak memiliki orang yang templatenya dapat Anda susun.');

        $kind = in_array($request->input('kind'), $kinds, true) ? $request->input('kind') : $kinds[0];
        $subjects = $this->users->subjects($viewer, $kind);
        $subject = $subjects->firstWhere('id', (int) $request->input('user_id')) ?? $subjects->first();
        $month = $this->templates->month($request->input('month'));

        $items = ReportTemplateItem::forSubject($this->users->subjectKey($subject))->forMonth($month)
            ->get()->keyBy('field_id');

        $divisionKey = $this->users->scoreDivision($subject);

        return view('user-templates.index', [
            'kinds'         => collect($kinds)->mapWithKeys(fn($k) => [$k => self::KINDS[$k]])->all(),
            'kind'          => $kind,
            'subjects'      => $subjects,
            'subject'       => $subject,
            'month'         => $month,
            // 'fields'        => $this->users->selectableFields(),
            'fields'        => $this->users->selectableFields($subject, $items->keys()->all()),
            'items'         => $items,
            'editable'      => $this->templates->isMonthEditable($viewer, $month),
            'isSuperadmin'  => $viewer->hasRole('superadmin'),
            'divisionLabel' => $subject->division?->name ?? config("daily_report_fo.score_divisions.{$divisionKey}") ?? ucfirst($divisionKey),
            'draftCount'    => $items->whereNull('activated_at')->count(),
            'activeCount'   => $items->whereNotNull('activated_at')->count(),
        ]);
    }

    public function save(Request $request)
    {
        [$subject, $month] = $this->context($request);

        if (! $this->templates->isMonthEditable(Auth::user(), $month)) {
            return $this->back($subject, $month)->with('error', 'Template bulan yang sudah lewat tidak bisa diubah.');
        }

        $subjectKey = $this->users->subjectKey($subject);
        $divisionKey = $this->users->scoreDivision($subject);
        // $fields = $this->users->selectableFields();
        // $existing = ReportTemplateItem::forSubject($subjectKey)->forMonth($month)->get()->keyBy('field_id');
        $existing = ReportTemplateItem::forSubject($subjectKey)->forMonth($month)->get()->keyBy('field_id');
        $fields = $this->users->selectableFields($subject, $existing->keys()->all());
        $input = $request->input('items', []);
        $formulas = config('daily_report_fo.user_template_formulas', []);
        $pick = fn($value, array $allowed) => in_array($value, $allowed, true) ? $value : null;

        $plan = [];
        $errors = [];

        foreach ($fields as $field) {
            $item = $existing->get($field->id);

            if ($item && $item->isActivated()) {
                continue; // terkunci
            }

            $row = $input[$field->id] ?? [];

            if (empty($row['use'])) {
                $plan[] = ['delete', $item, $field, null];
                continue;
            }

            $isKpi = ! empty($row['kpi']);
            $weight = null;

            if ($isKpi && isset($row['weight']) && $row['weight'] !== '') {
                if (! is_numeric($row['weight']) || $row['weight'] < 0 || $row['weight'] > 100) {
                    $errors[] = "{$field->name}: bobot harus angka 0 sampai 100.";
                    continue;
                }

                $weight = round((float) $row['weight'], 2);
            }

            $limitValue = null;

            if (isset($row['limit']) && $row['limit'] !== '') {
                if (! is_numeric($row['limit']) || $row['limit'] < 0) {
                    $errors[] = "{$field->name}: batas harus angka 0 atau lebih.";
                    continue;
                }

                $limitValue = (float) $row['limit'];
            }

            $formula = $pick($row['formula'] ?? null, $formulas);
            $effective = $formula ?? $field->formula;
            $autoSource = ($row['auto_source'] ?? '') === 'attendance' ? 'attendance' : null;

            if ($isKpi && ! in_array($effective, $formulas, true)) {
                $errors[] = "{$field->name}: field KPI wajib punya rumus Rasio, Ambang, atau Lulus/gagal.";
                continue;
            }

            if ($autoSource && (! $isKpi || $effective !== 'ratio' || $field->input_type !== 'number')) {
                $errors[] = "{$field->name}: kepatuhan otomatis hanya untuk item KPI bertipe angka dengan rumus Rasio.";
                continue;
            }

            $rollup = $pick($row['rollup'] ?? null, ['self', 'all']) ?? 'self';
            $limitMode = $pick($row['limit_mode'] ?? null, ['absolute', 'percent_of']) ?? 'absolute';
            $baseId = $limitMode === 'percent_of' ? ((int) ($row['limit_base'] ?? 0) ?: null) : null;
            $collect = $pick($row['collect_mode'] ?? null, ['sum', 'latest']);

            if ($limitMode === 'percent_of') {
                if ($limitValue !== null && ! $baseId) {
                    $errors[] = "{$field->name}: pilih field pembanding untuk batas persen.";
                    continue;
                }

                if ($baseId) {
                    $baseUsed = ! empty($input[$baseId]['use']) || ($existing->get($baseId)?->isActivated() ?? false);
                    $baseRollup = $input[$baseId]['rollup'] ?? ($existing->get($baseId)?->rollup ?? 'self');

                    if (! $baseUsed) {
                        $errors[] = "{$field->name}: field pembanding harus dipakai di template ini juga (centang Pakai).";
                        continue;
                    }

                    if ($baseRollup !== $rollup) {
                        $errors[] = "{$field->name}: field pembanding harus memakai cakupan yang sama.";
                        continue;
                    }
                }
            }

            if ($rollup === 'all' && in_array($effective, ['threshold', 'pass_fail'], true) && $limitValue === null) {
                $errors[] = "{$field->name}: cakupan seluruh FO wajib punya batas.";
                continue;
            }

            if ($field->input_source === 'daily' && $rollup !== 'self') {
                $errors[] = "{$field->name}: isian laporan harian hanya bisa memakai cakupan Data sendiri.";
                continue;
            }

            $plan[] = ['save', $item, $field, [
                'is_kpi'              => $isKpi,
                'weight'              => $weight,
                'formula'             => $formula,
                'direction'           => $pick($row['direction'] ?? null, ['higher_better', 'lower_better']),
                'limit_value'         => $limitValue,
                'limit_mode'          => $limitMode,
                'limit_base_field_id' => $baseId,
                'level'               => 'user',
                'collect_mode'        => $collect,
                'rollup'              => $rollup,
                'auto_source'         => $autoSource,
                'score_division'      => $divisionKey,
            ]];
        }

        if ($errors) {
            return $this->back($subject, $month)->withErrors($errors);
        }

        DB::transaction(function () use ($plan, $subjectKey, $month) {
            foreach ($plan as [$action, $item, $field, $data]) {
                if ($action === 'delete') {
                    $item?->delete();
                } elseif ($item) {
                    $item->update($data);
                } else {
                    ReportTemplateItem::create($data + [
                        'subject_key'  => $subjectKey,
                        'period_month' => $month->toDateString(),
                        'field_id'     => $field->id,
                        'created_by'   => Auth::id(),
                    ]);
                }
            }
        });

        return $this->back($subject, $month)->with('success', 'Draf template tersimpan. Klik Aktifkan agar berlaku.');
    }

    public function activate(Request $request)
    {
        [$subject, $month] = $this->context($request);

        if (! $this->templates->isMonthEditable(Auth::user(), $month)) {
            return $this->back($subject, $month)->with('error', 'Template bulan yang sudah lewat tidak bisa diaktifkan.');
        }

        $query = ReportTemplateItem::forSubject($this->users->subjectKey($subject))->forMonth($month);

        if ((clone $query)->whereNull('activated_at')->count() === 0) {
            return $this->back($subject, $month)->with('error', 'Tidak ada draf yang bisa diaktifkan.');
        }

        $kpiWeights = (clone $query)->where('is_kpi', true)->get()->pluck('weight')->all();

        $composition = app(\App\Services\KpiCompositionService::class)->settings($this->users->subjectKey($subject), $month)->get($this->users->scoreDivision($subject));
        $message = $composition
            ? ((in_array(null, $kpiWeights, true) || abs(array_sum($kpiWeights) - (100 - $composition->task_percent)) > 0.000001) ? 'Total bobot asli KPI Hasil harus ' . (100 - $composition->task_percent) . '%.' : null)
            : $this->weights->check($kpiWeights);
        if ($message) return $this->back($subject, $month)->with('error', $message);

        $count = (clone $query)->whereNull('activated_at')
            ->update(['activated_at' => now(), 'activated_by' => Auth::id()]);

        return $this->back($subject, $month)->with('success', "{$count} item diaktifkan dan terkunci untuk bulan ini.");
    }

    public function copy(Request $request)
    {
        [$subject, $month] = $this->context($request);

        if (! $this->templates->isMonthEditable(Auth::user(), $month)) {
            return $this->back($subject, $month)->with('error', 'Template bulan yang sudah lewat tidak bisa diubah.');
        }

        $subjectKey = $this->users->subjectKey($subject);
        // $selectable = $this->users->selectableFields()->keys();
        $selectable = $this->users->selectableFields($subject)->keys();
        $existingIds = ReportTemplateItem::forSubject($subjectKey)->forMonth($month)->pluck('field_id');

        $source = ReportTemplateItem::forSubject($subjectKey)->forMonth($month->copy()->subMonth())
            ->whereIn('field_id', $selectable)
            ->whereNotIn('field_id', $existingIds)
            ->get();

        foreach ($source as $item) {
            ReportTemplateItem::create([
                'subject_key'         => $subjectKey,
                'period_month'        => $month->toDateString(),
                'field_id'            => $item->field_id,
                'is_kpi'              => $item->is_kpi,
                'weight'              => $item->weight,
                'formula'             => $item->formula,
                'direction'           => $item->direction,
                'limit_value'         => $item->limit_value,
                'limit_mode'          => $item->limit_mode,
                'limit_base_field_id' => $item->limit_base_field_id,
                'level'               => 'user',
                'collect_mode'        => $item->collect_mode,
                'rollup'              => $item->rollup,
                'auto_source'         => $item->auto_source,
                'score_division'      => $this->users->scoreDivision($subject),
                'created_by'          => Auth::id(),
            ]);
        }

        $message = $source->isEmpty()
            ? 'Tidak ada item bulan lalu yang bisa disalin.'
            : "{$source->count()} item disalin sebagai draf. Periksa lalu klik Aktifkan.";

        return $this->back($subject, $month)->with($source->isEmpty() ? 'error' : 'success', $message);
    }

    public function reopen(Request $request)
    {
        abort_unless(Auth::user()->hasRole('superadmin'), 403, 'Hanya superadmin yang dapat membuka kunci template.');

        [$subject, $month] = $this->context($request);

        $count = ReportTemplateItem::forSubject($this->users->subjectKey($subject))->forMonth($month)
            ->whereNotNull('activated_at')
            ->update(['activated_at' => null, 'activated_by' => null]);

        return $this->back($subject, $month)->with('success', "{$count} item dibuka kuncinya (kembali jadi draf).");
    }

    // ---------------------------------------------------------

    /** @return array{0:User,1:Carbon} */
    private function context(Request $request): array
    {
        $subject = User::with('division')->findOrFail((int) $request->input('user_id'));

        abort_unless($this->users->canManage(Auth::user(), $subject), 403, 'Anda tidak berwenang menyusun template orang ini.');

        $month = $this->templates->month($request->input('month'));
        if (!$request->isMethod('GET')) app(\App\Services\KpiCompositionService::class)->assertEditable($month);
        return [$subject, $month];
    }

    private function back(User $subject, Carbon $month)
    {
        return redirect()->route('user-templates.index', [
            'kind'    => $this->users->kindOf($subject),
            'user_id' => $subject->id,
            'month'   => $month->format('Y-m'),
        ]);
    }
}
