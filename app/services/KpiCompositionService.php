<?php

namespace App\Services;

use App\Models\KpiComposition;
use App\Models\TaskAssignee;
use App\Models\User;
use App\Services\Scoring\KpiCompositionCalculator;
use Carbon\Carbon;
use Illuminate\Support\Collection;

class KpiCompositionService
{
    public function __construct(private TaskProgressService $progress, private KpiCompositionCalculator $calculator) {}

    public function role(User $user): ?string
    {
        if ($user->hasRole('korwil')) {
            return 'korwil';
        }
        if ($user->hasRole('manager')) {
            return 'manager';
        }
        if ($user->hasRole('kadiv')) {
            return 'kadiv';
        }
        if ($user->hasRole('staff')) {
            return 'staff';
        }

        return $user->hasRole('fo') ? 'fo' : null;
    }

    public function subject(string $role, ?User $user = null): string
    {
        return in_array($role, ['staff', 'kadiv'], true) ? 'user:'.$user?->id : "role:{$role}";
    }

    public function settings(string $subject, Carbon $month)
    {
        return KpiComposition::where('subject_key', $subject)->whereDate('period_month', $month->toDateString())->get()->keyBy('division');
    }

    /** Load settings for several visible users in one query. */
    public function settingsForUsers(Collection $subjects, Carbon $month): Collection
    {
        $keys = $subjects->filter(fn ($subject) => ! empty($subject['key']))
            ->pluck('key')->unique()->values();

        if ($keys->isEmpty()) {
            return collect();
        }

        return KpiComposition::whereIn('subject_key', $keys)
            ->whereDate('period_month', $month->toDateString())
            ->get()->groupBy('subject_key')->map(fn ($settings) => $settings->keyBy('division'));
    }

    /** Compute only the task component for a page row, using preloaded inputs. */
    public function taskScoreForUser(
        User $user,
        string $role,
        Collection $settings,
        Collection $assignments,
        array $percentages,
        array $pending,
    ): ?float {
        $keys = in_array($role, ['staff', 'kadiv'], true)
            ? [app(UserTemplateService::class)->scoreDivision($user)]
            : array_keys(config('daily_report_fo.score_divisions', []));
        if (! $keys || collect($keys)->contains(fn ($key) => ! $settings->has($key))) {
            return null;
        }

        $input = [];
        foreach (array_filter($keys) as $key) {
            $ratio = (float) ($settings->get($key)?->task_percent ?? 0) / 100;
            $tasks = $assignments->filter(function (TaskAssignee $assignment) use ($key) {
                $code = $assignment->task->division?->code;
                return (config("daily_report_fo.division_aliases.{$code}") ?? $code) === $key;
            });
            $weight = (float) $tasks->sum('weight_percent');
            $task = null;
            if ($ratio > 0 && abs($weight - $ratio * 100) < 0.000001
                && ! $tasks->contains(fn ($assignment) => $assignment->weight_percent === null)) {
                $task = $tasks->sum(fn ($assignment) => ($percentages[$assignment->id] ?? 0) / 100 * (float) $assignment->weight_percent) / $weight;
            }
            if ($tasks->contains(fn ($assignment) => $pending[$assignment->id] ?? false)) {
                $task = null;
            }
            $input[$key] = ['ratio' => $ratio, 'task' => $task, 'result' => null];
        }

        return $this->calculator->calculate($input)['task'];
    }

    /** Legacy periods without settings keep their existing result-only calculation. */
    public function forUser(User $user, string $role, Carbon $month, array $resultRow): ?array
    {
        $settings = $this->settings($this->subject($role, $user), $month);
        if ($settings->isEmpty()) {
            return null;
        }
        $keys = in_array($role, ['staff', 'kadiv'], true)
            ? [app(UserTemplateService::class)->scoreDivision($user)]
            : array_keys(config('daily_report_fo.score_divisions', []));
        $completeComposition = $keys && ! collect($keys)->contains(fn ($key) => ! $settings->has($key));
        $assignments = TaskAssignee::with('task.division', 'entries')->where('user_id', $user->id)
            ->whereNull('finalized_at')->whereHas('task', fn ($q) => $q->where('has_weight', true)->where('status', 'active')
            ->whereDate('period_end', '>=', $month->toDateString())->whereDate('period_end', '<=', $month->copy()->endOfMonth()->toDateString()))->get();
        $input = [];
        $details = [];
        foreach (array_filter($keys) as $key) {
            $expected = $settings->get($key)?->task_percent;
            $ratio = ($expected ?? 0) / 100;
            $tasks = $assignments->filter(function ($a) use ($key) {
                $code = $a->task->division?->code;

                return (config("daily_report_fo.division_aliases.{$code}") ?? $code) === $key;
            });
            $percentages = $tasks->mapWithKeys(fn ($a) => [$a->id => $this->progress->currentPercentage($a)])->all();
            $weight = (float) $tasks->sum('weight_percent');
            $task = null;
            if ($ratio > 0 && abs($weight - $ratio * 100) < 0.000001 && ! $tasks->contains(fn ($a) => $a->weight_percent === null)) {
                $task = $tasks->sum(fn ($a) => $percentages[$a->id] / 100 * (float) $a->weight_percent) / $weight;
            }
            if ($tasks->contains(fn ($a) => $a->entries->contains(fn ($e) => $e->hasSubmittedValue() && in_array($e->validation_status, ['pending', 'checked'], true)))) {
                $task = null;
            }
            $details[] = app(TaskKpiDetailService::class)->division($key, $tasks, $percentages, $expected, $expected === null ? null : $task);
            $result = $resultRow['divisions'][$key] ?? null;
            $items = collect($result['items'] ?? []);
            // Never redistribute the weight of a missing result item in composed KPI.
            $valid = $items->isNotEmpty() && ! $items->contains(fn ($i) => ! $i['score']->isScored() || ($i['spec']['weight'] ?? null) === null)
                && abs($items->sum(fn ($i) => $i['spec']['weight']) - (1 - $ratio) * 100) < 0.000001;
            $input[$key] = ['ratio' => $ratio, 'task' => $task, 'result' => $valid ? $result['score']->score : null];
        }
        if (! $completeComposition) {
            return ['task' => null, 'result' => null, 'task_weight' => 0, 'result_weight' => 0, 'total' => null, 'divisions' => [], 'flow_a' => null,
                'issue' => 'Komposisi divisi belum lengkap', 'task_details' => ['mode' => 'composed', 'divisions' => $details]];
        }
        $out = $this->calculator->calculate($input);
        $out['task_details'] = ['mode' => 'composed', 'divisions' => $details];
        $out['issue'] = $out['total'] === null ? 'Bobot Tugas/Hasil atau data penilaian belum lengkap' : null;

        return $out;
    }

    public function assertEditable(Carbon $month): void
    {
        if (\App\Models\KpiResultSnapshot::whereDate('period_month', $month->toDateString())->exists()) {
            throw \Illuminate\Validation\ValidationException::withMessages(['month' => 'Bulan sudah final. Buka final terlebih dahulu sebelum mengubah data KPI.']);
        }
    }
}
