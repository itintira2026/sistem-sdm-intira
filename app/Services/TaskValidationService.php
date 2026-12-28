<?php

namespace App\Services;

use App\Models\TaskEntry;
use App\Models\TaskStatusLog;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class TaskValidationService
{
    private const TOP_TIER_ROLES = ['ketua', 'direktur_utama', 'direktur_bisnis', 'direktur_operasional'];

    public function isEvaluator(User $actor, TaskEntry $entry): bool
    {
        $worker = $entry->taskAssignee->user;
        if ($actor->id === $worker->id) {
            return false;
        }
        if ($actor->hasRole('superadmin')) {
            return true;
        }
        $role = app(KpiCompositionService::class)->role($worker);

        return match ($role) {
            'fo' => $actor->hasRole('manager') && ! $actor->hasRole('korwil') && $this->sameBranch($actor, $worker),
            'manager' => $actor->hasRole('korwil') && $this->sameBranch($actor, $worker),
            'korwil' => $actor->hasAnyRole(self::TOP_TIER_ROLES) || $this->canEvaluateDivision($actor, $entry),
            'staff' => $this->canEvaluateDivision($actor, $entry) && (int) $actor->division_id === (int) $worker->division_id,
            'kadiv' => $actor->hasAnyRole(self::TOP_TIER_ROLES),
            default => false,
        };
    }

    private function canEvaluateDivision(User $actor, TaskEntry $entry): bool
    {
        $divisionId = (int) $actor->division_id;

        return $actor->hasRole('kadiv') && $divisionId > 0
            && $divisionId === (int) $entry->taskAssignee->task->division_scope;
    }

    public function canApprove(User $actor, TaskEntry $entry): bool
    {
        return in_array($entry->validation_status, ['pending', 'checked'], true)
            && ! $entry->taskAssignee->finalized_at && $entry->taskAssignee->task->status === 'active'
            && ($entry->taskAssignee->task->input_by ?? 'self') === 'self'
            && (! $entry->entry_date || $entry->entry_date->toDateString() <= now()->toDateString())
            && $entry->hasSubmittedValue() && $this->isEvaluator($actor, $entry);
    }

    // Compatibility for old links: there is only one final decision, never a checked transition.
    public function canCheck(User $actor, TaskEntry $entry): bool
    {
        return $this->canApprove($actor, $entry);
    }

    public function check(User $actor, TaskEntry $entry, string $result, ?string $reason = null): void
    {
        $this->approve($actor, $entry, $result === 'checked' ? 'approved' : $result, $reason);
    }

    public function approve(User $actor, TaskEntry $entry, string $result, ?string $reason = null, ?array $correction = null): void
    {
        DB::transaction(function () use ($actor, $entry, $result, $reason, $correction) {
            $locked = TaskEntry::with('taskAssignee.task', 'taskAssignee.user.roles')->lockForUpdate()->findOrFail($entry->id);
            if (! $this->canApprove($actor, $locked)) {
                throw new RuntimeException('Isian sudah final atau Anda tidak berwenang menilai.');
            }
            if ($correction) {
                if ($locked->taskAssignee->task->tracking_mode !== 'numeric') {
                    throw new RuntimeException('Koreksi angka hanya untuk tugas numerik.');
                }
                $data = \Illuminate\Support\Facades\Validator::make($correction, [
                    'value_number' => 'required|numeric|min:0', 'reason' => 'required|string|max:500',
                ])->validate();
                if (! trim($data['reason'])) {
                    throw new RuntimeException('Alasan koreksi wajib diisi.');
                }
                $data['value_number'] = round((float) $data['value_number'], 2);
                if ((float) $data['value_number'] !== (float) $locked->value_number) {
                    TaskStatusLog::record(null, $locked->id, 'corrected_by_evaluator',
                        json_encode(['value_number' => $locked->value_number]), json_encode(['value_number' => $data['value_number']]), $actor->id, $data['reason']);
                    $locked->update(['value_number' => $data['value_number']]);
                }
            }
            $this->decide($actor, $locked, $result, $reason);
        });
    }

    /** Called only after supervisor input has been authorised and locked by the input controller. */
    public function decide(User $actor, TaskEntry $entry, string $result, ?string $reason): void
    {
        if (! in_array($result, ['approved', 'rejected'], true) || ($result === 'rejected' && ! trim($reason ?? ''))) {
            throw new RuntimeException('Keputusan tidak valid atau alasan tidak diterima belum diisi.');
        }
        app(KpiCompositionService::class)->assertEditable($entry->taskAssignee->task->period_end->copy()->startOfMonth());
        $old = $entry->validation_status;
        $entry->update(['validation_status' => $result, 'approved_by' => $actor->id, 'approved_at' => now(), 'rejected_reason' => $result === 'rejected' ? $reason : null]);
        if ($entry->taskAssignee->task->tracking_mode === 'checklist') {
            $entry->update(['value_checklist' => $result === 'approved']);
        }
        TaskStatusLog::record(null, $entry->id, $result, $old, $result, $actor->id, $reason);
    }

    public function bulkCheck(User $actor, iterable $entries, string $result, ?string $reason = null): array
    {
        return $this->bulkApprove($actor, $entries, $result === 'checked' ? 'approved' : $result, $reason);
    }

    public function bulkApprove(User $actor, iterable $entries, string $result, ?string $reason = null, array $corrections = []): array
    {
        $out = [];
        foreach ($entries as $entry) {
            try {
                $this->approve($actor, $entry, $result, $reason, $corrections[$entry->id] ?? null);
                $out[] = ['id' => $entry->id, 'success' => true, 'message' => null];
            } catch (\Throwable $e) {
                $out[] = ['id' => $entry->id, 'success' => false, 'message' => $e->getMessage()];
            }
        }

        return $out;
    }

    private function sameBranch(User $actor, User $worker): bool
    {
        $branchIds = $worker->hasRole('manager') ? $worker->managedBranches->pluck('id') : $worker->branches->pluck('id');

        return $actor->managedBranches->pluck('id')->intersect($branchIds)->isNotEmpty();
    }

    public function canViewEntry(User $viewer, TaskEntry $entry): bool
    {
        return $viewer->hasRole('superadmin') || $entry->taskAssignee->user_id === $viewer->id
            || $entry->taskAssignee->task->created_by === $viewer->id || $this->isEvaluator($viewer, $entry);
    }
}
