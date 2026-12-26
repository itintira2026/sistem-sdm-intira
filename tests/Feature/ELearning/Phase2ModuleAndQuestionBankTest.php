<?php

namespace Tests\Feature\ELearning;

use App\Exports\ELearning\QuestionBankTemplateExport;
use App\Models\Branch;
use App\Models\Division;
use App\Models\ELearning\ELearningAssessment;
use App\Models\ELearning\ELearningAssignment;
use App\Models\ELearning\ELearningAttempt;
use App\Models\ELearning\ELearningAttemptAnswer;
use App\Models\ELearning\ELearningCourse;
use App\Models\ELearning\ELearningCourseItem;
use App\Models\ELearning\ELearningModule;
use App\Models\ELearning\ELearningQuestion;
use App\Models\ELearning\ELearningQuestionOption;
use App\Models\User;
use App\Services\ELearning\ELearningPermissionService;
use App\Services\ELearning\QuestionBankService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Facades\Excel;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class Phase2ModuleAndQuestionBankTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        $this->withoutVite();
        Storage::fake('local');

        foreach ([
            '0001_01_01_000000_create_users_table.php',
            '2026_01_12_042648_create_permission_tables.php',
            '2026_09_21_100910_create_divisions_table.php',
            '2026_09_21_100939_add_division_id_to_users_table.php',
            '2026_02_24_132033_create_e_learning_karyawans_table.php',
        ] as $file) {
            (require database_path('migrations/'.$file))->up();
        }

        Schema::create('branches', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('phone')->default('0800');
            $table->text('address')->default('Alamat Uji');
            $table->string('code')->unique();
            $table->string('timezone')->default('Asia/Makassar');
            $table->string('longitude')->nullable();
            $table->string('latitude')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('branch_users', function (Blueprint $table) {
            $table->id();
            $table->foreignId('branch_id')->constrained('branches')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->boolean('is_manager')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        foreach ([
            '2026_12_03_000001_create_e_learning_modules_table.php',
            '2026_12_03_000002_create_e_learning_courses_table.php',
            '2026_12_03_000003_create_e_learning_course_divisions_table.php',
            '2026_12_03_000004_create_e_learning_course_items_table.php',
            '2026_12_03_000005_create_e_learning_assessments_table.php',
            '2026_12_03_000006_create_e_learning_questions_table.php',
            '2026_12_03_000007_create_e_learning_question_options_table.php',
            '2026_12_03_000008_create_e_learning_assignments_table.php',
            '2026_12_03_000009_create_e_learning_attempts_table.php',
            '2026_12_03_000010_create_e_learning_attempt_answers_table.php',
            '2026_12_03_000011_create_e_learning_watch_logs_table.php',
        ] as $file) {
            (require database_path('migrations/'.$file))->up();
        }
        (require database_path('migrations/2026_12_05_000001_add_best_post_test_score_to_e_learning_assignments_table.php'))->up();
        (require database_path('migrations/2026_12_18_000001_add_semver_columns_to_e_learning_modules_table.php'))->up();

        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();

        foreach (ELearningPermissionService::ALL_ROLES as $roleName) {
            Role::findOrCreate($roleName, 'web');
        }
    }

    private function createUser(string $username, string $role, ?Division $division = null): User
    {
        $user = User::create([
            'name' => ucfirst(str_replace('_', ' ', $username)),
            'username' => $username,
            'email' => $username.'@example.test',
            'password' => bcrypt('password'),
            'is_active' => true,
            'division_id' => $division?->id,
        ]);

        $user->assignRole($role);

        return $user;
    }

    private function validPdfUpload(string $name = 'modul.pdf', int $sizeKb = 100): UploadedFile
    {
        $content = "%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\n";
        $targetBytes = max(strlen($content), $sizeKb * 1024);
        $padded = str_pad($content, $targetBytes, ' ');

        return UploadedFile::fake()->createWithContent($name, $padded);
    }

    public function test_active_empty_post_test_displays_non_blocking_warnings_to_creators(): void
    {
        $hr = $this->createUser('hr_empty_post_test', 'hr');
        $module = ELearningModule::create([
            'title' => 'Materi dengan Post-Test Kosong',
            'slug' => 'materi-post-test-kosong-warning',
            'content_type' => 'canva',
            'content_url' => 'https://www.canva.com/design/warning',
            'owner_role' => 'hr',
            'is_active' => true,
        ]);
        ELearningAssessment::create([
            'module_id' => $module->id,
            'type' => 'post_test',
            'is_active' => true,
        ]);

        $this->actingAs($hr)->get(route('e-learning-karyawan.modules.show', $module))
            ->assertOk()
            ->assertSee('Post-Test 0 soal')
            ->assertSee('peserta otomatis lulus setelah menyelesaikan materi');
        $this->get(route('e-learning-karyawan.modules.edit', $module))
            ->assertOk()
            ->assertSee('Post-Test modul ini aktif tetapi belum memiliki soal aktif');
        $this->get(route('e-learning-karyawan.assignments.create'))
            ->assertOk()
            ->assertSee('PERHATIAN: Post-Test aktif 0 soal');
    }

    public function test_kadiv_division_scoping_and_anti_rolling_inheritance(): void
    {
        $divIt = Division::create(['name' => 'IT', 'code' => 'it']);
        $divBiz = Division::create(['name' => 'Bisnis', 'code' => 'bisnis']);

        $kadivIt1 = $this->createUser('kadiv_it_1', 'kadiv', $divIt);
        $kadivIt2 = $this->createUser('kadiv_it_2', 'kadiv', $divIt);
        $kadivBiz = $this->createUser('kadiv_biz', 'kadiv', $divBiz);

        $this->actingAs($kadivIt1)
            ->post(route('e-learning-karyawan.modules.store'), [
                'title' => 'Keamanan Sistem Cabang',
                'description' => 'SOP Keamanan IT',
                'division_id' => $divIt->id,
                'content_type' => 'youtube',
                'content_url' => 'https://www.youtube.com/watch?v=dQw4w9WgXcQ',
                'min_duration_seconds' => 60,
                'youtube_duration_seconds' => 60,
                'is_public_library' => '0',
            ])
            ->assertRedirect();

        $module = ELearningModule::firstOrFail();
        $this->assertSame('kadiv', $module->owner_role);
        $this->assertSame($divIt->id, $module->owner_division_id);
        $this->assertSame($kadivIt1->id, $module->created_by);

        // Other division kadiv cannot access or edit private module
        $this->actingAs($kadivBiz)
            ->get(route('e-learning-karyawan.modules.edit', $module))
            ->assertForbidden();

        $this->actingAs($kadivBiz)
            ->get(route('e-learning-karyawan.modules.questions.index', $module))
            ->assertForbidden();

        // Anti-rolling: incoming Kadiv IT inherits full edit & question management
        $this->actingAs($kadivIt2)
            ->get(route('e-learning-karyawan.modules.edit', $module))
            ->assertOk()
            ->assertSee('elearning-ui');

        $this->actingAs($kadivIt2)
            ->get(route('e-learning-karyawan.modules.questions.index', $module))
            ->assertOk();
    }

    public function test_pdf_upload_validation_and_private_disk_storage(): void
    {
        $hr = $this->createUser('hr_pdf', 'hr');
        $this->actingAs($hr);

        // Reject invalid MIME / non-PDF header pretending to be PDF
        $fakePdf = UploadedFile::fake()->createWithContent('malicious.pdf', '<?php echo "evil";');
        $this->post(route('e-learning-karyawan.modules.store'), [
            'title' => 'PDF Palsu',
            'content_type' => 'pdf',
            'pdf_file' => $fakePdf,
        ])->assertSessionHasErrors('pdf_file');

        // Reject PDF > 15 MB (16000 KB)
        $oversizedPdf = UploadedFile::fake()->create('besar.pdf', 16000, 'application/pdf');
        $this->post(route('e-learning-karyawan.modules.store'), [
            'title' => 'PDF Terlalu Besar',
            'content_type' => 'pdf',
            'pdf_file' => $oversizedPdf,
        ])->assertSessionHasErrors('pdf_file');

        // Accept valid <= 15 MB PDF and serve via private endpoint
        $validPdf = $this->validPdfUpload('sop-valid.pdf', 200);
        $this->post(route('e-learning-karyawan.modules.store'), [
            'title' => 'SOP Valid PDF',
            'content_type' => 'pdf',
            'pdf_file' => $validPdf,
            'min_duration_seconds' => 45,
        ])->assertRedirect();

        $module = ELearningModule::where('title', 'SOP Valid PDF')->firstOrFail();
        $this->assertNotNull($module->file_path);
        Storage::disk('local')->assertExists($module->file_path);

        $this->get(route('e-learning-karyawan.modules.pdf', $module))
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf');
    }

    public function test_mcq_single_correct_invariant_and_all_question_types(): void
    {
        $hr = $this->createUser('hr_q', 'hr');
        $this->actingAs($hr);

        $module = ELearningModule::create([
            'title' => 'Modul Soal',
            'slug' => 'modul-soal',
            'content_type' => 'assessment_only',
            'owner_role' => 'hr',
            'created_by' => $hr->id,
            'is_active' => true,
        ]);

        $service = app(QuestionBankService::class);
        $postTest = $service->getOrCreateAssessment($module, 'post_test');

        // Reject 0 correct options
        try {
            $service->createQuestion($postTest, [
                'question_type' => 'multiple_choice',
                'question_text' => 'Tanpa jawaban benar?',
                'points' => 10,
                'options' => [
                    ['option_text' => 'Opsi 1', 'is_correct' => false],
                    ['option_text' => 'Opsi 2', 'is_correct' => false],
                ],
            ]);
            $this->fail('Expected ValidationException for 0 correct options.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('options', $e->errors());
        }

        // Reject 2 correct options
        try {
            $service->createQuestion($postTest, [
                'question_type' => 'multiple_choice',
                'question_text' => 'Dua jawaban benar?',
                'points' => 10,
                'options' => [
                    ['option_text' => 'Opsi 1', 'is_correct' => true],
                    ['option_text' => 'Opsi 2', 'is_correct' => true],
                ],
            ]);
            $this->fail('Expected ValidationException for 2 correct options.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('options', $e->errors());
        }

        // Create MCQ, Essay, and File Upload via HTTP endpoints
        $this->post(route('e-learning-karyawan.modules.questions.store', $module), [
            'assessment_type' => 'post_test',
            'question_type' => 'multiple_choice',
            'question_text' => 'Pilih A?',
            'points' => 10,
            'correct_option' => '0',
            'options' => [
                ['option_text' => 'Benar A'],
                ['option_text' => 'Salah B'],
            ],
        ])->assertRedirect();

        $this->post(route('e-learning-karyawan.modules.questions.store', $module), [
            'assessment_type' => 'post_test',
            'question_type' => 'essay',
            'question_text' => 'Jelaskan SOP!',
            'points' => 25,
            'grading_guide' => 'Rubrik lengkap',
        ])->assertRedirect();

        $this->post(route('e-learning-karyawan.modules.questions.store', $module), [
            'assessment_type' => 'post_test',
            'question_type' => 'file_upload',
            'question_text' => 'Upload laporan!',
            'points' => 30,
            'grading_guide' => 'PDF jelas',
        ])->assertRedirect();

        $this->assertSame(3, $postTest->activeQuestions()->count());

        // Pre-Test settings always force passing_grade=null and max_attempts=1
        $this->put(route('e-learning-karyawan.modules.assessments.update', [$module, 'pre_test']), [
            'passing_grade' => 90,
            'max_attempts' => 5,
            'time_limit_minutes' => 15,
            'is_active' => 1,
        ])->assertRedirect();

        $preTest = ELearningAssessment::where('module_id', $module->id)->where('type', 'pre_test')->firstOrFail();
        $this->assertNull($preTest->passing_grade);
        $this->assertSame(1, $preTest->max_attempts);
    }

    public function test_module_and_question_clone_on_edit_immutability(): void
    {
        $divOps = Division::create(['name' => 'Operasional', 'code' => 'ops']);
        $hr = $this->createUser('hr_clone', 'hr');
        $fo = $this->createUser('fo_clone', 'fo');
        $this->actingAs($hr);

        // Create PDF module
        $this->post(route('e-learning-karyawan.modules.store'), [
            'title' => 'Modul SOP Cabang',
            'division_id' => $divOps->id,
            'content_type' => 'pdf',
            'pdf_file' => $this->validPdfUpload('sop-v1.pdf'),
            'min_duration_seconds' => 30,
        ])->assertRedirect();

        $v1 = ELearningModule::where('slug', 'modul-sop-cabang')->firstOrFail();
        $originalFilePath = $v1->file_path;

        // Add question to v1
        $postTest = app(QuestionBankService::class)->getOrCreateAssessment($v1, 'post_test');
        $q1 = app(QuestionBankService::class)->createQuestion($postTest, [
            'question_type' => 'multiple_choice',
            'question_text' => 'Pertanyaan Awal?',
            'points' => 10,
            'correct_option' => 0,
            'options' => [
                ['option_text' => 'Ya'],
                ['option_text' => 'Tidak'],
            ],
        ]);

        // Unassigned / no published course -> edit updates IN PLACE
        $this->put(route('e-learning-karyawan.modules.update', $v1), [
            'title' => 'Modul SOP Cabang Revisi',
            'division_id' => $divOps->id,
            'content_type' => 'pdf',
            'min_duration_seconds' => 40,
        ])->assertRedirect();

        $v1->refresh();
        $this->assertSame(1, $v1->version);
        $this->assertTrue($v1->is_active);
        $this->assertSame('Modul SOP Cabang Revisi', $v1->title);

        // Attach v1 to both a draft course and a published course + an assignment
        $draftCourse = ELearningCourse::create([
            'title' => 'Draft Event',
            'target_role' => 'fo',
            'status' => 'draft',
            'owner_role' => 'hr',
            'created_by' => $hr->id,
        ]);
        $publishedCourse = ELearningCourse::create([
            'title' => 'Published Event',
            'target_role' => 'fo',
            'status' => 'published',
            'owner_role' => 'hr',
            'created_by' => $hr->id,
        ]);

        $draftItem = ELearningCourseItem::create([
            'course_id' => $draftCourse->id,
            'module_id' => $v1->id,
            'division_id' => $divOps->id,
            'sort_order' => 1,
        ]);
        $publishedItem = ELearningCourseItem::create([
            'course_id' => $publishedCourse->id,
            'module_id' => $v1->id,
            'locked_module_version' => 1,
            'division_id' => $divOps->id,
            'sort_order' => 1,
        ]);

        $assignment = ELearningAssignment::create([
            'user_id' => $fo->id,
            'participant_name_snapshot' => $fo->name,
            'participant_role_snapshot' => 'fo',
            'assignable_type' => ELearningModule::class,
            'assignable_id' => $v1->id,
            'assignment_sequence' => 1,
            'module_version' => 1,
            'assigned_by_user_id' => $hr->id,
            'assigned_by_role' => 'hr',
            'assigned_at' => now(),
            'status' => 'in_progress',
        ]);

        // Unanswered question on assigned module MUST still edit IN PLACE
        $this->put(route('e-learning-karyawan.modules.questions.update', [$v1, $q1]), [
            'question_type' => 'multiple_choice',
            'question_text' => 'Pertanyaan Awal (Edit In-Place)?',
            'points' => 15,
            'correct_option' => '0',
            'options' => [
                ['option_text' => 'Ya Benar'],
                ['option_text' => 'Tidak'],
            ],
        ])->assertRedirect();

        $q1->refresh();
        $this->assertTrue($q1->is_active);
        $this->assertSame('Pertanyaan Awal (Edit In-Place)?', $q1->question_text);

        // Now record an attempt answer against q1 -> editing q1 MUST clone q1 inside same assessment
        $attempt = ELearningAttempt::create([
            'assignment_id' => $assignment->id,
            'assessment_id' => $postTest->id,
            'attempt_number' => 1,
            'started_at' => now(),
            'status' => 'passed',
        ]);
        $answer = ELearningAttemptAnswer::create([
            'attempt_id' => $attempt->id,
            'question_id' => $q1->id,
            'selected_option_id' => $q1->options()->first()->id,
            'earned_points' => 15,
        ]);

        $this->put(route('e-learning-karyawan.modules.questions.update', [$v1, $q1]), [
            'question_type' => 'multiple_choice',
            'question_text' => 'Pertanyaan Versi Baru?',
            'points' => 20,
            'correct_option' => '1',
            'options' => [
                ['option_text' => 'Salah'],
                ['option_text' => 'Benar Baru'],
            ],
        ])->assertRedirect();

        $q1->refresh();
        $this->assertFalse($q1->is_active);
        $qCloned = ELearningQuestion::where('assessment_id', $postTest->id)->where('is_active', true)->firstOrFail();
        $this->assertNotSame($q1->id, $qCloned->id);
        $this->assertSame('Pertanyaan Versi Baru?', $qCloned->question_text);
        $this->assertSame($q1->id, $answer->fresh()->question_id);

        // Now edit v1 module -> MUST clone module to v2, slug '-v2', deactivate v1, reuse file_path,
        // duplicate active assessments/questions, re-point draft course item, keep published course item on v1!
        $this->put(route('e-learning-karyawan.modules.update', $v1), [
            'title' => 'Modul SOP Cabang v2',
            'division_id' => $divOps->id,
            'content_type' => 'pdf',
            'min_duration_seconds' => 60,
        ])->assertRedirect();

        $v1->refresh();
        $this->assertFalse($v1->is_active);
        $this->assertSame(1, $v1->version);
        $this->assertSame($originalFilePath, $v1->file_path);
        Storage::disk('local')->assertExists($originalFilePath);

        $v2 = ELearningModule::where('is_active', true)->where('version', 2)->firstOrFail();
        $this->assertSame('modul-sop-cabang-v2', $v2->slug);
        $this->assertSame($originalFilePath, $v2->file_path);
        $this->assertSame(1, $v2->assessments()->where('is_active', true)->count());
        $this->assertSame(1, $v2->postTest->activeQuestions()->count());
        $this->assertSame('Pertanyaan Versi Baru?', $v2->postTest->activeQuestions->first()->question_text);

        // Draft course item re-pointed to v2; published course item stays on v1
        $this->assertSame($v2->id, $draftItem->fresh()->module_id);
        $this->assertSame($v1->id, $publishedItem->fresh()->module_id);

        // Also verify slug collision handling when v2 already has a taken -v3 slug
        ELearningModule::create([
            'title' => 'Collision Stub',
            'slug' => 'modul-sop-cabang-v3',
            'content_type' => 'youtube',
            'owner_role' => 'hr',
            'is_active' => false,
        ]);
        ELearningAssignment::create([
            'user_id' => $fo->id,
            'participant_name_snapshot' => $fo->name,
            'participant_role_snapshot' => 'fo',
            'assignable_type' => ELearningModule::class,
            'assignable_id' => $v2->id,
            'assignment_sequence' => 1,
            'module_version' => 2,
            'assigned_by_user_id' => $hr->id,
            'assigned_by_role' => 'hr',
            'assigned_at' => now(),
            'status' => 'assigned',
        ]);

        $this->put(route('e-learning-karyawan.modules.update', $v2), [
            'title' => 'Modul SOP Cabang v3',
            'division_id' => $divOps->id,
            'content_type' => 'pdf',
            'min_duration_seconds' => 60,
        ])->assertRedirect();

        $v3 = ELearningModule::where('is_active', true)->where('version', 3)->firstOrFail();
        $this->assertSame('modul-sop-cabang-v3-2', $v3->slug);
    }

    public function test_korwil_sees_only_public_catalog_with_answer_keys_redacted(): void
    {
        $hr = $this->createUser('hr_pub', 'hr');
        $korwil = $this->createUser('korwil_read', 'korwil');

        $publicModule = ELearningModule::create([
            'title' => 'Modul Pustaka Publik',
            'slug' => 'modul-pustaka-publik',
            'content_type' => 'youtube',
            'content_url' => 'https://www.youtube.com/watch?v=pub',
            'is_public_library' => true,
            'owner_role' => 'hr',
            'created_by' => $hr->id,
            'is_active' => true,
        ]);

        $privateModule = ELearningModule::create([
            'title' => 'Modul Privat Internal',
            'slug' => 'modul-privat-internal',
            'content_type' => 'youtube',
            'content_url' => 'https://www.youtube.com/watch?v=priv',
            'is_public_library' => false,
            'owner_role' => 'hr',
            'created_by' => $hr->id,
            'is_active' => true,
        ]);

        $postTest = app(QuestionBankService::class)->getOrCreateAssessment($publicModule, 'post_test');
        app(QuestionBankService::class)->createQuestion($postTest, [
            'question_type' => 'multiple_choice',
            'question_text' => 'Apa kunci jawaban tersembunyi?',
            'points' => 10,
            'correct_option' => 0,
            'options' => [
                ['option_text' => 'Opsi Rahasia Pertama'],
                ['option_text' => 'Opsi Kedua'],
            ],
        ]);
        app(QuestionBankService::class)->createQuestion($postTest, [
            'question_type' => 'essay',
            'question_text' => 'Soal Esai Publik',
            'points' => 20,
            'grading_guide' => 'RUBRIK_RAHASIA_KOREKTOR',
        ]);

        $this->actingAs($korwil);

        $this->get(route('e-learning-karyawan.modules.index'))
            ->assertOk()
            ->assertSee('Modul Pustaka Publik')
            ->assertDontSee('Modul Privat Internal');

        $this->get(route('e-learning-karyawan.modules.show', $privateModule))
            ->assertForbidden();

        $showResponse = $this->get(route('e-learning-karyawan.modules.show', $publicModule));
        $showResponse->assertOk()
            ->assertSee('Apa kunci jawaban tersembunyi?')
            ->assertSee('Opsi Rahasia Pertama')
            ->assertDontSee('is_correct')
            ->assertDontSee('RUBRIK_RAHASIA_KOREKTOR')
            ->assertDontSee('Panduan Penilaian:');

        // Korwil cannot create, edit, or export/import questions
        $this->get(route('e-learning-karyawan.modules.create'))->assertForbidden();
        $this->get(route('e-learning-karyawan.modules.edit', $publicModule))->assertForbidden();
        $this->get(route('e-learning-karyawan.modules.questions.index', $publicModule))->assertForbidden();
        $this->get(route('e-learning-karyawan.modules.questions.export-excel', $publicModule))->assertForbidden();
        $this->get(route('e-learning-karyawan.modules.questions.export-pdf', $publicModule))->assertForbidden();
    }

    public function test_excel_template_exports_and_two_step_import_preview_save(): void
    {
        $hr = $this->createUser('hr_excel', 'hr');
        $this->actingAs($hr);

        $module = ELearningModule::create([
            'title' => 'Modul Impor Excel',
            'slug' => 'modul-impor-excel',
            'content_type' => 'assessment_only',
            'owner_role' => 'hr',
            'created_by' => $hr->id,
            'is_active' => true,
        ]);

        // Template download
        $this->get(route('e-learning-karyawan.modules.questions.template'))
            ->assertOk();

        // Build real Excel file in memory / temp file with 1 valid row and 1 invalid row (missing jawaban_benar)
        $export = new class implements FromArray, WithHeadings {
            public function headings(): array
            {
                return QuestionBankTemplateExport::HEADINGS;
            }

            public function array(): array
            {
                return [
                    [
                        'post_test',
                        'multiple_choice',
                        'Pertanyaan valid dari Excel',
                        15,
                        'Pilihan A',
                        'Pilihan B',
                        'Pilihan C',
                        '',
                        'B',
                        '',
                    ],
                    [
                        'post_test',
                        'multiple_choice',
                        'Pertanyaan tanpa kunci jawaban',
                        10,
                        'Opsi Satu',
                        'Opsi Dua',
                        '',
                        '',
                        '',
                        '',
                    ],
                ];
            }
        };

        $rawExcel = Excel::raw($export, \Maatwebsite\Excel\Excel::XLSX);
        $uploadedExcel = UploadedFile::fake()->createWithContent('import-soal.xlsx', $rawExcel);

        // Step 1: Preview renders both rows and highlights invalid row WITHOUT saving to DB
        $previewResponse = $this->post(route('e-learning-karyawan.modules.questions.import-preview', $module), [
            'excel_file' => $uploadedExcel,
        ]);

        $previewResponse->assertOk()
            ->assertSee('Pertanyaan valid dari Excel')
            ->assertSee('Pertanyaan tanpa kunci jawaban')
            ->assertSee('Perlu Perbaikan');

        $this->assertSame(0, ELearningQuestion::count());

        // Attempting confirm while row 2 still has empty jawaban_benar fails and writes 0 rows
        $this->post(route('e-learning-karyawan.modules.questions.import-confirm', $module), [
            'rows' => [
                [
                    'row_number' => 2,
                    'include' => '1',
                    'tipe_tes' => 'post_test',
                    'tipe_soal' => 'multiple_choice',
                    'pertanyaan' => 'Pertanyaan valid dari Excel',
                    'poin' => '15',
                    'opsi_a' => 'Pilihan A',
                    'opsi_b' => 'Pilihan B',
                    'opsi_c' => 'Pilihan C',
                    'opsi_d' => '',
                    'jawaban_benar' => 'B',
                    'panduan_penilaian' => '',
                ],
                [
                    'row_number' => 3,
                    'include' => '1',
                    'tipe_tes' => 'post_test',
                    'tipe_soal' => 'multiple_choice',
                    'pertanyaan' => 'Pertanyaan tanpa kunci jawaban',
                    'poin' => '10',
                    'opsi_a' => 'Opsi Satu',
                    'opsi_b' => 'Opsi Dua',
                    'opsi_c' => '',
                    'opsi_d' => '',
                    'jawaban_benar' => '',
                    'panduan_penilaian' => '',
                ],
            ],
        ])->assertRedirect(route('e-learning-karyawan.modules.questions.import', $module))
            ->assertSessionHasErrors('rows');

        $this->assertSame(0, ELearningQuestion::count());

        // Step 2: Fix row 2 inline and confirm -> saves both questions cleanly
        $this->post(route('e-learning-karyawan.modules.questions.import-confirm', $module), [
            'rows' => [
                [
                    'row_number' => 2,
                    'include' => '1',
                    'tipe_tes' => 'post_test',
                    'tipe_soal' => 'multiple_choice',
                    'pertanyaan' => 'Pertanyaan valid dari Excel',
                    'poin' => '15',
                    'opsi_a' => 'Pilihan A',
                    'opsi_b' => 'Pilihan B',
                    'opsi_c' => 'Pilihan C',
                    'opsi_d' => '',
                    'jawaban_benar' => 'B',
                    'panduan_penilaian' => '',
                ],
                [
                    'row_number' => 3,
                    'include' => '1',
                    'tipe_tes' => 'post_test',
                    'tipe_soal' => 'multiple_choice',
                    'pertanyaan' => 'Pertanyaan yang sudah diperbaiki inline',
                    'poin' => '10',
                    'opsi_a' => 'Opsi Satu',
                    'opsi_b' => 'Opsi Dua',
                    'opsi_c' => '',
                    'opsi_d' => '',
                    'jawaban_benar' => 'A',
                    'panduan_penilaian' => '',
                ],
            ],
        ])->assertRedirect(route('e-learning-karyawan.modules.questions.index', $module))
            ->assertSessionHasNoErrors();

        $this->assertSame(2, ELearningQuestion::count());
        $this->assertSame(5, ELearningQuestionOption::count());

        // Verify Excel & PDF export endpoints work with populated question bank
        $this->get(route('e-learning-karyawan.modules.questions.export-excel', $module))->assertOk();
        $this->get(route('e-learning-karyawan.modules.questions.export-pdf', $module))
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf');
    }
}
