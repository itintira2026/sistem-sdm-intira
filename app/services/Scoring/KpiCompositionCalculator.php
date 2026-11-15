<?php

namespace App\Services\Scoring;

/** Flow B part 2. All scores and ratios use 0..1. Never round intermediate values. */
final class KpiCompositionCalculator
{
    /** @param array<string,array{ratio:float,task:?float,result:?float}> $divisions */
    public function calculate(array $divisions): array
    {
        if (! $divisions) {
            return ['task' => null, 'result' => null, 'task_weight' => 0.0, 'result_weight' => 0.0, 'total' => null, 'divisions' => [], 'flow_a' => null];
        }
        $n = count($divisions);
        $taskWeight = array_sum(array_column($divisions, 'ratio')) / $n;
        $resultWeight = 1 - $taskWeight;
        $task = 0.0;
        $result = 0.0;
        $flowA = 0.0;
        $taskComplete = true;
        $resultComplete = true;
        $scores = [];
        foreach ($divisions as $key => $d) {
            $r = (float) $d['ratio'];
            if ($r < 0 || $r > 1) {
                throw new \InvalidArgumentException('Rasio Tugas harus antara 0 dan 1.');
            }
            $hasTask = $r == 0 || $d['task'] !== null;
            $hasResult = $r == 1 || $d['result'] !== null;
            $taskComplete = $taskComplete && $hasTask;
            $resultComplete = $resultComplete && $hasResult;
            $t = $d['task'] ?? 0.0;
            $h = $d['result'] ?? 0.0;
            $scores[$key] = $hasTask && $hasResult ? $r * $t + (1 - $r) * $h : null;
            $flowA += ($scores[$key] ?? 0) / $n;
            // Feature Task has ceiling 1/n, corrected by ratio/global task weight.
            $task += $taskWeight > 0 ? ($t / $n) * ($r / $taskWeight) : 0;
            $result += $resultWeight > 0 ? $h * ((1 - $r) / ($n * $resultWeight)) : 0;
        }

        return [
            'task' => $taskComplete && $taskWeight > 0 ? $task : null,
            'result' => $resultComplete && $resultWeight > 0 ? $result : null,
            'task_weight' => $taskWeight,
            'result_weight' => $resultWeight,
            'total' => $taskComplete && $resultComplete ? $task * $taskWeight + $result * $resultWeight : null,
            'divisions' => $scores,
            'flow_a' => $taskComplete && $resultComplete ? $flowA : null,
        ];
    }
}
