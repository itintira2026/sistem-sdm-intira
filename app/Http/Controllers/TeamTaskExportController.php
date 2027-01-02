<?php

namespace App\Http\Controllers;

use App\Models\PeriodWorkingDay;
use App\Models\Task;
use App\Models\TaskAssignee;
use App\Services\TaskProgressService;
use App\Services\TeamVisibilityService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class TeamTaskExportController extends Controller
{
    public function __invoke(Request $request, TeamVisibilityService $visibility, TaskProgressService $progress)
    {
        $validated = $request->validate([
            'month' => 'required|date_format:Y-m',
            'role' => 'required|in:fo,manager,korwil,staff,kadiv',
            'division_id' => 'nullable|integer|exists:divisions,id',
            'format' => 'required|in:summary,detail',
        ]);
        $viewer = Auth::user();
        $allowedRoles = $this->exportRoles($viewer);
        abort_unless(in_array($validated['role'], $allowedRoles, true), 403);
        $divisionId = $validated['division_id'] ?? null;

        $people = $visibility->visibleQuery($viewer);
        if ($validated['role'] === 'manager') {
            $people->role('manager')->whereDoesntHave('roles', fn ($q) => $q->where('name', 'korwil'));
        } else {
            $people->role($validated['role']);
        }
        $people->select('users.id');

        $month = Carbon::createFromFormat('Y-m', $validated['month'])->startOfMonth();
        $periodEnd = $month->copy()->endOfMonth();
        $query = TaskAssignee::query()->with(['user.roles', 'user.branches', 'user.division', 'task.division', 'entries.corrections'])
            ->whereIn('user_id', $people)
            ->whereHas('task', function ($q) use ($month, $periodEnd, $divisionId) {
                $q->where('has_weight', true)
                    ->whereDate('period_end', '>=', $month->toDateString())
                    ->whereDate('period_end', '<=', $periodEnd->toDateString())
                    ->when($divisionId, fn ($d) => $d->where('division_scope', $divisionId));
            })
            ->orderBy('user_id')->orderBy('task_id');

        if ($divisionId) {
            $allowed = Task::query()->where('has_weight', true)->whereIn('id', TaskAssignee::query()
                ->select('task_id')->whereIn('user_id', $people))
                ->where('division_scope', $divisionId)->exists();
            abort_unless($allowed, 403);
        }

        $detail = $validated['format'] === 'detail';
        $filename = sprintf('kpi-tugas_%s_%s_%s.csv', $validated['role'], $validated['month'], $detail ? 'detail' : 'ringkasan');

        return response()->streamDownload(function () use ($query, $detail, $progress) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            $headings = ['Nama', 'Username', 'Role', 'Cabang/Divisi', 'Divisi Tugas', 'Tugas', 'Mode', 'Target', 'Bobot Tugas (%)'];
            $headings = $detail
                ? array_merge($headings, ['Tanggal', 'Nilai Input', 'Nilai Target', 'Status Laporan', 'Nilai ke KPI (%)', 'Dampak ke Progres', 'Progres Tugas Periode (%)'])
                : array_merge($headings, ['Periode', 'Progres Tugas (%)', 'Kontribusi KPI (%)', 'Status Laporan', 'Jumlah Laporan']);
            fputcsv($out, $headings);

            $calendarCache = [];
            $query->chunkById(200, function ($assignees) use ($out, $detail, $progress, &$calendarCache) {
                foreach ($assignees as $assignee) {
                    $task = $assignee->task;
                    $progress->preloadCalendar($task);
                    $percentage = $progress->currentPercentage($assignee);
                    $entries = $assignee->entries->keyBy(fn ($entry) => $entry->entry_date?->format('Y-m-d') ?? 'once');
                    $role = match (true) {
                        $assignee->user->hasRole('korwil') => 'Korwil',
                        $assignee->user->hasRole('manager') => 'AM',
                        $assignee->user->hasRole('kadiv') => 'Kadiv',
                        $assignee->user->hasRole('staff') => 'Staff',
                        default => 'FO',
                    };
                    $unit = $assignee->user->branches()->orderBy('branches.name')->value('branches.name') ?? $assignee->user->division?->name ?? '-';
                    $base = [$assignee->user->name, $assignee->user->username, $role, $unit, $task->division?->name ?? '-', $task->title,
                        $task->repeat_mode, $task->formatValue($assignee->individual_target), (float) ($assignee->weight_percent ?? 0)];

                    if (! $detail) {
                        $statuses = $entries->map(fn ($entry) => $this->statusLabel($entry->validation_status, $entry))->unique()->implode(', ');
                        fputcsv($out, array_merge($base, [
                            $task->period_start?->format('Y-m-d') . ' - ' . $task->period_end?->format('Y-m-d'),
                            round($percentage, 2), round($percentage * (float) $assignee->weight_percent / 100, 4),
                            $statuses ?: 'Belum diisi', $entries->count(),
                        ]));
                        continue;
                    }

                    if ($task->repeat_mode === 'daily_split' && $task->period_start && $task->period_end) {
                        $calendarKey = $task->period_start->toDateString().'|'.$task->period_end->toDateString();
                        $dates = $calendarCache[$calendarKey] ??= PeriodWorkingDay::whereBetween('tanggal', [$task->period_start->toDateString(), $task->period_end->toDateString()])
                            ->orderBy('tanggal')->pluck('tanggal');
                        foreach ($dates as $date) {
                            $key = $date->format('Y-m-d');
                            $entry = $entries->get($key);
                            $score = $entry ? $progress->entryPercentage($entry, $assignee) : 0;
                            $status = $entry ? $this->statusLabel($entry->validation_status, $entry) : ($key < now()->toDateString() ? 'Terlewat / belum diisi' : ($key === now()->toDateString() ? 'Belum diisi' : 'Belum jatuh tempo'));
                            $impact = $key > now()->toDateString() ? 'Belum masuk periode berjalan' : ($entry && $entry->validation_status === 'approved' ? 'Dihitung' : 'Masuk sebagai 0%');
                            $exportValue = match ($task->tracking_mode) {
                                'numeric' => $entry?->value_number ?? '',
                                'text' => $entry?->value_text ?? '',
                                default => $entry?->value_checklist === null ? '' : ($entry->value_checklist ? 'Ya' : 'Tidak'),
                            };
                            fputcsv($out, array_merge($base, [$key, $exportValue,
                                $task->formatValue($assignee->individual_target), $status, round($score, 2), $impact, round($percentage, 2)]));
                        }
                    } else {
                        $entry = $entries->get('once');
                        $score = $entry ? $progress->entryPercentage($entry, $assignee) : 0;
                        $exportValue = match ($task->tracking_mode) {
                            'numeric' => $entry?->value_number ?? '',
                            'text' => $entry?->value_text ?? '',
                            default => $entry?->value_checklist === null ? '' : ($entry->value_checklist ? 'Ya' : 'Tidak'),
                        };
                        fputcsv($out, array_merge($base, [$task->period_end?->format('Y-m-d') ?? '-',
                            $exportValue,
                            $task->formatValue($assignee->individual_target), $this->statusLabel($entry?->validation_status, $entry), round($score, 2),
                            $entry && $entry->validation_status === 'approved' ? 'Dihitung' : 'Dihitung sebagai 0%', round($percentage, 2)]));
                    }
                }
            });
            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function exportRoles($viewer): array
    {
        if ($viewer->hasRole('superadmin') || $viewer->hasAnyRole([
            'owner', 'ketua', 'direktur_utama', 'direktur_bisnis', 'direktur_operasional',
        ])) return ['kadiv', 'staff', 'fo', 'manager', 'korwil'];
        if ($viewer->hasRole('kadiv')) return ['staff', 'fo', 'manager', 'korwil'];
        if ($viewer->hasRole('korwil')) return ['manager', 'fo'];
        if ($viewer->hasRole('manager')) return ['fo'];
        if ($viewer->hasRole('staff')) return [];

        return ['fo', 'manager', 'korwil'];
    }

    private function statusLabel(?string $status, $entry = null): string
    {
        if ($status === 'approved' && $entry?->corrections?->isNotEmpty()) {
            return 'Diterima - dikoreksi';
        }
        return match ($status) {
            'approved' => 'Diterima',
            'rejected' => 'Ditolak',
            'checked' => 'Menunggu persetujuan',
            'pending' => 'Menunggu atasan',
            default => 'Belum diisi',
        };
    }
}
