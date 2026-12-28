<?php

namespace App\Services\ELearning;

use App\Models\ELearning\ELearningAssignment;
use App\Models\ELearning\ELearningCourse;
use App\Models\ELearning\ELearningModule;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ELearningCsvExportService
{
    public const PERIODE_REGEX = '/^\d{4}-(0[1-9]|1[0-2])$/';

    public function __construct(
        private readonly ELearningPermissionService $permissions,
        private readonly MonitoringReportService $reports,
        private readonly TimezoneResolverService $timezoneResolver,
    ) {}

    public function exportCourse(User $viewer, ELearningCourse $course, ?string $periode = null): StreamedResponse
    {
        $course->load(['courseDivisions.division', 'items']);
        $divisionColumns = $course->courseDivisions
            ->map(fn ($cd) => $cd->division)
            ->filter()
            ->values();

        $moduleToDivision = [];
        foreach ($course->items as $item) {
            if ($item->module_id && $item->division_id) {
                $moduleToDivision[(int) $item->module_id] = (int) $item->division_id;
            }
        }

        $query = ELearningAssignment::query()
            ->where('assignable_type', ELearningCourse::class)
            ->where('assignable_id', $course->id)
            ->whereNull('parent_assignment_id')
            ->with(['user.roles', 'assignedBranch', 'assignedBy', 'children'])
            ->orderBy('participant_name_snapshot')
            ->orderBy('id');

        if (! $this->permissions->hasGlobalMonitoringAccess($viewer)) {
            $branchIds = $this->scopedBranchIds($viewer);
            if ($branchIds->isEmpty()) {
                $query->whereRaw('1 = 0');
            } else {
                $query->whereIn('assigned_branch_id', $branchIds);
            }
        }

        $this->applyPeriodeFilter($query, $periode);

        $headers = array_merge(
            ['Nama Karyawan', 'Role', 'Cabang', 'Pemberi Tugas', 'Periode Tugas', 'Tanggal Selesai'],
            $divisionColumns->map(fn ($div): string => 'Nilai '.$div->name)->all(),
            ['Nilai Akhir Event', 'Status', 'Kode Sertifikat']
        );

        $suffix = $periode ? '-'.$periode : '';
        $filename = 'export-event-'.$course->id.$suffix.'.csv';

        return $this->streamCsv($filename, $headers, function ($handle) use ($query, $divisionColumns, $moduleToDivision): void {
            $query->chunk(200, function ($rows) use ($handle, $divisionColumns, $moduleToDivision): void {
                foreach ($rows as $assignment) {
                    $tz = $this->timezoneResolver->resolveForAssignment($assignment);
                    $role = $assignment->user?->roles?->first()?->name ?: $assignment->participant_role_snapshot;
                    $branch = $assignment->participant_branch_snapshot ?: $assignment->assignedBranch?->name ?: 'Head Office';
                    $assigner = $assignment->assigned_by_name_snapshot ?: ($assignment->assignedBy?->name ?? 'Supervisor');

                    $scoresByDiv = [];
                    foreach ($assignment->children as $child) {
                        $divId = $moduleToDivision[(int) $child->assignable_id] ?? null;
                        if ($divId === null) {
                            continue;
                        }
                        $score = $child->final_score ?? $child->pg_score;
                        if ($score !== null) {
                            $scoresByDiv[$divId][] = (float) $score;
                        }
                    }

                    $divValues = $divisionColumns->map(function ($div) use ($scoresByDiv): string {
                        $list = $scoresByDiv[$div->id] ?? [];
                        if (empty($list)) {
                            return '-';
                        }

                        return number_format(array_sum($list) / count($list), 1);
                    })->all();

                    fputcsv($handle, array_merge(
                        [
                            $assignment->user?->name ?: $assignment->participant_name_snapshot,
                            strtoupper(str_replace('_', ' ', (string) $role)),
                            $branch,
                            $assigner,
                            $assignment->assigned_at ? $assignment->assigned_at->copy()->setTimezone($tz)->format('Y-m-d H:i') : '-',
                            $assignment->completed_at ? $assignment->completed_at->copy()->setTimezone($tz)->format('Y-m-d H:i') : '-',
                        ],
                        $divValues,
                        [
                            $assignment->final_score !== null ? number_format((float) $assignment->final_score, 1) : '-',
                            $this->statusLabel($assignment),
                            $assignment->certificate_code ?: '-',
                        ]
                    ));
                }
            });
        });
    }

    public function exportModule(User $viewer, ELearningModule $module, ?string $periode = null): StreamedResponse
    {
        $query = ELearningAssignment::query()
            ->where('assignable_type', ELearningModule::class)
            ->where('assignable_id', $module->id)
            ->with(['user.roles', 'assignedBranch', 'assignedBy', 'parent.assignable'])
            ->orderByDesc('assigned_at')
            ->orderByDesc('id');

        if (! $this->permissions->hasGlobalMonitoringAccess($viewer)) {
            $branchIds = $this->scopedBranchIds($viewer);
            if ($branchIds->isEmpty()) {
                $query->whereRaw('1 = 0');
            } else {
                $query->whereIn('assigned_branch_id', $branchIds);
            }
        }

        $this->applyPeriodeFilter($query, $periode);

        $headers = [
            'Nama Karyawan',
            'Role',
            'Cabang',
            'Konteks',
            'Penugasan Ke',
            'Versi Modul',
            'Pemberi Tugas',
            'Tanggal Tugas',
            'Tenggat',
            'Tanggal Lulus',
            'Skor Pre-Test',
            'Skor PG',
            'Skor Esai',
            'Nilai Akhir',
            'Jumlah Percobaan',
            'Status',
        ];

        $suffix = $periode ? '-'.$periode : '';
        $filename = 'export-modul-'.$module->id.$suffix.'.csv';

        return $this->streamCsv($filename, $headers, function ($handle) use ($query, $module): void {
            $query->chunk(200, function ($rows) use ($handle, $module): void {
                foreach ($rows as $assignment) {
                    $tz = $this->timezoneResolver->resolveForAssignment($assignment);
                    $role = $assignment->user?->roles?->first()?->name ?: $assignment->participant_role_snapshot;
                    $branch = $assignment->participant_branch_snapshot ?: $assignment->assignedBranch?->name ?: 'Head Office';
                    $assigner = $assignment->assigned_by_name_snapshot ?: ($assignment->assignedBy?->name ?? 'Supervisor');
                    $context = $assignment->parent?->assignable?->title
                        ? 'Event: '.$assignment->parent->assignable->title
                        : 'Satuan';

                    fputcsv($handle, [
                        $assignment->user?->name ?: $assignment->participant_name_snapshot,
                        strtoupper(str_replace('_', ' ', (string) $role)),
                        $branch,
                        $context,
                        (int) $assignment->assignment_sequence,
                        'v'.$module->version_label,
                        $assigner,
                        $assignment->assigned_at ? $assignment->assigned_at->copy()->setTimezone($tz)->format('Y-m-d H:i') : '-',
                        $assignment->due_date ? $assignment->due_date->copy()->setTimezone($tz)->format('Y-m-d H:i') : '-',
                        $assignment->completed_at ? $assignment->completed_at->copy()->setTimezone($tz)->format('Y-m-d H:i') : '-',
                        $assignment->pre_test_score !== null ? number_format((float) $assignment->pre_test_score, 1) : '-',
                        $assignment->pg_score !== null ? number_format((float) $assignment->pg_score, 1) : '-',
                        $assignment->essay_score !== null ? number_format((float) $assignment->essay_score, 1) : '-',
                        $assignment->final_score !== null ? number_format((float) $assignment->final_score, 1) : '-',
                        (int) $assignment->attempt_count,
                        $this->statusLabel($assignment),
                    ]);
                }
            });
        });
    }

    public function exportEmployeeProfile(User $employee, ?string $periode = null): StreamedResponse
    {
        $query = ELearningAssignment::query()
            ->where('user_id', $employee->id)
            ->with([
                'assignable' => fn (MorphTo $morphTo) => $morphTo->morphWith([
                    ELearningModule::class => ['division'],
                ]),
                'parent.assignable',
                'assignedBranch',
                'assignedBy',
            ])
            ->orderByRaw('COALESCE(completed_at, updated_at, assigned_at) DESC')
            ->orderByDesc('id');

        $this->applyPeriodeFilter($query, $periode);

        $headers = [
            'Tipe',
            'Judul Materi / Event',
            'Konteks Event',
            'Penugasan Ke',
            'Versi Modul',
            'Pemberi Tugas',
            'Cabang',
            'Tanggal Tugas',
            'Tenggat',
            'Tanggal Selesai',
            'Skor Pre-Test',
            'Skor PG',
            'Skor Esai',
            'Nilai Akhir',
            'Jumlah Percobaan',
            'Status',
            'Kode Sertifikat',
        ];

        $suffix = $periode ? '-'.$periode : '';
        $filename = 'export-profil-'.$employee->id.$suffix.'.csv';

        return $this->streamCsv($filename, $headers, function ($handle) use ($query): void {
            $query->chunk(200, function ($rows) use ($handle): void {
                foreach ($rows as $assignment) {
                    $tz = $this->timezoneResolver->resolveForAssignment($assignment);
                    $isCourse = $assignment->assignable_type === ELearningCourse::class;
                    $branch = $assignment->participant_branch_snapshot ?: $assignment->assignedBranch?->name ?: 'Head Office';
                    $assigner = $assignment->assigned_by_name_snapshot ?: ($assignment->assignedBy?->name ?? 'Supervisor');

                    fputcsv($handle, [
                        $isCourse ? 'Event Besar' : 'Modul',
                        $assignment->assignable?->title ?? 'Materi E-Learning',
                        $assignment->parent?->assignable?->title ?? ($isCourse ? '-' : 'Satuan'),
                        (int) $assignment->assignment_sequence,
                        'v'.$assignment->module_version_label,
                        $assigner,
                        $branch,
                        $assignment->assigned_at ? $assignment->assigned_at->copy()->setTimezone($tz)->format('Y-m-d H:i') : '-',
                        $assignment->due_date ? $assignment->due_date->copy()->setTimezone($tz)->format('Y-m-d H:i') : '-',
                        $assignment->completed_at ? $assignment->completed_at->copy()->setTimezone($tz)->format('Y-m-d H:i') : '-',
                        $assignment->pre_test_score !== null ? number_format((float) $assignment->pre_test_score, 1) : '-',
                        $assignment->pg_score !== null ? number_format((float) $assignment->pg_score, 1) : '-',
                        $assignment->essay_score !== null ? number_format((float) $assignment->essay_score, 1) : '-',
                        $assignment->final_score !== null ? number_format((float) $assignment->final_score, 1) : '-',
                        (int) $assignment->attempt_count,
                        $this->statusLabel($assignment),
                        $assignment->certificate_code ?: '-',
                    ]);
                }
            });
        });
    }

    /** @param array<string, mixed> $filters */
    public function exportMonitoringSummary(User $viewer, array $filters = [], string $sort = 'priority'): StreamedResponse
    {
        $query = $this->reports->employeesQuery($viewer, $filters, $sort);
        $periode = $filters['periode'] ?? null;
        $suffix = $periode ? '-'.$periode : '';
        $filename = 'monitoring-ringkasan-karyawan'.$suffix.'.csv';

        $headers = [
            'Nama',
            'Role',
            'Cabang',
            'Total Tugas',
            'Lulus',
            'Sedang Berjalan',
            'Under Review',
            'Terlambat',
            'Gagal',
            'Rata-rata Nilai',
        ];

        return $this->streamCsv($filename, $headers, function ($handle) use ($query): void {
            $query->chunk(100, function ($employees) use ($handle): void {
                foreach ($employees as $employee) {
                    $rawRole = (string) ($employee->roles->first()?->name ?? 'staff');
                    $roleLabel = ['fo' => 'FO', 'manager' => 'Area Manager (AM)', 'korwil' => 'Korwil'][$rawRole]
                        ?? strtoupper(str_replace('_', ' ', $rawRole));

                    $branches = $employee->branches;
                    $branchName = $branches->isNotEmpty()
                        ? $branches->pluck('name')->implode(', ')
                        : ($employee->division?->name ?: 'Head Office');

                    $overdueCount = $employee->eLearningAssignments
                        ->filter(fn (ELearningAssignment $a): bool => ! in_array($a->status, ['passed', 'excused'], true) && $a->is_overdue)
                        ->count();

                    $avg = $employee->assignments_avg_final_score;

                    fputcsv($handle, [
                        $employee->name,
                        $roleLabel,
                        $branchName,
                        (int) ($employee->total_assignments_count ?? 0),
                        (int) ($employee->passed_assignments_count ?? 0),
                        (int) ($employee->in_progress_assignments_count ?? 0),
                        (int) ($employee->waiting_review_assignments_count ?? 0),
                        $overdueCount,
                        (int) ($employee->failed_assignments_count ?? 0),
                        $avg !== null ? number_format((float) $avg, 1) : '-',
                    ]);
                }
            });
        });
    }

    /** @param array<string, mixed> $filters */
    public function exportMonitoringDetailed(User $viewer, array $filters = [], string $sort = 'priority'): StreamedResponse
    {
        $query = $this->reports->assignmentsQuery($viewer, $filters, $sort)
            ->with(['assignedBy']);

        $periode = $filters['periode'] ?? null;
        $suffix = $periode ? '-'.$periode : '';
        $filename = 'monitoring-rincian-penugasan'.$suffix.'.csv';

        $headers = [
            'Nama Karyawan',
            'Role',
            'Cabang',
            'Tipe',
            'Judul Materi / Event',
            'Konteks Event',
            'Penugasan Ke',
            'Versi Modul',
            'Pemberi Tugas',
            'Tanggal Tugas',
            'Tenggat',
            'Tanggal Selesai',
            'Skor Pre-Test',
            'Skor PG',
            'Skor Esai',
            'Nilai Akhir',
            'Jumlah Percobaan',
            'Status',
            'Terlambat',
            'Kode Sertifikat',
        ];

        return $this->streamCsv($filename, $headers, function ($handle) use ($query): void {
            $query->chunk(200, function ($rows) use ($handle): void {
                foreach ($rows as $assignment) {
                    $tz = $this->timezoneResolver->resolveForAssignment($assignment);
                    $isCourse = $assignment->assignable_type === ELearningCourse::class;
                    $role = $assignment->user?->roles?->first()?->name ?: $assignment->participant_role_snapshot;
                    $branch = $assignment->participant_branch_snapshot ?: $assignment->assignedBranch?->name ?: 'Head Office';
                    $assigner = $assignment->assigned_by_name_snapshot ?: ($assignment->assignedBy?->name ?? 'Supervisor');
                    $isOverdue = ! in_array($assignment->status, ['passed', 'excused'], true) && $assignment->is_overdue;

                    fputcsv($handle, [
                        $assignment->user?->name ?: $assignment->participant_name_snapshot,
                        strtoupper(str_replace('_', ' ', (string) $role)),
                        $branch,
                        $isCourse ? 'Event Besar' : 'Modul',
                        $assignment->assignable?->title ?: ($assignment->parent?->assignable?->title ?: 'Materi E-Learning'),
                        $assignment->parent?->assignable?->title ?? ($isCourse ? '-' : 'Satuan'),
                        (int) $assignment->assignment_sequence,
                        'v'.$assignment->module_version_label,
                        $assigner,
                        $assignment->assigned_at ? $assignment->assigned_at->copy()->setTimezone($tz)->format('Y-m-d H:i') : '-',
                        $assignment->due_date ? $assignment->due_date->copy()->setTimezone($tz)->format('Y-m-d H:i') : '-',
                        $assignment->completed_at ? $assignment->completed_at->copy()->setTimezone($tz)->format('Y-m-d H:i') : '-',
                        $assignment->pre_test_score !== null ? number_format((float) $assignment->pre_test_score, 1) : '-',
                        $assignment->pg_score !== null ? number_format((float) $assignment->pg_score, 1) : '-',
                        $assignment->essay_score !== null ? number_format((float) $assignment->essay_score, 1) : '-',
                        $assignment->final_score !== null ? number_format((float) $assignment->final_score, 1) : '-',
                        (int) $assignment->attempt_count,
                        $this->statusLabel($assignment),
                        $isOverdue ? 'Ya' : 'Tidak',
                        $assignment->certificate_code ?: '-',
                    ]);
                }
            });
        });
    }

    public function applyPeriodeFilter(Builder $query, ?string $periode): Builder
    {
        if ($periode === null || $periode === '' || preg_match(self::PERIODE_REGEX, $periode) !== 1) {
            return $query;
        }

        $start = Carbon::createFromFormat('Y-m', $periode, config('app.timezone'))->startOfMonth()->format('Y-m-d H:i:s');
        $end = Carbon::createFromFormat('Y-m', $periode, config('app.timezone'))->endOfMonth()->format('Y-m-d H:i:s');

        return $query->where(function (Builder $q) use ($start, $end): void {
            $q->whereBetween('e_learning_assignments.assigned_at', [$start, $end])
                ->orWhereBetween('e_learning_assignments.completed_at', [$start, $end]);
        });
    }

    private function streamCsv(string $filename, array $headers, callable $writer): StreamedResponse
    {
        return response()->streamDownload(function () use ($headers, $writer): void {
            $handle = fopen('php://output', 'w');
            fwrite($handle, "\xEF\xBB\xBF");
            fputcsv($handle, $headers);
            $writer($handle);
            fclose($handle);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Cache-Control' => 'no-store, no-cache, must-revalidate',
        ]);
    }

    private function statusLabel(ELearningAssignment $assignment): string
    {
        return match ($assignment->status) {
            'assigned' => 'Belum Mulai',
            'pre_test_pending' => 'Wajib Pre-Test',
            'in_progress' => 'Sedang Berjalan',
            'post_test_pending' => 'Siap Post-Test',
            'waiting_essay_review' => 'Menunggu Koreksi (Under Review)',
            'remedial' => 'Remedial',
            'passed' => 'Lulus',
            'failed' => 'Gagal',
            'excused' => 'Dikecualikan (Kendala Materi)',
            default => strtoupper(str_replace('_', ' ', (string) $assignment->status)),
        };
    }

    private function scopedBranchIds(User $viewer)
    {
        if ($viewer->hasRole('korwil')) {
            return $viewer->branches()->where('branches.is_active', true)->pluck('branches.id');
        }

        if ($this->permissions->isAreaManagerOnly($viewer)) {
            $ids = $viewer->managedBranches()->where('branches.is_active', true)->pluck('branches.id');

            return $ids->isEmpty()
                ? $viewer->branches()->where('branches.is_active', true)->pluck('branches.id')
                : $ids;
        }

        return collect();
    }
}
