<?php

namespace App\Services;

use App\Models\ReportField;
use App\Models\User;
use App\Services\Template\TemplateAuthority;
use Illuminate\Support\Collection;

class UserTemplateService
{
    private function authority(): TemplateAuthority
    {
        return new TemplateAuthority(config('daily_report_fo.template_managers', []));
    }

    public function kindOf(User $subject): ?string
    {
        return $this->authority()->kindOf($subject->getRoleNames()->all());
    }

    public function canManage(User $manager, User $subject): bool
    {
        $kind = $this->kindOf($subject);

        return $kind !== null && $this->authority()->canManage(
            $manager->getRoleNames()->all(),
            $manager->division_id ? (int) $manager->division_id : null,
            $kind,
            $subject->division_id ? (int) $subject->division_id : null
        );
    }

    /** @return Collection<int,User> */
    public function subjects(User $manager, string $kind): Collection
    {
        return User::role($kind)->where('is_active', true)->with('division')->orderBy('name')->get()
            ->filter(fn($u) => $this->canManage($manager, $u))
            ->values();
    }

    /** @return array<int,string> jenis subjek yang punya orang untuk disusun */
    public function kindsFor(User $manager): array
    {
        return collect(['staff', 'kadiv'])
            ->filter(fn($k) => $this->subjects($manager, $k)->isNotEmpty())
            ->values()
            ->all();
    }

    /** Field yang bisa dipilih: bersumber upload atau laporan harian, bukan form FO. */
    // public function selectableFields(): Collection
    // {
    //     return ReportField::active()->ordered()->with('category')
    //         ->whereIn('input_source', ['upload', 'daily'])
    //         ->get()
    //         ->keyBy('id');
    // }

    /** Field milik divisi orang itu, field Umum, dan item yang sudah terlanjur terpasang. */
    public function selectableFields(User $subject, array $includeFieldIds = []): Collection
    {
        $divisionId = $subject->division_id ? (int) $subject->division_id : null;

        return ReportField::active()->inCatalog($includeFieldIds)->ordered()->with('category')
            ->whereIn('input_source', ['upload', 'daily'])
            ->where(function ($q) use ($divisionId, $includeFieldIds) {
                $q->whereNull('owner_division_id');

                if ($divisionId) {
                    $q->orWhere('owner_division_id', $divisionId);
                }

                if ($includeFieldIds) {
                    $q->orWhereIn('id', $includeFieldIds);
                }
            })
            ->get()
            ->keyBy('id');
    }

    public function subjectKey(User $subject): string
    {
        return "user:{$subject->id}";
    }

    /** Divisi penilaian semua item milik orang ini (dengan alias). */
    public function scoreDivision(User $subject): string
    {
        $code = $subject->division?->code;

        return $code ? (config("daily_report_fo.division_aliases.{$code}") ?? $code) : 'lainnya';
    }
}
