<?php

namespace App\Services;

use App\Models\Task;
use App\Models\TaskEntry;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class TaskEditService
{
    public const CORE_FIELDS = ['tracking_mode', 'numeric_scoring', 'repeat_mode', 'period_start', 'period_end', 'input_by', 'attachment_policy', 'unit_type', 'unit'];

    public function lockReason(Task $task): ?string
    {
        if ($task->status !== 'active' || $task->assignees()->whereNotNull('finalized_at')->exists()) {
            return 'Tugas atau penerima sudah dinonaktifkan/dibekukan. Pengaturan inti tidak dapat diedit lebih lanjut.';
        }

        $hasReport = TaskEntry::whereIn('task_assignee_id', $task->assignees()->select('id'))
            ->where(function ($query) {
                $query->whereNotNull('value_number')->orWhereNotNull('value_checklist')->orWhereNotNull('value_text')
                    ->orWhereNotNull('submitted_at')->orWhereNotNull('filled_by')
                    ->orWhereIn('validation_status', ['checked', 'approved', 'rejected'])
                    ->orWhereNotNull('checked_at')->orWhereNotNull('checked_by')
                    ->orWhereNotNull('approved_at')->orWhereNotNull('approved_by')
                    ->orWhereNotNull('rejected_reason')->orWhereHas('attachments');
            })->exists();

        return $hasReport
            ? 'Laporan sudah ada isinya atau sudah dinilai. Pengaturan inti tidak dapat diedit lebih lanjut. Judul dan deskripsi tetap dapat diubah; target dan bobot diatur melalui pengaturan bobot.'
            : null;
    }

    public function update(Task $task, array $data): void
    {
        DB::transaction(function () use ($task, $data) {
            $task = Task::whereKey($task->id)->lockForUpdate()->firstOrFail();
            $assignees = $task->assignees()->lockForUpdate()->get();
            TaskEntry::whereIn('task_assignee_id', $assignees->pluck('id'))->orderBy('id')->lockForUpdate()->get();
            $previousDefault = $task->default_weight;
            $task->fill($data);
            if ($task->tracking_mode !== 'numeric' || $task->repeat_mode === 'cumulative') $task->numeric_scoring = 'threshold';
            $changedCore = array_intersect(self::CORE_FIELDS, array_keys($task->getDirty()));
            $reason = $this->lockReason($task->fresh());
            if ($changedCore && $reason) {
                throw ValidationException::withMessages(['task' => $reason]);
            }
            if ($changedCore && $task->period_start && $task->period_end && $task->period_start->gt($task->period_end)) {
                throw ValidationException::withMessages(['period_end' => 'Tanggal selesai harus sama atau setelah tanggal mulai.']);
            }
            if ($changedCore && in_array($task->tracking_mode, ['checklist', 'text'], true) && $task->repeat_mode === 'cumulative') {
                throw ValidationException::withMessages(['repeat_mode' => 'Checklist dan Teks menggunakan mode Harian atau Sekali selesai. Mode Kumulatif memerlukan capaian numerik.']);
            }
            if ($task->numeric_scoring === 'proportional' && $assignees->whereNull('finalized_at')->contains(fn ($a) => (float) $a->individual_target <= 0)) {
                throw ValidationException::withMessages(['numeric_scoring' => 'Isi target positif semua penerima melalui Bobot Personal sebelum memilih penilaian proporsional.']);
            }
            if ($task->has_weight) {
                $composition = app(KpiCompositionService::class);
                $composition->assertEditable($task->getOriginal('period_end')->copy()->startOfMonth());
                $composition->assertEditable($task->period_end->copy()->startOfMonth());
            }
            $rebuild = $task->isDirty(['repeat_mode', 'period_start', 'period_end']);
            $task->save();
            if (isset($data['default_weight'])) {
                $task->assignees()->whereNull('finalized_at')->where('weight_percent', $previousDefault)
                    ->update(['weight_percent' => $data['default_weight']]);
            }
            if ($rebuild) {
                // Only empty entries may reach this point. Filled reports are never removed.
                TaskEntry::whereIn('task_assignee_id', $assignees->pluck('id'))->delete();
                foreach ($assignees as $assignee) {
                    $assignee->setRelation('task', $task);
                    if ($task->repeat_mode === 'daily_split') {
                        app(TaskSplitService::class)->generateEntriesFor($assignee);
                    } else {
                        $assignee->entries()->create(['validation_status' => $task->has_weight ? 'pending' : null]);
                    }
                }
            }
        });
    }
}
