<?php

namespace Tests\Feature\ELearning;

use App\Models\ELearning\ELearningAssessment;
use App\Models\ELearning\ELearningAssignment;
use App\Models\ELearning\ELearningAttempt;
use App\Models\ELearning\ELearningAttemptAnswer;
use App\Models\ELearning\ELearningCourse;
use App\Models\ELearning\ELearningCourseDivision;
use App\Models\ELearning\ELearningCourseItem;
use App\Models\ELearning\ELearningModule;
use App\Models\ELearning\ELearningQuestion;
use App\Models\ELearning\ELearningQuestionOption;
use App\Models\User;
use App\Models\Division;
use App\Services\ELearning\CertificateDataService;
use App\Services\ELearning\ELearningPermissionService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class Phase4CGradingAndCertificateTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        $this->withoutVite();
        foreach ([
            '0001_01_01_000000_create_users_table.php', '2026_01_12_042648_create_permission_tables.php',
            '2026_09_21_100910_create_divisions_table.php', '2026_09_21_100939_add_division_id_to_users_table.php',
            '2026_02_24_132033_create_e_learning_karyawans_table.php',
        ] as $file) {
            (require database_path('migrations/'.$file))->up();
        }
        Schema::create('branches', function (Blueprint $table): void {
            $table->id(); $table->string('name'); $table->string('phone')->default('0800'); $table->text('address')->default('Alamat Uji');
            $table->string('code')->unique(); $table->string('timezone')->default('Asia/Makassar'); $table->string('longitude')->nullable();
            $table->string('latitude')->nullable(); $table->boolean('is_active')->default(true); $table->timestamps();
        });
        Schema::create('branch_users', function (Blueprint $table): void {
            $table->id(); $table->foreignId('branch_id')->constrained('branches')->cascadeOnDelete(); $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->boolean('is_manager')->default(false); $table->boolean('is_active')->default(true); $table->timestamps();
        });
        foreach (range(1, 11) as $i) {
            $table = [1=>'modules',2=>'courses',3=>'course_divisions',4=>'course_items',5=>'assessments',6=>'questions',7=>'question_options',8=>'assignments',9=>'attempts',10=>'attempt_answers',11=>'watch_logs'][$i];
            (require database_path(sprintf('migrations/2026_12_03_%06d_create_e_learning_%s_table.php', $i, $table)))->up();
        }
        (require database_path('migrations/2026_12_05_000001_add_best_post_test_score_to_e_learning_assignments_table.php'))->up();
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
        foreach (ELearningPermissionService::ALL_ROLES as $role) Role::findOrCreate($role, 'web');
    }

    private function user(string $name, string $role): User
    {
        $user = User::create(['name'=>$name,'username'=>strtolower(str_replace(' ', '_', $name)).random_int(1,9999),'email'=>random_int(1,999999).'@example.test','password'=>bcrypt('password'),'is_active'=>true]);
        $user->assignRole($role);
        return $user;
    }

    private function fixture(bool $withFile = true): array
    {
        $learner = $this->user('Learner', 'fo');
        $supervisor = $this->user('Supervisor', 'kadiv');
        $module = ELearningModule::create(['title'=>'Modul Sertifikasi','slug'=>'sertifikasi-'.random_int(1,999999),'content_type'=>'assessment_only','owner_role'=>'hr','is_active'=>true]);
        $assessment = ELearningAssessment::create(['module_id'=>$module->id,'type'=>'post_test','passing_grade'=>70,'max_attempts'=>2,'is_active'=>true]);
        $pg = ELearningQuestion::create(['assessment_id'=>$assessment->id,'question_type'=>'multiple_choice','question_text'=>'PG prompt','points'=>10,'sort_order'=>1,'is_active'=>true]);
        $correct = ELearningQuestionOption::create(['question_id'=>$pg->id,'option_text'=>'Correct','is_correct'=>true]);
        $essay = ELearningQuestion::create(['assessment_id'=>$assessment->id,'question_type'=>'essay','question_text'=>'Essay prompt','points'=>10,'grading_guide'=>'Rubrik esai','sort_order'=>2,'is_active'=>true]);
        $file = $withFile ? ELearningQuestion::create(['assessment_id'=>$assessment->id,'question_type'=>'file_upload','question_text'=>'File prompt','points'=>10,'grading_guide'=>'Rubrik file','sort_order'=>3,'is_active'=>true]) : null;
        $assignment = ELearningAssignment::create(['user_id'=>$learner->id,'participant_name_snapshot'=>'Snapshot Learner','participant_role_snapshot'=>'fo','participant_branch_snapshot'=>'Cabang Snapshot','assignable_type'=>ELearningModule::class,'assignable_id'=>$module->id,'assignment_sequence'=>1,'module_version'=>1,'assigned_by_user_id'=>$supervisor->id,'assigned_by_name_snapshot'=>$supervisor->name,'assigned_by_role'=>'kadiv','assigned_at'=>now(),'completed_at'=>null,'status'=>'waiting_essay_review','pg_score'=>100,'attempt_count'=>1]);
        $attempt = ELearningAttempt::create(['assignment_id'=>$assignment->id,'assessment_id'=>$assessment->id,'attempt_number'=>1,'started_at'=>now()->subMinute(),'submitted_at'=>now(),'pg_score'=>100,'status'=>'waiting_review']);
        ELearningAttemptAnswer::create(['attempt_id'=>$attempt->id,'question_id'=>$pg->id,'selected_option_id'=>$correct->id,'earned_points'=>10]);
        $essayAnswer = ELearningAttemptAnswer::create(['attempt_id'=>$attempt->id,'question_id'=>$essay->id,'essay_answer'=>'Learner written answer']);
        $fileAnswer = $file ? ELearningAttemptAnswer::create(['attempt_id'=>$attempt->id,'question_id'=>$file->id,'file_path'=>'e-learning/answers/test/answer.pdf']) : null;

        return compact('learner','supervisor','module','assessment','pg','essay','file','assignment','attempt','essayAnswer','fileAnswer');
    }

    public function test_grades_essay_and_file_then_calculates_scores_status_and_certificate_code(): void
    {
        $f = $this->fixture();

        $this->actingAs($f['supervisor'])->post(route('e-learning-karyawan.grading.grade', $f['attempt']), [
            'grades'=>[
                $f['essayAnswer']->id=>['score'=>8,'note'=>'Jawaban baik'],
                $f['fileAnswer']->id=>['score'=>10,'note'=>'Lampiran lengkap'],
            ],
        ])->assertRedirect(route('e-learning-karyawan.grading.index'));

        $this->assertDatabaseHas('e_learning_attempt_answers', ['id'=>$f['essayAnswer']->id,'earned_points'=>8,'grader_note'=>'Jawaban baik']);
        $this->assertDatabaseHas('e_learning_attempt_answers', ['id'=>$f['fileAnswer']->id,'earned_points'=>10]);
        $this->assertSame('passed', $f['attempt']->fresh()->status);
        $this->assertSame('passed', $f['assignment']->fresh()->status);
        $this->assertSame(100.0, (float) $f['assignment']->fresh()->pg_score);
        $this->assertSame(90.0, (float) $f['assignment']->fresh()->essay_score);
        $this->assertSame(93.33, (float) $f['assignment']->fresh()->final_score);
        $this->assertMatchesRegularExpression('/^CERT-INTIRA-'.now()->format('Y').'-[A-Z0-9]{6}$/', $f['assignment']->fresh()->certificate_code);
        $this->assertNotNull($f['attempt']->fresh()->graded_at);
        $this->assertSame($f['supervisor']->id, $f['attempt']->fresh()->graded_by_user_id);
    }

    public function test_only_assigner_owner_hr_and_superadmin_can_grade(): void
    {
        $f = $this->fixture(false);
        $outsider = $this->user('Outsider', 'fo');
        $answerId = $f['essayAnswer']->id;
        $this->actingAs($outsider)->get(route('e-learning-karyawan.grading.show', $f['attempt']))->assertForbidden();
        $this->actingAs($outsider)->post(route('e-learning-karyawan.grading.grade', $f['attempt']), ['grades'=>[$answerId=>['score'=>6]]])->assertForbidden();

        $hr = $this->user('Human Resources', 'hr');
        $this->actingAs($hr)->get(route('e-learning-karyawan.grading.show', $f['attempt']))->assertOk();
        $this->actingAs($f['supervisor'])->get(route('e-learning-karyawan.grading.show', $f['attempt']))->assertOk();
    }

    public function test_module_owner_role_and_division_successor_can_grade_but_other_division_cannot(): void
    {
        $f = $this->fixture(false);
        $division = Division::create(['name'=>'Operasional','code'=>'ops']);
        $otherDivision = Division::create(['name'=>'Finance','code'=>'fin']);
        $f['module']->update(['owner_role'=>'kadiv','owner_division_id'=>$division->id]);
        $successor = $this->user('Successor Kadiv', 'kadiv');
        $successor->update(['division_id'=>$division->id]);
        $otherKadiv = $this->user('Other Kadiv', 'kadiv');
        $otherKadiv->update(['division_id'=>$otherDivision->id]);

        $this->actingAs($successor)->get(route('e-learning-karyawan.grading.show', $f['attempt']))->assertOk();
        $this->actingAs($otherKadiv)->get(route('e-learning-karyawan.grading.show', $f['attempt']))->assertForbidden();
    }

    public function test_low_grade_transitions_to_remedial_or_failed_and_propagates_mandatory_failure(): void
    {
        $f = $this->fixture(false);
        $f['assessment']->update(['max_attempts'=>1]);
        $course = ELearningCourse::create(['title'=>'Course Induk','target_role'=>'fo','status'=>'published','owner_role'=>'hr']);
        $parent = ELearningAssignment::create(['user_id'=>$f['learner']->id,'participant_name_snapshot'=>'Learner','participant_role_snapshot'=>'fo','assignable_type'=>ELearningCourse::class,'assignable_id'=>$course->id,'assignment_sequence'=>1,'assigned_by_user_id'=>$f['supervisor']->id,'assigned_by_name_snapshot'=>$f['supervisor']->name,'assigned_by_role'=>'kadiv','assigned_at'=>now(),'status'=>'in_progress']);
        $f['assignment']->update(['parent_assignment_id'=>$parent->id]);
        ELearningCourseItem::create(['course_id'=>$course->id,'module_id'=>$f['module']->id,'sort_order'=>1,'is_mandatory'=>true]);

        $this->actingAs($f['supervisor'])->post(route('e-learning-karyawan.grading.grade', $f['attempt']), [
            'grades'=>[$f['essayAnswer']->id=>['score'=>0]],
        ])->assertRedirect();

        $this->assertSame('failed', $f['attempt']->fresh()->status);
        $this->assertSame('failed', $f['assignment']->fresh()->status);
        $this->assertSame('failed', $parent->fresh()->status);
    }

    public function test_certificate_pdf_uses_participant_snapshot_and_internal_verification_works(): void
    {
        $f = $this->fixture(false);
        $f['assignment']->update([
            'status'=>'passed',
            'completed_at'=>now(),
            'pg_score'=>100,
            'essay_score'=>80,
            'final_score'=>90,
            'certificate_code'=>'CERT-INTIRA-'.now()->format('Y').'-ABC123',
        ]);
        $pdfResponse = $this->actingAs($f['learner'])
            ->get(route('e-learning-karyawan.certificates.download', $f['assignment']))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');
        $this->assertStringStartsWith('attachment;', $pdfResponse->headers->get('content-disposition'));
        preg_match_all('~/Type\s*/Page\b~', $pdfResponse->getContent(), $pageObjects);
        $this->assertCount(1, $pageObjects[0], 'The A4 landscape certificate should render exactly one page.');

        $f['assignment']->update(['user_id'=>null]);

        $hr = $this->user('Verify HR', 'hr');
        $this->actingAs($hr)
            ->get(route('e-learning-karyawan.certificates.verify', ['certificate_code'=>$f['assignment']->certificate_code]))
            ->assertOk()
            ->assertSee('Sertifikat resmi dan valid')
            ->assertSee('Snapshot Learner')
            ->assertSee($f['assignment']->certificate_code);
        $data = app(CertificateDataService::class)->forAssignment($f['assignment']->fresh());
        $certificateHtml = view('e-learning.certificates.pdf', $data)->render();
        $this->assertStringContainsString('KSPP SYARIAH INTIRA', $certificateHtml);
        $this->assertStringContainsString('INOVASI PASTI NUSANTARA', $certificateHtml);
        if (file_exists(public_path('assets/seal-lulus.png'))) {
            $this->assertStringContainsString('class="seal-image"', $certificateHtml);
            $this->assertStringContainsString(public_path('assets/seal-lulus.png'), $certificateHtml);
        }
        $this->assertStringContainsString('Supervisor', $certificateHtml);
        $this->assertStringNotContainsString('KADIV', $certificateHtml);
        $this->assertStringNotContainsString('Supervisor · KADIV', $certificateHtml);
        $snapshotPdf = $this->get(route('e-learning-karyawan.certificates.download', $f['assignment']))
            ->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->assertStringStartsWith('attachment;', $snapshotPdf->headers->get('content-disposition'));
        $this->get(route('e-learning-karyawan.certificates.verify', ['certificate_code'=>'CERT-INTIRA-2099-XXXXXX']))
            ->assertOk()->assertSee('Sertifikat tidak ditemukan');
    }

    public function test_history_includes_certificate_for_phase_4a_assignment_without_post_test(): void
    {
        $f = $this->fixture(false);
        $f['assessment']->update(['is_active'=>false]);
        $f['assignment']->update(['status'=>'in_progress','completed_at'=>null,'final_score'=>null,'certificate_code'=>null]);
        $f['assignment']->attempts()->delete();
        app(\App\Services\ELearning\LearningPlayerService::class)->completeMaterial($f['assignment']->fresh());
        $certificateData = app(CertificateDataService::class)->forAssignment($f['assignment']->fresh());
        $html = view('e-learning.certificates.pdf', $certificateData)->render();
        $this->assertSame('Status Tanpa Tes', $certificateData['pgLabel']);
        $this->assertSame('LULUS', $certificateData['pgValue']);
        $this->assertSame(3, substr_count($html, 'class="summary-label"'));
        $this->actingAs($f['learner'])
            ->get(route('e-learning-karyawan.certificates.index'))
            ->assertOk()
            ->assertSee('Modul Sertifikasi')
            ->assertSee('Unduh Sertifikat PDF')
            ->assertSee($f['assignment']->certificate_code);
    }

    public function test_course_certificate_renders_per_division_score_breakdown_on_single_page_pdf_and_verify(): void
    {
        $divOps = Division::create(['name' => 'Operasional', 'code' => 'ops-cert']);
        $divFin = Division::create(['name' => 'Keuangan', 'code' => 'fin-cert']);
        $hr = $this->user('HR Event', 'hr');
        $learner = $this->user('Peserta Event', 'fo');

        $modOps1 = ELearningModule::create([
            'title' => 'SOP Pembukaan Hari',
            'slug' => 'sop-pembukaan-hari',
            'content_type' => 'pdf',
            'owner_role' => 'kadiv',
            'owner_division_id' => $divOps->id,
            'is_active' => true,
        ]);
        $modOps2 = ELearningModule::create([
            'title' => 'SOP Kas Teller',
            'slug' => 'sop-kas-teller',
            'content_type' => 'pdf',
            'owner_role' => 'kadiv',
            'owner_division_id' => $divOps->id,
            'is_active' => true,
        ]);
        $modFin = ELearningModule::create([
            'title' => 'Rekonsiliasi Harian',
            'slug' => 'rekonsiliasi-harian',
            'content_type' => 'pdf',
            'owner_role' => 'kadiv',
            'owner_division_id' => $divFin->id,
            'is_active' => true,
        ]);

        $course = ELearningCourse::create([
            'title' => 'Onboarding Lintas Divisi 2026',
            'target_role' => 'fo',
            'owner_role' => 'hr',
            'status' => 'published',
        ]);
        ELearningCourseDivision::create(['course_id' => $course->id, 'division_id' => $divOps->id, 'is_completed' => true]);
        ELearningCourseDivision::create(['course_id' => $course->id, 'division_id' => $divFin->id, 'is_completed' => true]);
        ELearningCourseItem::create(['course_id' => $course->id, 'module_id' => $modOps1->id, 'division_id' => $divOps->id, 'sort_order' => 1, 'is_mandatory' => true]);
        ELearningCourseItem::create(['course_id' => $course->id, 'module_id' => $modOps2->id, 'division_id' => $divOps->id, 'sort_order' => 2, 'is_mandatory' => true]);
        ELearningCourseItem::create(['course_id' => $course->id, 'module_id' => $modFin->id, 'division_id' => $divFin->id, 'sort_order' => 3, 'is_mandatory' => true]);

        $courseAssignment = ELearningAssignment::create([
            'user_id' => $learner->id,
            'participant_name_snapshot' => $learner->name,
            'participant_role_snapshot' => 'fo',
            'participant_branch_snapshot' => 'Cabang Pusat',
            'assignable_type' => ELearningCourse::class,
            'assignable_id' => $course->id,
            'assignment_sequence' => 1,
            'assigned_by_user_id' => $hr->id,
            'assigned_by_name_snapshot' => $hr->name,
            'assigned_by_role' => 'hr',
            'assigned_at' => now()->subDays(3),
            'completed_at' => now(),
            'final_score' => 85.0,
            'status' => 'passed',
            'certificate_code' => 'CERT-INTIRA-'.now()->format('Y').'-CRS001',
        ]);

        foreach ([
            [$modOps1->id, 80.0],
            [$modOps2->id, 90.0],
            [$modFin->id, null],
        ] as [$moduleId, $score]) {
            ELearningAssignment::create([
                'user_id' => $learner->id,
                'participant_name_snapshot' => $learner->name,
                'participant_role_snapshot' => 'fo',
                'participant_branch_snapshot' => 'Cabang Pusat',
                'parent_assignment_id' => $courseAssignment->id,
                'parent_assignment_key' => $courseAssignment->id,
                'assignable_type' => ELearningModule::class,
                'assignable_id' => $moduleId,
                'assignment_sequence' => 1,
                'assigned_by_user_id' => $hr->id,
                'assigned_by_name_snapshot' => $hr->name,
                'assigned_by_role' => 'hr',
                'assigned_at' => now()->subDays(3),
                'completed_at' => now(),
                'final_score' => $score,
                'status' => 'passed',
            ]);
        }

        $data = app(CertificateDataService::class)->forAssignment($courseAssignment->fresh());
        $this->assertCount(2, $data['divisionBreakdown']);
        $this->assertSame('Operasional', $data['divisionBreakdown'][0]['divisionName']);
        $this->assertSame('85.0%', $data['divisionBreakdown'][0]['scoreDisplay']);
        $this->assertSame('Keuangan', $data['divisionBreakdown'][1]['divisionName']);
        $this->assertSame('Tuntas', $data['divisionBreakdown'][1]['scoreDisplay']);

        $html = view('e-learning.certificates.pdf', $data)->render();
        $this->assertStringContainsString('Rincian Nilai per Divisi', $html);
        $this->assertStringContainsString('Operasional', $html);
        $this->assertStringContainsString('85.0%', $html);
        $this->assertStringContainsString('Keuangan', $html);
        $this->assertStringContainsString('Tuntas', $html);

        $pdfResponse = $this->actingAs($learner)
            ->get(route('e-learning-karyawan.certificates.download', $courseAssignment))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');
        preg_match_all('~/Type\s*/Page\b~', $pdfResponse->getContent(), $pageObjects);
        $this->assertCount(1, $pageObjects[0], 'Course A4 landscape certificate with division breakdown should fit on one page.');

        $this->actingAs($hr)
            ->get(route('e-learning-karyawan.certificates.verify', ['certificate_code' => $courseAssignment->certificate_code]))
            ->assertOk()
            ->assertSee('Rincian Nilai per Divisi')
            ->assertSee('Operasional')
            ->assertSee('85.0%')
            ->assertSee('Keuangan')
            ->assertSee('Tuntas');
    }
}
