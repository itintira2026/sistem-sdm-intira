<?php

namespace App\Services;

use App\Models\TaskAttachment;
use App\Models\TaskEntry;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class TaskEntrySubmissionService
{
    public function __construct(private TaskEntryPolicy $policy, private TaskValidationService $validation) {}

    public function submit(User $actor, TaskEntry $entry, array $data, ?UploadedFile $file): TaskEntry
    {
        return $this->persist($actor, [$entry->id => $data], [$entry->id => ['attachment' => $file]], false)[0];
    }

    /** All selected decisions succeed together; files are removed if any row fails. */
    public function submitMany(User $actor, array $rows, array $files): array
    {
        return $this->persist($actor, $rows, $files, true);
    }

    private function persist(User $actor, array $rows, array $files, bool $batch): array
    {
        $paths = [];
        ksort($rows, SORT_NUMERIC);
        try {
            return DB::transaction(function () use ($actor, $rows, $files, $batch, &$paths) {
                $saved = [];
                foreach ($rows as $id => $input) {
                    $entry = TaskEntry::with('taskAssignee.task', 'taskAssignee.user', 'attachments')->lockForUpdate()->findOrFail($id);
                    abort_unless($this->policy->canFill($actor, $entry), 403, 'Isian sudah final, di luar tanggal koreksi, atau bukan kewenangan Anda.');
                    $task = $entry->taskAssignee->task;
                    $supervisor = ($task->input_by ?? 'self') === 'supervisor';
                    abort_if($batch && ! $supervisor, 403, 'Penilaian langsung hanya untuk tugas yang diisi atasan.');
                    if ($task->has_weight) {
                        app(KpiCompositionService::class)->assertEditable($task->period_end->copy()->startOfMonth());
                    }
                    $file = $files[$id]['attachment'] ?? null;
                    try {
                        $data = Validator::make(array_merge($input, ['attachment' => $file]), [
                            'value_number' => $task->tracking_mode === 'numeric' ? 'required|numeric|min:0' : 'nullable|numeric',
                            'value_text' => $task->tracking_mode === 'text' ? 'required|string|max:2000' : 'nullable|string|max:2000',
                            'result' => $supervisor ? 'required|in:approved,rejected' : 'nullable',
                            'reason' => $supervisor ? 'required_if:result,rejected|nullable|string|max:500' : 'nullable',
                            'attachment' => 'nullable|file|max:102400',
                        ])->validate();
                        if (($task->attachment_policy ?? 'optional') === 'none' && $file) {
                            throw ValidationException::withMessages(['attachment' => 'Tugas ini tidak menggunakan lampiran.']);
                        }
                        if (($task->attachment_policy ?? 'optional') === 'required' && ! $file && $entry->attachments->isEmpty()) {
                            throw ValidationException::withMessages(['attachment' => 'Lampiran wajib diunggah.']);
                        }
                    } catch (ValidationException $e) {
                        if (! $batch) {
                            throw $e;
                        }
                        $errors = [];
                        foreach ($e->errors() as $field => $messages) {
                            $errors["entries.{$id}.{$field}"] = $messages;
                        }
                        throw ValidationException::withMessages($errors);
                    }
                    $entry->update([
                        'value_number' => $task->tracking_mode === 'numeric' ? $data['value_number'] : null,
                        'value_checklist' => $task->tracking_mode === 'checklist' ? ($supervisor ? $data['result'] === 'approved' : true) : null,
                        'value_text' => $task->tracking_mode === 'text' ? trim((string) $data['value_text']) : null,
                        'submitted_at' => now(), 'filled_by' => $actor->id,
                    ]);
                    if ($file) {
                        $path = $file->store('task-attachments', 'local');
                        if (! $path) {
                            throw new \RuntimeException('Lampiran gagal disimpan.');
                        }
                        $paths[] = $path;
                        TaskAttachment::create(['task_entry_id' => $entry->id, 'file_path' => $path,
                            'file_name' => basename(str_replace('\\', '/', $file->getClientOriginalName())),
                            'file_size' => $file->getSize(), 'uploaded_by' => $actor->id]);
                    }
                    if ($supervisor) {
                        $this->validation->decide($actor, $entry, $data['result'], $data['reason'] ?? null);
                    }
                    $saved[] = $entry;
                }

                return $saved;
            });
        } catch (\Throwable $e) {
            foreach ($paths as $path) {
                Storage::disk('local')->delete($path);
            }
            throw $e;
        }
    }
}
