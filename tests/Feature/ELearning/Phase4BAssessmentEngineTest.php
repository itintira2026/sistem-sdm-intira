<?php

namespace Tests\Feature\ELearning;

use App\Models\Branch;
use App\Models\ELearning\ELearningAssessment;
use App\Models\ELearning\ELearningAssignment;
use App\Models\ELearning\ELearningAttempt;
use App\Models\ELearning\ELearningCourse;
use App\Models\ELearning\ELearningCourseItem;
use App\Models\ELearning\ELearningModule;
use App\Models\ELearning\ELearningQuestion;
use App\Models\ELearning\ELearningQuestionOption;
use App\Models\User;
use App\Services\ELearning\ELearningPermissionService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class Phase4BAssessmentEngineTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        $this->withoutVite();
        Storage::fake('local');

        foreach ([
            '0001_01_01_000000_create_users_table.php', '2026_01_12_042648_create_permission_tables.php',
            '2026_09_21_100910_create_divisions_table.php', '2026_09_21_100939_add_division_id_to_users_table.php',
            '2026_02_24_132033_create_e_learning_karyawans_table.php',
        ] as $file) (require database_path('migrations/'.$file))->up();

        Schema::create('branches', function (Blueprint $table) {
            $table->id(); $table->string('name'); $table->string('phone')->default('0800'); $table->text('address')->default('Alamat Uji');
            $table->string('code')->unique(); $table->string('timezone')->default('Asia/Makassar'); $table->string('longitude')->nullable();
            $table->string('latitude')->nullable(); $table->boolean('is_active')->default(true); $table->timestamps();
        });
        Schema::create('branch_users', function (Blueprint $table) {
            $table->id(); $table->foreignId('branch_id')->constrained('branches')->cascadeOnDelete(); $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->boolean('is_manager')->default(false); $table->boolean('is_active')->default(true); $table->timestamps();
        });
        foreach (range(1, 11) as $i) {
            $file = sprintf('2026_12_03_%06d_create_e_learning_%s_table.php', $i, [1=>'modules',2=>'courses',3=>'course_divisions',4=>'course_items',5=>'assessments',6=>'questions',7=>'question_options',8=>'assignments',9=>'attempts',10=>'attempt_answers',11=>'watch_logs'][$i]);
            (require database_path('migrations/'.$file))->up();
        }
        (require database_path('migrations/2026_12_05_000001_add_best_post_test_score_to_e_learning_assignments_table.php'))->up();
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
        foreach (ELearningPermissionService::ALL_ROLES as $role) Role::findOrCreate($role, 'web');
    }

    private function user(string $username, string $role): User
    {
        $user = User::create(['name' => ucfirst($username), 'username' => $username, 'email' => $username.'@example.test', 'password' => bcrypt('password'), 'is_active' => true]);
        $user->assignRole($role);
        return $user;
    }

    private function fixture(string $type = 'multiple_choice', string $status = 'pre_test_pending', int $maxAttempts = 1, ?int $timeLimitMinutes = null): array
    {
        $learner = $this->user('learner'.random_int(1, 999999), 'fo');
        $module = ELearningModule::create(['title'=>'Assessment module','slug'=>'assessment-'.random_int(1, 999999),'content_type'=>'assessment_only','owner_role'=>'hr','is_active'=>true]);
        $assessmentType = $status === 'pre_test_pending' ? 'pre_test' : 'post_test';
        $assessment = ELearningAssessment::create(['module_id'=>$module->id,'type'=>$assessmentType,'passing_grade'=>80,'max_attempts'=>$maxAttempts,'time_limit_minutes'=>$timeLimitMinutes,'shuffle_questions'=>true,'shuffle_options'=>true,'is_active'=>true]);
        $question = ELearningQuestion::create(['assessment_id'=>$assessment->id,'question_type'=>$type,'question_text'=>'Question prompt','points'=>10,'grading_guide'=>'SECRET RUBRIC','sort_order'=>1,'is_active'=>true]);
        $correct = null;
        if ($type === 'multiple_choice') {
            ELearningQuestionOption::create(['question_id'=>$question->id,'option_text'=>'Wrong answer','is_correct'=>false]);
            $correct = ELearningQuestionOption::create(['question_id'=>$question->id,'option_text'=>'Correct answer','is_correct'=>true]);
        }
        $assignment = ELearningAssignment::create(['user_id'=>$learner->id,'participant_name_snapshot'=>$learner->name,'participant_role_snapshot'=>'fo','assignable_type'=>ELearningModule::class,'assignable_id'=>$module->id,'assignment_sequence'=>1,'module_version'=>1,'assigned_by_user_id'=>$learner->id,'assigned_by_role'=>'hr','assigned_at'=>now(),'status'=>$status]);
        return compact('learner','module','assessment','question','correct','assignment');
    }

    public function test_pre_test_gate_autosave_and_completion_never_exposes_answer_keys(): void
    {
        $f = $this->fixture();
        $this->actingAs($f['learner']);
        $intro = route('e-learning-karyawan.assessments.intro', [$f['assignment'], 'pre_test']);
        $this->get(route('e-learning-karyawan.learn.module', $f['assignment']))->assertOk()->assertSee('Mulai Pre-Test');
        $this->get($intro)->assertOk()->assertDontSee('SECRET RUBRIC')->assertDontSee('is_correct')->assertDontSee('grading_guide');
        $this->post(route('e-learning-karyawan.assessments.start', [$f['assignment'], 'pre_test']))->assertRedirect();
        $attempt = ELearningAttempt::firstOrFail();
        $this->get(route('e-learning-karyawan.assessments.attempt', $attempt))->assertOk()->assertSee('Correct answer')->assertDontSee('SECRET RUBRIC')->assertDontSee('is_correct')->assertDontSee('grading_guide')->assertDontSee('id="countdown"');
        $this->postJson(route('e-learning-karyawan.assessments.save', [$attempt, $f['question']]), ['question_id'=>$f['question']->id,'selected_option_id'=>$f['correct']->id])->assertOk()->assertJsonPath('saved', true);
        $this->post(route('e-learning-karyawan.assessments.submit', $attempt))->assertRedirect();
        $this->assertDatabaseHas('e_learning_attempts', ['id'=>$attempt->id,'status'=>'completed']);
        $this->assertSame('in_progress', $f['assignment']->fresh()->status);
        $this->get($intro)->assertDontSee('Mulai Pre-Test')->assertSee('Lihat hasil');
        $this->post(route('e-learning-karyawan.assessments.start', [$f['assignment'], 'pre_test']))->assertForbidden();
    }

    public function test_multiple_choice_autosave_endpoint_persists_selected_option(): void
    {
        $f = $this->fixture();
        $this->actingAs($f['learner'])
            ->post(route('e-learning-karyawan.assessments.start', [$f['assignment'], 'pre_test']))
            ->assertRedirect();
        $attempt = ELearningAttempt::firstOrFail();

        $this->postJson(route('e-learning-karyawan.assessments.save', [$attempt, $f['question']]), [
            'question_id' => $f['question']->id,
            'selected_option_id' => $f['correct']->id,
        ])->assertOk()->assertJsonPath('saved', true);

        $this->assertDatabaseHas('e_learning_attempt_answers', [
            'attempt_id' => $attempt->id,
            'question_id' => $f['question']->id,
            'selected_option_id' => $f['correct']->id,
        ]);
    }

    public function test_essay_autosave_endpoint_persists_text_answer(): void
    {
        $f = $this->fixture('essay', 'post_test_pending');
        $this->actingAs($f['learner'])
            ->post(route('e-learning-karyawan.assessments.start', [$f['assignment'], 'post_test']))
            ->assertRedirect();
        $attempt = ELearningAttempt::firstOrFail();
        $answer = 'Autosaved essay answer from the learner.';

        $this->postJson(route('e-learning-karyawan.assessments.save', [$attempt, $f['question']]), [
            'question_id' => $f['question']->id,
            'essay_answer' => $answer,
        ])->assertOk()->assertJsonPath('saved', true);

        $this->assertDatabaseHas('e_learning_attempt_answers', [
            'attempt_id' => $attempt->id,
            'question_id' => $f['question']->id,
            'essay_answer' => $answer,
        ]);
    }

    public function test_post_test_scores_mcq_and_failed_parent_can_be_reset_with_audit(): void
    {
        $f = $this->fixture('multiple_choice', 'post_test_pending', 2);
        $parent = ELearningCourse::create(['title'=>'Course','target_role'=>'fo','status'=>'published','owner_role'=>'hr']);
        $f['assignment']->update(['parent_assignment_id'=>null]);
        $f['assignment']->parent_assignment_id = 1; // replaced after parent row is created below
        $parentAssignment = ELearningAssignment::create(['user_id'=>$f['learner']->id,'participant_name_snapshot'=>$f['learner']->name,'participant_role_snapshot'=>'fo','assignable_type'=>ELearningCourse::class,'assignable_id'=>$parent->id,'assignment_sequence'=>1,'assigned_by_user_id'=>$f['learner']->id,'assigned_by_role'=>'hr','assigned_at'=>now(),'status'=>'in_progress']);
        $f['assignment']->update(['parent_assignment_id'=>$parentAssignment->id]);
        ELearningCourseItem::create(['course_id'=>$parent->id,'module_id'=>$f['module']->id,'sort_order'=>1,'is_mandatory'=>true]);
        $this->actingAs($f['learner'])->post(route('e-learning-karyawan.assessments.start', [$f['assignment'], 'post_test']));
        $attempt = ELearningAttempt::firstOrFail();
        $wrong = $f['question']->options()->where('is_correct', false)->first();
        $this->postJson(route('e-learning-karyawan.assessments.save', [$attempt, $f['question']]), ['question_id'=>$f['question']->id,'selected_option_id'=>$wrong->id])->assertOk();
        $this->post(route('e-learning-karyawan.assessments.submit', $attempt))->assertRedirect();
        $this->assertSame(0.0, (float) $f['assignment']->fresh()->pg_score);
        $this->assertSame('remedial', $f['assignment']->fresh()->status);
        $this->actingAs($f['learner'])->post(route('e-learning-karyawan.assessments.start', [$f['assignment'], 'post_test']))->assertRedirect();
        $secondAttempt = $f['assignment']->attempts()->where('status', 'in_progress')->firstOrFail();
        $this->postJson(route('e-learning-karyawan.assessments.save', [$secondAttempt, $f['question']]), ['question_id'=>$f['question']->id,'selected_option_id'=>$wrong->id])->assertOk();
        $this->post(route('e-learning-karyawan.assessments.submit', $secondAttempt))->assertRedirect();
        $this->assertSame('failed', $f['assignment']->fresh()->status);
        $this->assertSame('failed', $parentAssignment->fresh()->status);

        $hr = $this->user('hr_reset', 'hr');
        $this->actingAs($hr)->post(route('e-learning-karyawan.assignments.reset-attempt', $f['assignment']))->assertRedirect();
        $this->assertDatabaseHas('e_learning_assignments', ['id'=>$f['assignment']->id,'attempt_count'=>2,'status'=>'remedial','reset_count'=>1,'last_reset_by_user_id'=>$hr->id]);
        $this->assertSame('in_progress', $parentAssignment->fresh()->status);
        $this->assertSame(2, $f['assignment']->attempts()->count());

        // Participant uses the +1 extra attempt (3rd total) and fails -> re-locks at attempt_count=3 (base 2 + extra 1)
        $this->actingAs($f['learner'])->post(route('e-learning-karyawan.assessments.start', [$f['assignment'], 'post_test']))->assertRedirect();
        $thirdAttempt = $f['assignment']->attempts()->where('status', 'in_progress')->firstOrFail();
        $this->postJson(route('e-learning-karyawan.assessments.save', [$thirdAttempt, $f['question']]), ['question_id'=>$f['question']->id,'selected_option_id'=>$wrong->id])->assertOk();
        $this->post(route('e-learning-karyawan.assessments.submit', $thirdAttempt))->assertRedirect();
        $this->assertSame('failed', $f['assignment']->fresh()->status);
        $this->assertSame(3, $f['assignment']->fresh()->attempt_count);
        $this->post(route('e-learning-karyawan.assessments.start', [$f['assignment'], 'post_test']))->assertForbidden();

        $outsider = $this->user('outsider', 'fo');
        $this->actingAs($outsider)->post(route('e-learning-karyawan.assignments.reset-attempt', $f['assignment']))->assertForbidden();
    }

    public function test_post_test_with_essay_waits_for_review_and_file_upload_validates_mime_and_size(): void
    {
        $essay = $this->fixture('essay', 'post_test_pending');
        $this->actingAs($essay['learner'])->post(route('e-learning-karyawan.assessments.start', [$essay['assignment'], 'post_test']));
        $essayAttempt = ELearningAttempt::firstOrFail();
        $this->postJson(route('e-learning-karyawan.assessments.save', [$essayAttempt, $essay['question']]), ['question_id'=>$essay['question']->id,'essay_answer'=>'My written response'])->assertOk();
        $this->post(route('e-learning-karyawan.assessments.submit', $essayAttempt))->assertRedirect();
        $this->assertSame('waiting_essay_review', $essay['assignment']->fresh()->status);
        $this->assertSame('waiting_review', $essayAttempt->fresh()->status);

        $file = $this->fixture('file_upload', 'post_test_pending');
        $this->actingAs($file['learner'])->post(route('e-learning-karyawan.assessments.start', [$file['assignment'], 'post_test']));
        $fileAttempt = ELearningAttempt::query()->where('assignment_id', $file['assignment']->id)->firstOrFail();
        $url = route('e-learning-karyawan.assessments.save', [$fileAttempt, $file['question']]);
        $this->postJson($url, ['question_id'=>$file['question']->id,'file'=>UploadedFile::fake()->create('answer.exe', 2, 'application/x-msdownload')])->assertUnprocessable();
        $this->post($url, ['question_id'=>$file['question']->id,'file'=>UploadedFile::fake()->create('answer.pdf', 5121, 'application/pdf')])->assertSessionHasErrors('file');
        $this->post($url, ['question_id'=>$file['question']->id,'file'=>UploadedFile::fake()->create('answer.pdf', 120, 'application/pdf')])->assertOk();
        Storage::disk('local')->assertExists($file['assignment']->attempts()->first()->answers()->first()->file_path);
    }

    public function test_countdown_uses_absolute_epoch_only_when_a_time_limit_is_set(): void
    {
        $f = $this->fixture('multiple_choice', 'post_test_pending', 1, 3);
        $this->actingAs($f['learner'])->post(route('e-learning-karyawan.assessments.start', [$f['assignment'], 'post_test']))->assertRedirect();
        $attempt = ELearningAttempt::firstOrFail();
        $expiresAt = $attempt->started_at->getTimestamp() + 180;

        $this->get(route('e-learning-karyawan.assessments.attempt', $attempt))
            ->assertOk()
            ->assertSee('id="countdown"', false)
            ->assertSee('data-expires-at="'.$expiresAt.'"', false)
            ->assertSee('isSubmitting = false', false)
            ->assertSee('question-nav-button', false)
            ->assertSee('type="button" class="question-nav-button', false)
            ->assertSee('X-CSRF-TOKEN', false)
            ->assertSee("data-save-url=\"".route('e-learning-karyawan.assessments.save', ['attempt' => $attempt, 'question' => $f['question']->id]).'"', false);

        $this->travel(181)->seconds();
        $this->post(route('e-learning-karyawan.assessments.submit', $attempt))
            ->assertRedirect(route('e-learning-karyawan.assessments.result', $attempt));
        $this->assertSame('failed', $f['assignment']->fresh()->status);
        $this->assertDatabaseHas('e_learning_attempt_answers', ['attempt_id' => $attempt->id, 'question_id' => $f['question']->id]);
    }
}
