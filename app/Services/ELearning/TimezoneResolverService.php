<?php

namespace App\Services\ELearning;

use App\Models\Branch;
use App\Models\ELearning\ELearningAssignment;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use InvalidArgumentException;

class TimezoneResolverService
{
    public const DEFAULT_TIMEZONE = 'Asia/Makassar';

    private const SHORTCUT_MAP = [
        'WIB' => 'Asia/Jakarta',
        'WITA' => 'Asia/Makassar',
        'WIT' => 'Asia/Jayapura',
    ];

    public function normalizeTimezone(?string $timezone): string
    {
        $trimmed = trim((string) $timezone);
        if ($trimmed === '') {
            return self::DEFAULT_TIMEZONE;
        }

        $upper = strtoupper($trimmed);
        if (isset(self::SHORTCUT_MAP[$upper])) {
            return self::SHORTCUT_MAP[$upper];
        }

        if (in_array($trimmed, timezone_identifiers_list(), true)) {
            return $trimmed;
        }

        return self::DEFAULT_TIMEZONE;
    }

    public function resolveForBranch(?Branch $branch): string
    {
        return $this->normalizeTimezone($branch?->timezone);
    }

    public function resolveForAssignment(ELearningAssignment $assignment): string
    {
        if ($assignment->assigned_branch_id !== null) {
            return $assignment->relationLoaded('assignedBranch')
                ? $this->resolveForBranch($assignment->assignedBranch)
                : $this->resolveForBranchId($assignment->assigned_branch_id);
        }

        if ($assignment->user_id !== null) {
            $fallbackBranch = $assignment->relationLoaded('user') && $assignment->user?->relationLoaded('branches')
                ? $assignment->user->branches->first()
                : $assignment->user?->branches()->orderBy('branches.id')->first();

            if ($fallbackBranch) {
                return $this->resolveForBranch($fallbackBranch);
            }
        }

        return self::DEFAULT_TIMEZONE;
    }

    public function shortLabel(?string $ianaTimezone): string
    {
        return match ($this->normalizeTimezone($ianaTimezone)) {
            'Asia/Jakarta' => 'WIB',
            'Asia/Makassar' => 'WITA',
            'Asia/Jayapura' => 'WIT',
            default => $this->normalizeTimezone($ianaTimezone),
        };
    }

    public function resolveForBranchId(?int $branchId): string
    {
        if (! $branchId) {
            return self::DEFAULT_TIMEZONE;
        }

        return $this->resolveForBranch(Branch::find($branchId));
    }

    public function requiresExplicitBranch(User $user): bool
    {
        return $user->hasAnyRole(['manager', 'korwil']) && $user->branches()->count() > 1;
    }

    public function resolveBranchForAssignment(User $user, ?int $explicitBranchId = null): ?Branch
    {
        if ($explicitBranchId !== null) {
            $assigned = $user->branches()->where('branches.id', $explicitBranchId)->first();

            return $assigned ?? Branch::findOrFail($explicitBranchId);
        }

        if ($this->requiresExplicitBranch($user)) {
            throw new InvalidArgumentException('Pengguna multi-cabang wajib memiliki pilihan cabang target yang eksplisit.');
        }

        return $user->branches()->orderBy('branches.id')->first();
    }

    public function resolveTimezoneForUser(User $user, ?int $explicitBranchId = null): string
    {
        $branch = $this->resolveBranchForAssignment($user, $explicitBranchId);

        return $this->resolveForBranch($branch);
    }

    public function parseDueDateInBranch(?string $dateInput, string $timezone): ?Carbon
    {
        if ($dateInput === null || trim($dateInput) === '') {
            return null;
        }

        $normalizedTz = $this->normalizeTimezone($timezone);
        $trimmed = trim($dateInput);

        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $trimmed) === 1) {
            return Carbon::createFromFormat('Y-m-d H:i:s', $trimmed.' 23:59:59', $normalizedTz)
                ->setTimezone(config('app.timezone'));
        }

        return Carbon::parse($trimmed, $normalizedTz)
            ->setTimezone(config('app.timezone'));
    }

    public function isOverdue(ELearningAssignment $assignment, ?Carbon $now = null): bool
    {
        if ($assignment->status === 'passed' || $assignment->due_date === null) {
            return false;
        }

        $branchTimezone = $this->resolveForAssignment($assignment);

        $nowInBranch = ($now ? $now->copy() : now())->setTimezone($branchTimezone);
        $dueInBranch = $assignment->due_date->copy()->setTimezone($branchTimezone);

        return $nowInBranch->greaterThan($dueInBranch);
    }

    public function scopeOverdue(Builder $query, ?Carbon $now = null): Builder
    {
        $nowInAppTz = ($now ? $now->copy() : now())
            ->setTimezone(config('app.timezone'))
            ->format('Y-m-d H:i:s');

        return $query
            ->where($query->qualifyColumn('status'), '!=', 'passed')
            ->whereNotNull($query->qualifyColumn('due_date'))
            ->where($query->qualifyColumn('due_date'), '<', $nowInAppTz);
    }
}
