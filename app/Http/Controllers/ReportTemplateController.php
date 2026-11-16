<?php

namespace App\Http\Controllers;

use App\Models\ReportField;
use App\Models\ReportTemplateItem;
use App\Services\ReportTemplateService;
use App\Support\TemplateCatalog;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class ReportTemplateController extends Controller
{
    private const ROLES = ['fo' => 'FO', 'manager' => 'AM', 'korwil' => 'Korwil'];

    public function __construct(private ReportTemplateService $service) {}

    public function index(Request $request)
    {
        $user = Auth::user();
        [$role, $month, $divisionKey] = $this->context($request);

        $items = ReportTemplateItem::forSubject("role:{$role}")->forMonth($month)
            ->get()->keyBy('field_id');
        $fields = TemplateCatalog::ordered($this->divisionFields($divisionKey, $items->keys()->all()), $items);

        $divisionItems = $items->filter(fn ($i) => $fields->has($i->field_id));

        return view('report-templates.index', [
            'roles' => self::ROLES,
            'role' => $role,
            'month' => $month,
            'divisionKey' => $divisionKey,
            'divisions' => config('daily_report_fo.score_divisions'),
            'fields' => $fields,
            'items' => $items,
            'editable' => $this->service->isMonthEditable($user, $month),
            'isSuperadmin' => $user->hasRole('superadmin'),
            'draftCount' => $divisionItems->whereNull('activated_at')->count(),
            'activeCount' => $divisionItems->whereNotNull('activated_at')->count(),
        ]);
    }

    public function save(Request $request)
    {
        $user = Auth::user();
        [$role, $month, $divisionKey] = $this->context($request);

        if (! $this->service->isMonthEditable($user, $month)) {
            return $this->redirectBack($role, $month, $divisionKey)
                ->with('error', 'Template bulan yang sudah lewat tidak bisa diubah.');
        }

        $subjectKey = "role:{$role}";
        $existing = ReportTemplateItem::forSubject($subjectKey)->forMonth($month)->get()->keyBy('field_id');
        $fields = $this->divisionFields($divisionKey, $existing->keys()->all());
        $input = $request->input('items', []);
        TemplateCatalog::assertAvailable($input, $existing);
        $priorities = TemplateCatalog::priorities($request, $fields, $existing);

        $formulas = array_keys(config('daily_report_fo.formulas', []));
        $pick = fn ($value, array $allowed) => in_array($value, $allowed, true) ? $value : null;

        // Pass 1: susun rencana dan kumpulkan error, belum menulis apa pun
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

            $limitMode = $pick($row['limit_mode'] ?? null, ['absolute', 'percent_of']) ?? 'absolute';
            $baseId = (int) ($row['limit_base'] ?? 0) ?: null;

            if ($limitMode === 'percent_of') {
                if ($limitValue !== null && ! $baseId) {
                    $errors[] = "{$field->name}: pilih field pembanding untuk batas persen.";

                    continue;
                }

                $baseUsed = ! empty($input[$baseId]['use'])
                    || ($existing->get($baseId)?->isActivated() ?? false);

                if ($baseId && ! $baseUsed) {
                    $errors[] = "{$field->name}: field pembanding harus dipakai di template ini juga (centang Pakai).";

                    continue;
                }
            } else {
                $baseId = null;
            }

            $effectiveFormula = $pick($row['formula'] ?? null, $formulas) ?? $field->formula;

            if (in_array($field->input_source, ['upload', 'daily'], true) && $effectiveFormula === 'cap_actual') {
                $errors[] = "{$field->name}: field berumber upload tidak bisa memakai rumus batasi-realisasi.";

                continue;
            }

            $rollupValue = $pick($row['rollup'] ?? null, ['self', 'managed', 'all']) ?? 'self';

            if ($field->input_source === 'daily' && $rollupValue !== 'self') {
                $errors[] = "{$field->name}: isian laporan harian hanya bisa memakai cakupan Data sendiri.";

                continue;
            }

            if ($isKpi && $effectiveFormula === 'green_count') {
                $errors[] = "{$field->name}: rumus Hitung cabang hijau belum didukung. Pakai Rasio, dengan jumlah cabang hijau sebagai angkanya.";

                continue;
            }

            if (
                $rollupValue !== 'self'
                && in_array($effectiveFormula, ['threshold', 'pass_fail'], true)
                && $limitValue === null
            ) {
                $errors[] = "{$field->name}: cakupan bawahan wajib punya batas (tidak ada upload untuk cakupan ini).";

                continue;
            }

            $autoSource = $pick($row['auto_source'] ?? null, array_keys(config('daily_report_fo.auto_sources', [])));

            if ($autoSource === 'attendance') {
                if (! in_array($role, ['manager', 'korwil'], true)) {
                    $errors[] = "{$field->name}: sumber otomatis kepatuhan hanya untuk template AM dan Korwil.";

                    continue;
                }

                if (! $isKpi || $effectiveFormula !== 'ratio' || $rollupValue !== 'self' || $field->input_type !== 'number') {
                    $errors[] = "{$field->name}: kepatuhan otomatis hanya untuk item KPI bertipe angka dengan rumus Rasio dan cakupan Data sendiri.";

                    continue;
                }
            }

            $data = [
                'is_kpi' => $isKpi,
                'weight' => $weight,
                'limit_value' => $limitValue,
                'limit_mode' => $limitMode,
                'limit_base_field_id' => $baseId,
                'rollup' => $pick($row['rollup'] ?? null, ['self', 'managed', 'all']) ?? 'self',
                'auto_source' => $autoSource,
                'formula' => $pick($row['formula'] ?? null, $formulas),
                'level' => $pick($row['level'] ?? null, ['user', 'branch']),
                'collect_mode' => $pick($row['collect_mode'] ?? null, ['sum', 'latest']),
                'direction' => $pick($row['direction'] ?? null, ['higher_better', 'lower_better']),
            ];

            if ($data['is_kpi'] && ! ($data['formula'] ?? $field->formula)) {
                $errors[] = "{$field->name}: field KPI wajib punya rumus (isi di master field atau pilih rumus di sini).";

                continue;
            }

            $plan[] = ['save', $item, $field, $data];
        }

        if ($errors) {
            return $this->redirectBack($role, $month, $divisionKey)->withErrors($errors);
        }

        // Pass 2: tulis
        DB::transaction(function () use ($plan, $subjectKey, $month, $user, $priorities) {
            foreach ($plan as [$action, $item, $field, $data]) {
                if ($action === 'save' && isset($priorities[$field->id])) {
                    $data['selection_priority'] = $priorities[$field->id];
                }
                if ($action === 'delete') {
                    $item?->delete();
                } elseif ($item) {
                    $item->update($data);
                } else {
                    ReportTemplateItem::create($data + [
                        'subject_key' => $subjectKey,
                        'period_month' => $month->toDateString(),
                        'field_id' => $field->id,
                        'created_by' => $user->id,
                    ]);
                }
            }
        });

        $saved = ReportTemplateItem::forSubject($subjectKey)->forMonth($month)->whereIn('field_id', $fields->keys())->get();
        $composition = app(\App\Services\KpiCompositionService::class)->settings($subjectKey, $month)->get($divisionKey);

        return $this->redirectBack($role, $month, $divisionKey)
            ->with(\App\Support\KpiTemplateStatus::feedback($saved, $composition ? (float) $composition->task_percent : null));
    }

    public function activate(Request $request)
    {
        $user = Auth::user();
        [$role, $month, $divisionKey] = $this->context($request);

        if (! $this->service->isMonthEditable($user, $month)) {
            return $this->redirectBack($role, $month, $divisionKey)
                ->with('error', 'Template bulan yang sudah lewat tidak bisa diaktifkan.');
        }

        $existingIds = ReportTemplateItem::forSubject("role:{$role}")->forMonth($month)->pluck('field_id')->all();
        $fieldIds = $this->divisionFields($divisionKey, $existingIds)->keys();

        $kpiItems = ReportTemplateItem::forSubject("role:{$role}")->forMonth($month)
            ->whereIn('field_id', $fieldIds)->where('is_kpi', true)->get();

        $weighted = $kpiItems->whereNotNull('weight');
        $compositionSetting = app(\App\Services\KpiCompositionService::class)->settings("role:{$role}", $month)->get($divisionKey);
        if ($compositionSetting && $weighted->count() !== $kpiItems->count()) {
            return $this->redirectBack($role, $month, $divisionKey)->with('error', 'Isi bobot asli semua item KPI Hasil sesuai komposisi.');
        }

        if ($weighted->isNotEmpty()) {
            if ($weighted->count() !== $kpiItems->count()) {
                return $this->redirectBack($role, $month, $divisionKey)
                    ->with('error', 'Sebagian field KPI sudah berbobot dan sebagian belum. Isi bobot semua field KPI, atau kosongkan semuanya.');
            }

            $total = round((float) $weighted->sum('weight'), 2);

            $composition = app(\App\Services\KpiCompositionService::class)->settings("role:{$role}", $month)->get($divisionKey);
            $expected = $composition ? 100 - $composition->task_percent : 100;
            if (abs($total - $expected) > ($composition ? 0.000001 : 0.01)) {
                return $this->redirectBack($role, $month, $divisionKey)
                    ->with('error', "Total bobot KPI Hasil harus {$expected}%. Sekarang {$total}%.");
            }
        }

        $count = ReportTemplateItem::forSubject("role:{$role}")->forMonth($month)
            ->whereIn('field_id', $fieldIds)
            ->whereNull('activated_at')
            ->update(['activated_at' => now(), 'activated_by' => $user->id]);

        if ($count === 0) {
            return $this->redirectBack($role, $month, $divisionKey)
                ->with('error', 'Tidak ada draf yang bisa diaktifkan.');
        }

        return $this->redirectBack($role, $month, $divisionKey)
            ->with('success', "{$count} item diaktifkan dan terkunci untuk bulan ini.");
    }

    public function copy(Request $request)
    {
        $user = Auth::user();
        [$role, $month, $divisionKey] = $this->context($request);

        if (! $this->service->isMonthEditable($user, $month)) {
            return $this->redirectBack($role, $month, $divisionKey)
                ->with('error', 'Template bulan yang sudah lewat tidak bisa diubah.');
        }

        $subjectKey = "role:{$role}";
        $previous = ReportTemplateItem::forSubject($subjectKey)->forMonth($month->copy()->subMonth())->with('field')->get();
        $fields = $this->divisionFields($divisionKey, $previous->pluck('field_id')->all());
        $existingIds = ReportTemplateItem::forSubject($subjectKey)->forMonth($month)->pluck('field_id');

        $candidates = $previous->whereIn('field_id', $fields->keys())->whereNotIn('field_id', $existingIds);
        $source = TemplateCatalog::copyable($candidates, $existingIds);

        foreach ($source as $item) {
            ReportTemplateItem::create([
                'subject_key' => $subjectKey,
                'period_month' => $month->toDateString(),
                'field_id' => $item->field_id,
                'is_kpi' => $item->is_kpi,
                'weight' => $item->weight,
                'limit_value' => $item->limit_value,
                'limit_mode' => $item->limit_mode,
                'limit_base_field_id' => $item->limit_base_field_id,
                'rollup' => $item->rollup,
                'auto_source' => $item->auto_source,
                'level' => $item->level,
                'collect_mode' => $item->collect_mode,
                'formula' => $item->formula,
                'direction' => $item->direction,
                'score_division' => $item->score_division,
                'created_by' => $user->id,
                'selection_priority' => $item->selection_priority,
            ]);
        }

        $message = $source->isEmpty()
            ? 'Tidak ada item bulan lalu yang bisa disalin.'
            : "{$source->count()} item disalin sebagai draf. Periksa lalu klik Aktifkan.";

        return $this->redirectBack($role, $month, $divisionKey)
            ->with($source->isEmpty() ? 'error' : 'success', $message)
            ->with('warning', TemplateCatalog::copyWarning($candidates->count() - $source->count()));
    }

    public function reopen(Request $request)
    {
        abort_unless(Auth::user()->hasRole('superadmin'), 403, 'Hanya superadmin yang dapat membuka kunci template.');

        [$role, $month, $divisionKey] = $this->context($request);

        $existingIds = ReportTemplateItem::forSubject("role:{$role}")->forMonth($month)->pluck('field_id')->all();
        $count = ReportTemplateItem::forSubject("role:{$role}")->forMonth($month)
            ->whereIn('field_id', $this->divisionFields($divisionKey, $existingIds)->keys())
            ->whereNotNull('activated_at')
            ->update(['activated_at' => null, 'activated_by' => null]);

        return $this->redirectBack($role, $month, $divisionKey)
            ->with('success', "{$count} item dibuka kuncinya (kembali jadi draf).");
    }

    // ---------------------------------------------------------
    // Helpers
    // ---------------------------------------------------------

    /** @return array{0:string,1:Carbon,2:string} */
    private function context(Request $request): array
    {
        $user = Auth::user();

        $role = $request->input('role', 'fo');
        abort_unless(array_key_exists($role, self::ROLES), 404);

        $month = $this->service->month($request->input('month'));

        if ($user->hasRole('superadmin')) {
            $divisionKey = $request->input('division', 'bisnis');
            abort_unless(array_key_exists($divisionKey, config('daily_report_fo.score_divisions')), 404);
        } else {
            $divisionKey = $this->service->kadivDivisionKey($user);
            abort_unless($divisionKey, 403, 'Divisi Anda tidak memiliki bagian template.');
        }

        if (! $request->isMethod('GET')) {
            app(\App\Services\KpiCompositionService::class)->assertEditable($month);
        }

        return [$role, $month, $divisionKey];
    }

    /** Field aktif yang termasuk divisi ini, dikunci dengan id. */
    private function divisionFields(string $divisionKey, array $includeFieldIds = [])
    {
        return ReportField::active()->inCatalog($includeFieldIds)->ordered()->with('category')->get()
            // ->filter(fn($f) => $this->service->fieldDivision($f) === $divisionKey)
            ->filter(fn ($f) => $this->service->belongsToDivision($f, $divisionKey))
            ->keyBy('id');
    }

    private function redirectBack(string $role, Carbon $month, string $divisionKey)
    {
        return redirect()->route('report-templates.index', [
            'role' => $role,
            'month' => $month->format('Y-m'),
            'division' => $divisionKey,
        ]);
    }
}
