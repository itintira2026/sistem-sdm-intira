<?php

namespace App\Services;

use App\Models\Division;
use App\Models\KpiComposition;
use App\Models\Task;
use App\Models\TaskAssignee;
use App\Models\TaskStatusLog;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Validation\ValidationException;

/** A preview is descriptive; membership and budgets are always rebuilt when saving. */
class TaskWeightPlanService
{
    public function available(User $actor): bool
    {
        return $actor->hasAnyRole(['kadiv', 'superadmin']) || app(TaskDelegationService::class)->isDelegate($actor);
    }

    public function preview(User $actor, array $ids, int $divisionId, Carbon $month, bool $lock = false): array
    {
        abort_unless($this->available($actor), 403);
        abort_if($actor->hasRole('kadiv') && ! $actor->hasRole('superadmin') && (int) $actor->division_id !== $divisionId, 403);
        $ids = array_map('intval', $ids);
        sort($ids);
        $delegations = app(TaskDelegationService::class);
        $grant = $delegations->isDelegate($actor) ? $delegations->authorize($actor, $month, $divisionId, User::whereIn('id',$ids)->get(), $lock) : null;
        $peopleQuery = app(TaskAssignmentPermissionService::class)->eligibleAssignees($actor, $month, $divisionId)->whereIn('id', $ids)->orderBy('id');
        if ($lock) {
            $peopleQuery->lockForUpdate();
        }
        $people = $peopleQuery->with(['roles','branches'])->get();
        abort_unless($people->count() === count($ids), 403);
        $composition = app(KpiCompositionService::class);
        $composition->assertEditable($month);
        $division = Division::findOrFail($divisionId);
        $code = $this->divisionKey($division->code);
        $subjects = $people->map(fn ($person) => $composition->subject($composition->role($person) ?? 'unknown', $person))->unique();
        $settingsQuery = KpiComposition::whereIn('subject_key', $subjects)->whereDate('period_month', $month->toDateString())->orderBy('id');
        if ($lock) {
            $settingsQuery->lockForUpdate();
        }
        $settings = $settingsQuery->get()->groupBy('subject_key');
        // Lock relevant tasks too: a task being archived changes the available budget.
        $tasksQuery = Task::where('has_weight', true)->where('period_end', '>=', $month->toDateString())
            ->where('period_end', '<', $month->copy()->addMonth()->toDateString())
            ->whereHas('assignees', fn ($q) => $q->whereIn('user_id', $ids))->orderBy('id');
        if ($lock) {
            $tasksQuery->lockForUpdate();
        }
        $tasks = $tasksQuery->with('division')->get()->keyBy('id');
        $query = TaskAssignee::whereIn('user_id', $ids)->whereIn('task_id', $tasks->keys())->orderBy('id');
        if ($lock) {
            $query->lockForUpdate();
        }
        $all = $query->get();
        $byPerson = $all->groupBy('user_id');
        $groups = [];
        $state = $grant ? [[$grant->id, $grant->revision, $grant->granted_by, $actor->managedBranches()->orderBy('branches.id')->pluck('branches.id')->all()]] : [];
        foreach ($people as $person) {
            $role = $composition->role($person);
            $rows = $settings->get($composition->subject($role ?? 'unknown', $person), collect());
            $setting = $rows->firstWhere('division', $code);
            $assignments = $byPerson->get($person->id, collect());
            $eligible = $assignments->filter(fn ($a) => ! $a->finalized_at && $a->removed_reason === null && $tasks[$a->task_id]->status === 'active');
            $owned = $eligible->filter(fn ($a) => (int) $tasks[$a->task_id]->division_scope === $divisionId)->sortBy('task_id');
            $outside = $eligible->reject(fn ($a) => (int) $tasks[$a->task_id]->division_scope === $divisionId);
            if ($rows->isNotEmpty()) {
                $outside = $outside->filter(fn ($a) => $this->divisionKey($tasks[$a->task_id]->division?->code) === $code);
            }
            $status = $rows->isEmpty() ? 'legacy' : ($setting ? 'configured' : 'missing');
            $budget = $status === 'missing' ? null : $this->cents($setting?->task_percent ?? 100) - $outside->sum(fn ($a) => $this->cents($a->weight_percent));
            $items = $owned->map(fn ($a) => ['task_id' => $a->task_id, 'title' => $tasks[$a->task_id]->title, 'weight' => $a->weight_percent === null ? null : (float) $a->weight_percent])->values()->all();
            $signature = hash('sha256', json_encode([$role, $status, $budget, $items]));
            if (! isset($groups[$signature])) {
                $groups[$signature] = ['key' => $signature, 'role' => $role, 'status' => $status, 'budget' => $budget === null ? null : $budget / 100,
                    'existing_weight' => $owned->sum(fn ($a) => $this->cents($a->weight_percent)) / 100, 'tasks' => $items, 'members' => [], '_assignments' => []];
            }
            $groups[$signature]['members'][] = ['id' => $person->id, 'name' => $person->name];
            foreach ($owned as $a) {
                $groups[$signature]['_assignments'][$a->task_id][] = $a;
            }
            $state[] = [$person->id, $role, $person->is_active, $person->division_id,
                $grant ? $person->branches->pluck('id')->sort()->values()->all() : null,
                $rows->map(fn ($s) => [$s->id, $s->division, $s->task_percent])->all(),
                $assignments->map(fn ($a) => [$a->id, $a->task_id, $a->weight_percent, $a->finalized_at, $a->removed_reason,
                    $tasks[$a->task_id]->status, $tasks[$a->task_id]->division_scope, $tasks[$a->task_id]->updated_at])->all()];
        }
        uasort($groups, fn ($a, $b) => count($b['members']) <=> count($a['members']) ?: strcmp($a['key'], $b['key']));

        return ['month' => $month->translatedFormat('F Y'), 'division' => $division->name,
            'fingerprint' => hash('sha256', json_encode([$month->format('Y-m'), $divisionId, $code, $state])),
            'can_adjust' => $actor->hasRole('superadmin') || ! $month->lt(now()->startOfMonth()), 'groups' => array_values($groups)];
    }

    /** Called inside the creation transaction, before anything is written. */
    public function prepare(User $actor, array $data): array
    {
        if (! $this->available($actor)) {
            if (! empty($data['weight_plan'])) {
                abort(403);
            }
            // Other creators share the recipient lock, so their new task cannot
            // slip into a Kadiv's budget while that budget is being rebalanced.
            $people = User::with('roles')->whereIn('id', $data['assignee_ids'])->orderBy('id')->lockForUpdate()->get();
            $permissions = app(TaskAssignmentPermissionService::class);
            abort_unless($people->count() === count($data['assignee_ids'])
                && $people->every(fn ($person) => $permissions->canAssign($actor, $person)), 403);

            return [];
        }
        $preview = $this->preview($actor, $data['assignee_ids'], (int) $data['division_scope'], Carbon::parse($data['period_end'])->startOfMonth(), true);
        $submitted = null;
        if (! empty($data['weight_plan'])) {
            $submitted = json_decode($data['weight_plan'], true);
            if (! is_array($submitted) || ! isset($submitted['fingerprint'], $submitted['groups']) || ! is_array($submitted['groups'])
                || ! is_string($submitted['fingerprint']) || ! hash_equals($preview['fingerprint'], $submitted['fingerprint'])) {
                $this->fail('Pembagian bobot berubah sejak pratinjau. Muat ulang pembagian dan periksa kembali.');
            }
            if (! $preview['can_adjust']) {
                $this->fail('Bobot bulan sebelumnya hanya dapat diubah Superadmin.');
            }
            $expectedKeys = array_column($preview['groups'], 'key');
            $providedKeys = array_keys($submitted['groups']);
            sort($expectedKeys);
            sort($providedKeys);
            if ($expectedKeys !== $providedKeys) {
                $this->fail('Semua kelompok penerima wajib disertakan dalam pembagian bobot.');
            }
        }
        $changes = [];
        foreach ($preview['groups'] as $group) {
            $weights = $submitted ? $submitted['groups'][$group['key']] : null;
            if ($submitted && ! is_array($weights)) {
                $this->fail('Pembagian bobot tidak valid.');
            }
            if ($submitted) {
                $keys = array_map('strval', array_keys($weights));
                $expected = array_map('strval', array_column($group['tasks'], 'task_id'));
                sort($keys, SORT_STRING);
                sort($expected, SORT_STRING);
                if ($keys !== $expected) {
                    $this->fail('Daftar tugas berubah. Muat ulang pembagian bobot.');
                }
            }
            $total = $this->cents($data['default_weight']);
            foreach ($group['tasks'] as $item) {
                $value = $submitted ? $weights[$item['task_id']] : $item['weight'];
                if ($submitted && (! is_scalar($value) || is_bool($value) || ! preg_match('/^\d+(?:\.\d{1,2})?$/D', (string) $value) || (float) $value > 100)) {
                    $this->fail('Isi bobot setiap tugas lama antara 0 dan 100, maksimal dua angka desimal.');
                }
                $total += $this->cents($value);
                if ($submitted) {
                    foreach ($group['_assignments'][$item['task_id']] as $assignment) {
                        if ($assignment->weight_percent === null || $this->cents($assignment->weight_percent) !== $this->cents($value)) {
                            $changes[] = ['assignment' => $assignment, 'weight' => $this->cents($value) / 100];
                        }
                    }
                }
            }
            if ($submitted && ($group['budget'] === null || $total !== $this->cents($group['budget']))) {
                $this->fail('Total setiap kelompok harus tepat sesuai jatah Tugas. Lengkapi komposisi dan pembagian sebelum menyimpan.');
            }
            if (! $submitted && $group['budget'] !== null && $total > $this->cents($group['budget'])) {
                $this->fail('Bobot melebihi jatah Tugas. Buka Sesuaikan Bobot Lama dan seimbangkan seluruh kelompok sebelum menyimpan.');
            }
        }

        return $changes;
    }

    public function apply(User $actor, Task $newTask, array $changes): void
    {
        $logs = [];
        $updates = [];
        foreach ($changes as $change) {
            $a = $change['assignment'];
            $weight = $change['weight'];
            $updates[(string) $weight][] = $a->id;
            $logs[] = ['task_id' => $a->task_id, 'task_entry_id' => null, 'task_assignee_id' => $a->id,
                'action' => 'weight_rebalanced', 'old_value' => $a->weight_percent, 'new_value' => (string) $weight,
                'performed_by' => $actor->id, 'reason' => 'Penyesuaian saat membuat tugas #'.$newTask->id.': '.$newTask->title,
                'created_at' => now(), 'updated_at' => now()];
        }
        foreach ($updates as $weight => $ids) {
            foreach (array_chunk($ids, 500) as $chunk) {
                TaskAssignee::whereIn('id', $chunk)->update(['weight_percent' => $weight]);
            }
        }
        foreach (array_chunk($logs, 300) as $chunk) {
            TaskStatusLog::insert($chunk);
        }
    }

    private function divisionKey(?string $code): ?string
    {
        return config('daily_report_fo.division_aliases.'.$code) ?? $code;
    }

    private function cents(mixed $value): int
    {
        return (int) round((float) $value * 100);
    }

    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['weight_plan' => $message]);
    }
}
