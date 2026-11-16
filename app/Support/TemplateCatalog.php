<?php

namespace App\Support;

use App\Models\ReportField;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/** Catalog selection/presentation only. Does not alter effective scoring settings. */
class TemplateCatalog
{
    public static function ordered(Collection $fields, Collection $items): Collection
    {
        return $fields->sortBy(function ($field) use ($items) {
            $item = $items->get($field->id);

            return [
                $item ? ($item->is_kpi ? 0 : 1) : 2,
                -($item?->selection_priority ?? 0),
                $field->order ?? 0,
                $field->id,
            ];
        });
    }

    /** Reject stale forms that attempt to add an archived field to a new template. */
    public static function assertAvailable(array $input, Collection $existing): void
    {
        $newIds = collect($input)->filter(fn ($row) => is_array($row) && ! empty($row['use']))
            ->keys()->diff($existing->keys());
        if ($newIds->isNotEmpty() && ReportField::whereIn('id', $newIds)->whereNotNull('archived_at')->exists()) {
            throw ValidationException::withMessages([
                'items' => 'Ada indikator yang sudah diarsipkan dari katalog. Muat ulang halaman dan periksa pilihan indikator sebelum menyimpan.',
            ]);
        }
    }

    /** Oldest positive click first; incrementing priority makes the last click appear first. */
    public static function priorities(Request $request, Collection $fields, Collection $existing): array
    {
        $data = $request->validate([
            'selection_order' => 'nullable|array',
            'selection_order.*' => 'required|integer|distinct|min:1',
        ]);
        $ids = $data['selection_order'] ?? [];
        foreach ($ids as $id) {
            if (! $fields->has($id)) {
                throw ValidationException::withMessages(['selection_order' => 'Urutan indikator tidak sesuai template yang sedang dibuka. Muat ulang halaman.']);
            }
        }
        // Also support submissions without JavaScript. Weight/method edits never promote an item.
        foreach ($fields as $field) {
            $row = $request->input("items.{$field->id}", []);
            $item = $existing->get($field->id);
            if (! empty($row['use']) && (! $item || (! $item->is_kpi && ! empty($row['kpi']))) && ! in_array($field->id, $ids)) {
                $ids[] = $field->id;
            }
        }
        $priority = (int) ($existing->max('selection_priority') ?? 0);
        $result = [];
        foreach ($ids as $id) {
            if (! empty($request->input("items.{$id}.use")) && ! $existing->get($id)?->isActivated()) {
                $result[$id] = ++$priority;
            }
        }

        return $result;
    }

    /** Keep copied percent-of items from referencing a base that was skipped. */
    public static function copyable(Collection $source, Collection $existingIds): Collection
    {
        $copy = $source->filter(fn ($item) => $item->field?->is_active && ! $item->field->archived_at);
        do {
            $before = $copy->count();
            $available = $copy->pluck('field_id')->merge($existingIds);
            $copy = $copy->filter(fn ($item) => $item->limit_mode !== 'percent_of'
                || ! $item->limit_base_field_id || $available->contains($item->limit_base_field_id));
        } while ($copy->count() !== $before);

        return $copy;
    }

    public static function copyWarning(int $skipped): ?string
    {
        return $skipped ? "{$skipped} item dilewati karena diarsipkan dari katalog atau indikator pembandingnya tidak tersedia. Periksa kembali indikator dan total bobot sebelum mengaktifkan." : null;
    }
}
