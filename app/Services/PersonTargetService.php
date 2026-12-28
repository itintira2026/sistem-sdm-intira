<?php

namespace App\Services;

use App\Models\ReportTarget;
use App\Models\ReportTemplateItem;
use Carbon\Carbon;
use Illuminate\Support\Collection;

class PersonTargetService
{
    public function __construct(private ReportTargetService $targets) {}

    /** @return array<int,array<int,ReportTemplateItem>> [userId => item yang butuh kolom upload] */
    public function itemsByUser(Collection $subjects, Carbon $month): array
    {
        $keys = $subjects->mapWithKeys(fn($u) => ["user:{$u->id}" => $u->id]);

        if ($keys->isEmpty()) {
            return [];
        }

        $items = ReportTemplateItem::whereIn('subject_key', $keys->keys()->all())
            ->forMonth($month)
            ->with('field')
            ->get()
            ->filter(fn($i) => $i->field && $i->field->is_active && $this->targets->needsUpload($i));

        $result = [];

        foreach ($items as $item) {
            $result[$keys[$item->subject_key]][] = $item;
        }

        return $result;
    }

    /** @return array<int,array<string,array>> [userId][header] => kolom (header, attr, kind, label, field_id) */
    public function columnsByUser(array $itemsByUser): array
    {
        $out = [];

        foreach ($itemsByUser as $userId => $items) {
            foreach ($items as $item) {
                foreach ($this->targets->columnsFor($item) as $col) {
                    $out[$userId][$col['header']] = $col + ['field_id' => $item->field_id];
                }
            }
        }

        return array_filter($out);
    }

    /** @return array<int,string> header gabungan semua orang, urut kemunculan */
    public function unionHeaders(array $columnsByUser): array
    {
        $headers = [];

        foreach ($columnsByUser as $cols) {
            foreach (array_keys($cols) as $header) {
                $headers[$header] = true;
            }
        }

        return array_keys($headers);
    }

    /** @return array{0:array,1:array} [headings, rows] untuk file template */
    public function templateSheet(Collection $subjects, array $columnsByUser, Carbon $month): array
    {
        $headers = $this->unionHeaders($columnsByUser);
        $existing = $this->existing($columnsByUser, $month);
        $rows = [];

        foreach ($subjects as $user) {
            $cols = $columnsByUser[$user->id] ?? null;

            if (! $cols) {
                continue;
            }

            $row = [$user->username, $user->name, $month->format('Y-m')];

            foreach ($headers as $header) {
                $col = $cols[$header] ?? null;

                if (! $col) {
                    $row[] = '';
                    continue;
                }

                $value = $existing->get($col['field_id'] . ':' . $user->id)?->{$col['attr']};

                if ($value !== null) {
                    $value = $col['kind'] === 'yesno' ? ((float) $value > 0 ? 'ya' : 'tidak') : (float) $value;
                }

                $row[] = $value;
            }

            $rows[] = $row;
        }

        return [array_merge(['username', 'nama', 'bulan', 'catatan'], $headers), $rows];
    }

    /** @return array<int,array{filled:int,total:int,missing:array<int,string>}> */
    public function completeness(array $columnsByUser, Carbon $month): array
    {
        $existing = $this->existing($columnsByUser, $month);
        $out = [];

        foreach ($columnsByUser as $userId => $cols) {
            $missing = [];

            foreach ($cols as $header => $col) {
                $saved = $existing->get($col['field_id'] . ':' . $userId);

                if (! $saved || $saved->{$col['attr']} === null) {
                    $missing[] = $header;
                }
            }

            $out[$userId] = ['filled' => count($cols) - count($missing), 'total' => count($cols), 'missing' => $missing];
        }

        return $out;
    }

    private function existing(array $columnsByUser, Carbon $month): Collection
    {
        if (empty($columnsByUser)) {
            return collect();
        }

        $fieldIds = collect($columnsByUser)->flatMap(fn($cols) => array_column($cols, 'field_id'))->unique()->values();

        return ReportTarget::where('period_month', $month->toDateString())
            ->where('subject_type', 'user')
            ->whereIn('subject_id', array_keys($columnsByUser))
            ->whereIn('field_id', $fieldIds)
            ->get()
            ->keyBy(fn($t) => $t->field_id . ':' . $t->subject_id);
    }
}
