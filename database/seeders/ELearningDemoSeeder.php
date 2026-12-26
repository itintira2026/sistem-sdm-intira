<?php

namespace Database\Seeders;

use App\Models\Branch;
use App\Models\Division;
use App\Models\ELearning\ELearningAssessment;
use App\Models\ELearning\ELearningAssignment;
use App\Models\ELearning\ELearningCourse;
use App\Models\ELearning\ELearningCourseDivision;
use App\Models\ELearning\ELearningCourseItem;
use App\Models\ELearning\ELearningModule;
use App\Models\ELearning\ELearningQuestion;
use App\Models\ELearning\ELearningQuestionOption;
use App\Models\ELearning\ELearningWatchLog;
use App\Models\User;
use App\Services\ELearning\TimezoneResolverService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class ELearningDemoSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment(['local', 'testing', 'staging'])) {
            return;
        }

        DB::transaction(function (): void {
            $divisions = Division::query()->orderBy('id')->take(2)->get();
            $primaryDivision = $divisions->get(0);
            $secondaryDivision = $divisions->get(1) ?? $primaryDivision;

            $creator = User::query()
                ->where('is_active', true)
                ->whereHas('roles', fn ($q) => $q->whereIn('name', ['superadmin', 'hr', 'kadiv']))
                ->orderBy('id')
                ->first() ?? User::query()->orderBy('id')->first();

            $creatorRole = $creator?->getRoleNames()->first() ?? 'hr';

            $youtubeModule = ELearningModule::updateOrCreate(
                ['slug' => 'demo-pengenalan-sop-pelayanan-fo'],
                [
                    'title' => 'Demo: Pengenalan SOP Pelayanan FO',
                    'description' => 'Materi video pengenalan standar operasional pelayanan Front Office.',
                    'division_id' => $primaryDivision?->id,
                    'content_type' => 'youtube',
                    'content_url' => 'https://www.youtube.com/watch?v=dQw4w9WgXcQ',
                    'file_path' => null,
                    'zoom_passcode' => null,
                    'min_duration_seconds' => 120,
                    'youtube_duration_seconds' => 180,
                    'is_public_library' => true,
                    'version' => 1,
                    'owner_role' => $creatorRole,
                    'owner_division_id' => $primaryDivision?->id,
                    'created_by' => $creator?->id,
                    'is_active' => true,
                ]
            );

            $pdfModule = ELearningModule::updateOrCreate(
                ['slug' => 'demo-panduan-kepatuhan-operasional-cabang'],
                [
                    'title' => 'Demo: Panduan Kepatuhan Operasional Cabang',
                    'description' => 'Dokumen PDF pedoman kepatuhan operasional harian di cabang.',
                    'division_id' => $secondaryDivision?->id,
                    'content_type' => 'pdf',
                    'content_url' => null,
                    'file_path' => 'e-learning/demo/panduan-kepatuhan.pdf',
                    'zoom_passcode' => null,
                    'min_duration_seconds' => 60,
                    'youtube_duration_seconds' => null,
                    'is_public_library' => true,
                    'version' => 1,
                    'owner_role' => $creatorRole,
                    'owner_division_id' => $secondaryDivision?->id,
                    'created_by' => $creator?->id,
                    'is_active' => true,
                ]
            );

            $assessmentModule = ELearningModule::updateOrCreate(
                ['slug' => 'demo-evaluasi-praktik-upload-berkas'],
                [
                    'title' => 'Demo: Evaluasi Praktik & Upload Berkas',
                    'description' => 'Evaluasi studi kasus esai dan unggah bukti kerja lapangan.',
                    'division_id' => $primaryDivision?->id,
                    'content_type' => 'assessment_only',
                    'content_url' => null,
                    'file_path' => null,
                    'zoom_passcode' => null,
                    'min_duration_seconds' => 0,
                    'youtube_duration_seconds' => null,
                    'is_public_library' => false,
                    'version' => 1,
                    'owner_role' => $creatorRole,
                    'owner_division_id' => $primaryDivision?->id,
                    'created_by' => $creator?->id,
                    'is_active' => true,
                ]
            );

            $this->seedModuleAssessments($youtubeModule, includePreTest: true, includeFileQuestion: false);
            $this->seedModuleAssessments($pdfModule, includePreTest: false, includeFileQuestion: false);
            $this->seedModuleAssessments($assessmentModule, includePreTest: false, includeFileQuestion: true);

            $course = ELearningCourse::updateOrCreate(
                ['title' => 'Demo: Program Onboarding & Kepatuhan Intira'],
                [
                    'description' => 'Program pelatihan terpadu lintas divisi untuk karyawan operasional.',
                    'start_date' => now()->toDateString(),
                    'end_date' => now()->addDays(14)->toDateString(),
                    'target_role' => 'fo',
                    'module_selection_deadline' => now()->addDays(3),
                    'status' => 'published',
                    'owner_role' => $creatorRole,
                    'owner_division_id' => $primaryDivision?->id,
                    'created_by' => $creator?->id,
                    'is_active' => true,
                ]
            );

            foreach ($divisions as $division) {
                ELearningCourseDivision::updateOrCreate(
                    [
                        'course_id' => $course->id,
                        'division_id' => $division->id,
                    ],
                    [
                        'is_completed' => true,
                        'completed_by_user_id' => $creator?->id,
                        'completed_at' => now(),
                    ]
                );
            }

            $courseModules = [
                [$youtubeModule, $primaryDivision?->id, 1, true],
                [$pdfModule, $secondaryDivision?->id, 2, true],
                [$assessmentModule, $primaryDivision?->id, 3, true],
            ];

            foreach ($courseModules as [$module, $divisionId, $sortOrder, $isMandatory]) {
                ELearningCourseItem::updateOrCreate(
                    [
                        'course_id' => $course->id,
                        'module_id' => $module->id,
                    ],
                    [
                        'locked_module_version' => $module->version,
                        'division_id' => $divisionId,
                        'sort_order' => $sortOrder,
                        'is_mandatory' => $isMandatory,
                    ]
                );
            }

            $learner = User::query()
                ->where('is_active', true)
                ->whereHas('roles', fn ($q) => $q->where('name', 'fo'))
                ->orderBy('id')
                ->first() ?? User::query()->where('is_active', true)->orderBy('id')->first();

            if ($learner !== null) {
                $this->seedSampleAssignments($course, $youtubeModule, $pdfModule, $assessmentModule, $learner, $creator, $creatorRole);
            }
        });
    }

    private function seedModuleAssessments(ELearningModule $module, bool $includePreTest, bool $includeFileQuestion): void
    {
        if ($includePreTest) {
            $preTest = ELearningAssessment::updateOrCreate(
                [
                    'module_id' => $module->id,
                    'type' => 'pre_test',
                ],
                [
                    'passing_grade' => null,
                    'max_attempts' => 1,
                    'time_limit_minutes' => 10,
                    'shuffle_questions' => true,
                    'shuffle_options' => true,
                    'is_active' => true,
                ]
            );

            $this->seedMcqQuestion(
                $preTest,
                1,
                'Apa tujuan utama penerapan SOP pelayanan standar di cabang?',
                [
                    ['Menjaga konsistensi kualitas layanan dan kepatuhan operasional', true],
                    ['Mengurangi jam operasional cabang secara sepihak', false],
                    ['Menghapus pencatatan harian Front Office', false],
                    ['Mengabaikan verifikasi dokumen nasabah', false],
                ]
            );
        }

        $postTest = ELearningAssessment::updateOrCreate(
            [
                'module_id' => $module->id,
                'type' => 'post_test',
            ],
            [
                'passing_grade' => 80,
                'max_attempts' => 3,
                'time_limit_minutes' => 20,
                'shuffle_questions' => true,
                'shuffle_options' => true,
                'is_active' => true,
            ]
        );

        $this->seedMcqQuestion(
            $postTest,
            1,
            'Langkah pertama saat menerima berkas permohonan nasabah di loket adalah?',
            [
                ['Memeriksa kelengkapan dan keabsahan identitas nasabah sesuai SOP', true],
                ['Langsung menyetujui tanpa pengecekan dokumen', false],
                ['Menunda pencatatan hingga akhir bulan', false],
                ['Menyerahkan berkas ke pihak luar cabang', false],
            ]
        );

        ELearningQuestion::updateOrCreate(
            [
                'assessment_id' => $postTest->id,
                'sort_order' => 2,
            ],
            [
                'question_type' => 'essay',
                'question_text' => 'Jelaskan langkah penanganan jika ditemukan selisih dokumen saat pengecekan harian.',
                'points' => 20,
                'grading_guide' => 'Nilai penuh jika menyebutkan verifikasi ulang, pencatatan kronologi, dan eskalasi ke Area Manager.',
                'is_active' => true,
            ]
        );

        if ($includeFileQuestion) {
            ELearningQuestion::updateOrCreate(
                [
                    'assessment_id' => $postTest->id,
                    'sort_order' => 3,
                ],
                [
                    'question_type' => 'file_upload',
                    'question_text' => 'Unggah contoh formulir checklist pemeriksaan harian (PDF/gambar, maks. 5 MB).',
                    'points' => 30,
                    'grading_guide' => 'Pastikan lampiran terbaca jelas, mencantumkan tanggal dan tanda tangan pemeriksa.',
                    'is_active' => true,
                ]
            );
        }
    }

    private function seedMcqQuestion(ELearningAssessment $assessment, int $sortOrder, string $text, array $options): void
    {
        $question = ELearningQuestion::updateOrCreate(
            [
                'assessment_id' => $assessment->id,
                'sort_order' => $sortOrder,
            ],
            [
                'question_type' => 'multiple_choice',
                'question_text' => $text,
                'points' => 10,
                'grading_guide' => null,
                'is_active' => true,
            ]
        );

        if ($question->options()->count() === 0) {
            foreach ($options as [$optionText, $isCorrect]) {
                ELearningQuestionOption::create([
                    'question_id' => $question->id,
                    'option_text' => $optionText,
                    'is_correct' => $isCorrect,
                ]);
            }
        }
    }

    private function seedSampleAssignments(
        ELearningCourse $course,
        ELearningModule $youtubeModule,
        ELearningModule $pdfModule,
        ELearningModule $assessmentModule,
        User $learner,
        ?User $creator,
        string $creatorRole
    ): void {
        $branch = $learner->branches()->orderBy('branches.id')->first() ?? Branch::query()->orderBy('id')->first();
        $learnerRole = $learner->getRoleNames()->first() ?? 'fo';
        $dueDate = app(TimezoneResolverService::class)->parseDueDateInBranch(
            now()->addDays(7)->toDateString(),
            app(TimezoneResolverService::class)->resolveForBranch($branch)
        );

        $courseAssignment = ELearningAssignment::updateOrCreate(
            [
                'user_id' => $learner->id,
                'parent_assignment_key' => 0,
                'assignable_type' => ELearningCourse::class,
                'assignable_id' => $course->id,
                'assignment_sequence' => 1,
            ],
            [
                'participant_name_snapshot' => $learner->name,
                'participant_role_snapshot' => $learnerRole,
                'participant_branch_snapshot' => $branch?->name,
                'parent_assignment_id' => null,
                'module_version' => 1,
                'assigned_by_user_id' => $creator?->id,
                'assigned_by_role' => $creatorRole,
                'assigned_branch_id' => $branch?->id,
                'assigned_at' => now(),
                'due_date' => $dueDate,
                'status' => 'in_progress',
            ]
        );

        $ytAssignment = ELearningAssignment::updateOrCreate(
            [
                'user_id' => $learner->id,
                'parent_assignment_key' => $courseAssignment->id,
                'assignable_type' => ELearningModule::class,
                'assignable_id' => $youtubeModule->id,
                'assignment_sequence' => 1,
            ],
            [
                'participant_name_snapshot' => $learner->name,
                'participant_role_snapshot' => $learnerRole,
                'participant_branch_snapshot' => $branch?->name,
                'parent_assignment_id' => $courseAssignment->id,
                'module_version' => $youtubeModule->version,
                'assigned_by_user_id' => $creator?->id,
                'assigned_by_role' => $creatorRole,
                'assigned_branch_id' => $branch?->id,
                'assigned_at' => now(),
                'due_date' => $dueDate,
                'status' => 'in_progress',
                'watched_seconds' => 60,
                'max_watched_seconds' => 60,
                'material_opened_at' => now()->subMinutes(5),
            ]
        );

        ELearningAssignment::updateOrCreate(
            [
                'user_id' => $learner->id,
                'parent_assignment_key' => $courseAssignment->id,
                'assignable_type' => ELearningModule::class,
                'assignable_id' => $pdfModule->id,
                'assignment_sequence' => 1,
            ],
            [
                'participant_name_snapshot' => $learner->name,
                'participant_role_snapshot' => $learnerRole,
                'participant_branch_snapshot' => $branch?->name,
                'parent_assignment_id' => $courseAssignment->id,
                'module_version' => $pdfModule->version,
                'assigned_by_user_id' => $creator?->id,
                'assigned_by_role' => $creatorRole,
                'assigned_branch_id' => $branch?->id,
                'assigned_at' => now(),
                'due_date' => $dueDate,
                'status' => 'assigned',
            ]
        );

        ELearningAssignment::updateOrCreate(
            [
                'user_id' => $learner->id,
                'parent_assignment_key' => $courseAssignment->id,
                'assignable_type' => ELearningModule::class,
                'assignable_id' => $assessmentModule->id,
                'assignment_sequence' => 1,
            ],
            [
                'participant_name_snapshot' => $learner->name,
                'participant_role_snapshot' => $learnerRole,
                'participant_branch_snapshot' => $branch?->name,
                'parent_assignment_id' => $courseAssignment->id,
                'module_version' => $assessmentModule->version,
                'assigned_by_user_id' => $creator?->id,
                'assigned_by_role' => $creatorRole,
                'assigned_branch_id' => $branch?->id,
                'assigned_at' => now(),
                'due_date' => $dueDate,
                'status' => 'post_test_pending',
            ]
        );

        // Standalone module assignment (independent of Course context)
        ELearningAssignment::updateOrCreate(
            [
                'user_id' => $learner->id,
                'parent_assignment_key' => 0,
                'assignable_type' => ELearningModule::class,
                'assignable_id' => $youtubeModule->id,
                'assignment_sequence' => 1,
            ],
            [
                'participant_name_snapshot' => $learner->name,
                'participant_role_snapshot' => $learnerRole,
                'participant_branch_snapshot' => $branch?->name,
                'parent_assignment_id' => null,
                'module_version' => $youtubeModule->version,
                'assigned_by_user_id' => $creator?->id,
                'assigned_by_role' => $creatorRole,
                'assigned_branch_id' => $branch?->id,
                'assigned_at' => now(),
                'due_date' => $dueDate,
                'status' => 'pre_test_pending',
            ]
        );

        if ($ytAssignment->watchLogs()->count() === 0) {
            ELearningWatchLog::create([
                'assignment_id' => $ytAssignment->id,
                'started_at' => now()->subMinutes(5),
                'ended_at' => now()->subMinutes(4),
                'duration_seconds' => 60,
                'is_completed_session' => false,
            ]);
        }
    }
}
