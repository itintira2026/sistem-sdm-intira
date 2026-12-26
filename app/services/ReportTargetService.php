<?php

namespace App\Services;

use App\Models\Branch;
use App\Models\ReportTarget;
use App\Models\ReportTemplateItem;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

class ReportTargetService
{
    public function __construct(private ReportTemplateService $templates) {}

    /** Item template yang butuh kolom upload untuk role, bulan, level, dan divisi ini. */
    public function kpiItems(string $role, Carbon $month, string $level, string $divisionKey): Collection
    {
        return ReportTemplateItem::forSubject("role:{$role}")->forMonth($month)
            ->with('field.category')
            ->get()
            ->filter(fn($i) => $i->field
                && $i->field->is_active
                && $i->effective('level') === $level
                && $this->templates->itemDivision($i) === $divisionKey
                && $this->needsUpload($i))
            ->sortBy(fn($i) => $i->field->order)
            ->values();
    }

    public function needsUpload(ReportTemplateItem $item): bool
    {
        // Nilai dihitung otomatis dari laporan harian, tidak diupload
        if ($item->auto_source !== null) {
            return false;
        }

        $isUpload = $item->field?->input_source === 'upload';

        // Item bercakupan bawahan dihitung dari FO di bawahnya, tidak diupload sendiri.
        if ($item->rollup !== 'self') {
            return false;
        }

        return $isUpload || ($item->is_kpi && (bool) $item->effective('formula'));
    }

    /** Kolom file untuk satu item. */
    public function columnsFor(ReportTemplateItem $item): array
    {
        $code = Str::slug($item->field->code, '_');
        $name = $item->field->name;
        $formula = $item->effective('formula');
        $limitFromTemplate = $item->limit_value !== null;
        $cols = [];

        if ($item->field->input_source === 'upload') {
            $cols[] = ['header' => "{$code}_nilai", 'attr' => 'actual', 'kind' => 'number', 'label' => "{$name}: nilai"];
        }

        if (! $item->is_kpi || ! $formula) {
            return $cols;
        }

        switch ($formula) {
            case 'ratio':
                $cols[] = ['header' => "{$code}_target", 'attr' => 'target', 'kind' => 'number', 'label' => "{$name}: target"];
                break;

            case 'cap_actual':
                $cols[] = ['header' => "{$code}_target", 'attr' => 'target', 'kind' => 'number', 'label' => "{$name}: target"];
                $cols[] = ['header' => "{$code}_realisasi", 'attr' => 'actual', 'kind' => 'number', 'label' => "{$name}: realisasi"];
                break;

            case 'threshold':
                if (! $limitFromTemplate) {
                    $cols[] = ['header' => "{$code}_ambang", 'attr' => 'target', 'kind' => 'number', 'label' => "{$name}: ambang"];
                }
                break;

            case 'green_count':
                $cols[] = ['header' => "{$code}_target_hijau", 'attr' => 'target', 'kind' => 'yesno', 'label' => "{$name}: target hijau (ya/tidak)"];
                break;

            case 'pass_fail':
                if (! $limitFromTemplate) {
                    $cols[] = ['header' => "{$code}_batas", 'attr' => 'target', 'kind' => 'number', 'label' => "{$name}: batas lulus"];
                }
                break;
        }

        return $cols;
    }

    /** Ringkasan kelengkapan per kolom untuk ditampilkan di halaman. */
    public function completeness(Collection $items, Carbon $month, string $role, string $level): array
    {
        $subjectIds = $this->subjects($role, $level)->pluck('id');
        $existing = $this->existing($items, $month, $level)
            ->filter(fn($t) => $subjectIds->contains($t->subject_id));

        return $items->map(function ($item) use ($existing, $subjectIds) {
            $rows = $existing->where('field_id', $item->field_id);

            return [
                'item'    => $item,
                'formula' => $item->effective('formula'),
                'total'   => $subjectIds->count(),
                'columns' => array_map(fn($c) => $c + [
                    'filled' => $rows->whereNotNull($c['attr'])->count(),
                ], $this->columnsFor($item)),
            ];
        })->all();
    }

    /** Item KPI di template role + bulan, level ini, milik divisi ini. */
    // public function kpiItems(string $role, Carbon $month, string $level, string $divisionKey): Collection
    // {
    //     return ReportTemplateItem::forSubject("role:{$role}")->forMonth($month)
    //         ->where('is_kpi', true)
    //         ->with('field.category')
    //         ->get()
    //         ->filter(fn($i) => $i->field
    //             && $i->field->is_active
    //             && $i->effective('level') === $level
    //             && $i->effective('formula')
    //             && $this->templates->itemDivision($i) === $divisionKey)
    //         ->sortBy(fn($i) => $i->field->order)
    //         ->values();
    // }

    // /** Kolom file untuk satu item, bergantung pada rumus efektifnya. */
    // public function columnsFor(ReportTemplateItem $item): array
    // {
    //     $code = Str::slug($item->field->code, '_');
    //     $name = $item->field->name;

    //     return match ($item->effective('formula')) {
    //         'ratio' => [
    //             ['header' => "{$code}_target", 'attr' => 'target', 'kind' => 'number', 'label' => "{$name}: target"],
    //         ],
    //         'cap_actual' => [
    //             ['header' => "{$code}_target", 'attr' => 'target', 'kind' => 'number', 'label' => "{$name}: target"],
    //             ['header' => "{$code}_realisasi", 'attr' => 'actual', 'kind' => 'number', 'label' => "{$name}: realisasi"],
    //         ],
    //         'threshold' => [
    //             ['header' => "{$code}_ambang", 'attr' => 'target', 'kind' => 'number', 'label' => "{$name}: ambang"],
    //         ],
    //         'green_count' => [
    //             ['header' => "{$code}_target_hijau", 'attr' => 'target', 'kind' => 'yesno', 'label' => "{$name}: target hijau (ya/tidak)"],
    //         ],
    //         'pass_fail' => [
    //             ['header' => "{$code}_batas", 'attr' => 'target', 'kind' => 'number', 'label' => "{$name}: batas lulus"],
    //         ],
    //         default => [],
    //     };
    // }

    /** header => [field_id, attr, kind, label, header] */
    public function columnMap(Collection $items): array
    {
        $map = [];

        foreach ($items as $item) {
            foreach ($this->columnsFor($item) as $col) {
                $map[$col['header']] = $col + ['field_id' => $item->field_id];
            }
        }

        return $map;
    }

    /** Subjek yang dicantumkan di template: user ber-role, atau cabang aktif. */
    public function subjects(string $role, string $level): Collection
    {
        if ($level === 'branch') {
            return Branch::where('is_active', true)->orderBy('name')->get();
        }

        return User::role($role)->where('is_active', true)
            ->when($role === 'manager', fn($q) => $q->whereDoesntHave(
                'roles',
                fn($r) => $r->where('name', 'korwil')
            ))
            ->orderBy('name')->get();
    }

    /** Target yang sudah tersimpan, kunci "field_id:subject_id". */
    public function existing(Collection $items, Carbon $month, string $level): Collection
    {
        return ReportTarget::where('period_month', $month->toDateString())
            ->where('subject_type', $level)
            ->whereIn('field_id', $items->pluck('field_id'))
            ->get()
            ->keyBy(fn($t) => $t->field_id . ':' . $t->subject_id);
    }

    /** @return array{0:array,1:array} [headings, rows] untuk file template. */
    public function templateSheet(Collection $items, Carbon $month, string $role, string $level): array
    {
        $columns = array_values($this->columnMap($items));

        $headings = array_merge(
            $level === 'branch' ? ['kode_cabang', 'nama_cabang', 'bulan', 'catatan'] : ['username', 'nama', 'bulan', 'catatan'],
            array_column($columns, 'header')
        );

        $existing = $this->existing($items, $month, $level);
        $rows = [];

        foreach ($this->subjects($role, $level) as $subject) {
            // $row = [$level === 'branch' ? $subject->code : $subject->username, $subject->name, $month->format('Y-m')];

            $note = $existing->filter(fn($t) => (int) $t->subject_id === (int) $subject->id)
                ->pluck('note')->filter()->first();

            $row = [
                $level === 'branch' ? $subject->code : $subject->username,
                $subject->name,
                $month->format('Y-m'),
                $note,
            ];

            foreach ($columns as $col) {
                $saved = $existing->get($col['field_id'] . ':' . $subject->id);
                $value = $saved?->{$col['attr']};

                if ($value !== null) {
                    $value = $col['kind'] === 'yesno'
                        ? ((float) $value > 0 ? 'ya' : 'tidak')
                        : (float) $value;
                }

                $row[] = $value;
            }

            $rows[] = $row;
        }

        return [$headings, $rows];
    }

    /** Ringkasan kelengkapan per item untuk ditampilkan di halaman. */
    // public function completeness(Collection $items, Carbon $month, string $role, string $level): array
    // {
    //     $subjectIds = $this->subjects($role, $level)->pluck('id');
    //     $existing = $this->existing($items, $month, $level)
    //         ->filter(fn($t) => $subjectIds->contains($t->subject_id));

    //     return $items->map(function ($item) use ($existing, $subjectIds) {
    //         $rows = $existing->where('field_id', $item->field_id);

    //         return [
    //             'item'          => $item,
    //             'formula'       => $item->effective('formula'),
    //             'columns'       => $this->columnsFor($item),
    //             'total'         => $subjectIds->count(),
    //             'filled_target' => $rows->whereNotNull('target')->count(),
    //             'filled_actual' => $rows->whereNotNull('actual')->count(),
    //             'green_no'      => $rows->filter(fn($t) => $t->target !== null && (float) $t->target <= 0)->count(),
    //         ];
    //     })->all();
    // }
}
