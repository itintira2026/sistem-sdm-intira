<?php

namespace App\Services\ELearning;

use App\Models\ELearning\ELearningAssignment;
use App\Models\ELearning\ELearningCourse;
use App\Models\ELearning\ELearningModule;

class CertificateDataService
{
    /** @return array<string, mixed> */
    public function forAssignment(ELearningAssignment $assignment): array
    {
        $assignment->loadMissing(['user.roles', 'assignedBy.roles', 'assignedBranch', 'assignable', 'parent.assignable']);
        $module = $assignment->assignable_type === ELearningModule::class ? $assignment->assignable : null;
        $course = $assignment->assignable_type === ELearningCourse::class
            ? $assignment->assignable
            : ($assignment->parent?->assignable instanceof ELearningCourse ? $assignment->parent->assignable : null);

        if ($module) {
            $module->loadMissing(['creator.roles', 'ownerDivision', 'division']);
        }
        if ($course) {
            $course->loadMissing(['ownerDivision', 'courseDivisions.division', 'items.division']);
        }

        $divisionBreakdown = [];
        $courseModulesCount = 0;

        if ($assignment->assignable_type === ELearningCourse::class && $course) {
            $assignment->loadMissing(['children.assignable.ownerDivision', 'children.assignable.division']);
            $itemDivisionByModule = $course->items->keyBy('module_id');
            $buckets = [];

            foreach ($course->courseDivisions as $courseDivision) {
                if ($courseDivision->division) {
                    $buckets[$courseDivision->division->id] = [
                        'divisionId' => $courseDivision->division->id,
                        'divisionName' => $courseDivision->division->name,
                        'modulesCount' => 0,
                        'passedCount' => 0,
                        'scores' => [],
                    ];
                }
            }

            foreach ($assignment->children as $child) {
                $courseModulesCount++;
                $childModule = $child->assignable instanceof ELearningModule ? $child->assignable : null;
                $division = $itemDivisionByModule->get($child->assignable_id)?->division
                    ?? $childModule?->ownerDivision
                    ?? $childModule?->division;

                $divKey = $division?->id ?? 0;
                $divName = $division?->name ?? 'Lintas Divisi';

                if (! isset($buckets[$divKey])) {
                    $buckets[$divKey] = [
                        'divisionId' => $division?->id,
                        'divisionName' => $divName,
                        'modulesCount' => 0,
                        'passedCount' => 0,
                        'scores' => [],
                    ];
                }

                $buckets[$divKey]['modulesCount']++;
                if ($child->status === 'passed') {
                    $buckets[$divKey]['passedCount']++;
                }
                if ($child->final_score !== null) {
                    $buckets[$divKey]['scores'][] = (float) $child->final_score;
                }
            }

            foreach ($buckets as $bucket) {
                if ($bucket['modulesCount'] === 0) {
                    continue;
                }

                $avgScore = count($bucket['scores']) > 0
                    ? round(array_sum($bucket['scores']) / count($bucket['scores']), 1)
                    : null;

                $divisionBreakdown[] = [
                    'divisionId' => $bucket['divisionId'],
                    'divisionName' => $bucket['divisionName'],
                    'modulesCount' => $bucket['modulesCount'],
                    'passedCount' => $bucket['passedCount'],
                    'averageScore' => $avgScore,
                    'scoreDisplay' => $avgScore !== null ? number_format($avgScore, 1).'%' : 'Tuntas',
                ];
            }
        }

        $latestPostTestAttempt = $assignment->attempts()
            ->whereHas('assessment', fn ($query) => $query->where('type', 'post_test'))
            ->with('assessment.questions')
            ->latest('id')
            ->first();
        $activePostTest = $module?->assessments()->where('type', 'post_test')->where('is_active', true)->with('questions')->first();
        $postTest = $latestPostTestAttempt?->assessment ?? $activePostTest;
        $hasPostTest = $postTest !== null;
        $hasEssayFileQuestions = $postTest?->questions->contains(
            fn ($question): bool => in_array($question->question_type, ['essay', 'file_upload'], true)
        ) ?? false;

        $participant = $assignment->user;
        $assigner = $assignment->assignedBy;

        $materialOwner = strtoupper($module?->owner_role ?: $course?->owner_role ?: '-');
        $materialDivision = $module?->ownerDivision?->name ?: $module?->division?->name ?: $course?->ownerDivision?->name ?: '-';
        $assignerName = $assignment->assigned_by_name_snapshot ?: $assigner?->name ?: 'Sistem / pengguna yang dihapus';

        return [
            'certificateCode' => $assignment->certificate_code,
            'participantName' => $participant?->name ?: $assignment->participant_name_snapshot,
            'participantRole' => $participant?->getRoleNames()->first() ?: $assignment->participant_role_snapshot,
            'participantBranch' => $participant?->branches()->orderBy('branches.id')->value('branches.name')
                ?: $assignment->participant_branch_snapshot
                ?: $assignment->assignedBranch?->name
                ?: '-',
            'title' => $module?->title ?: $course?->title ?: 'Pembelajaran Intira',
            'eventTitle' => $course?->title,
            'moduleVersion' => $module ? ($module->version_label ?: (($assignment->module_version ?: $module->version).'.0.0')) : null,
            'pgScore' => $assignment->pg_score,
            'essayScore' => $assignment->essay_score,
            'finalScore' => $assignment->final_score,
            'completedAt' => $assignment->completed_at,
            'creatorRole' => $module?->owner_role ?: $course?->owner_role ?: '-',
            'creatorDivision' => $materialDivision,
            'assignerName' => $assignerName,
            'materialOwner' => $materialOwner.' · '.$materialDivision,
            'assignedBy' => $assignerName,
            'hasPostTest' => $hasPostTest,
            'hasEssayFileQuestions' => $hasEssayFileQuestions,
            'divisionBreakdown' => $divisionBreakdown,
            'pgLabel' => $divisionBreakdown !== []
                ? 'Cakupan Event'
                : ($hasPostTest ? 'Skor pilihan ganda' : 'Status Tanpa Tes'),
            'pgValue' => $divisionBreakdown !== []
                ? count($divisionBreakdown).' Divisi · '.$courseModulesCount.' Modul'
                : ($hasPostTest
                    ? ($assignment->pg_score !== null ? number_format($assignment->pg_score, 1).'%' : '—')
                    : 'LULUS'),
        ];
    }
}
