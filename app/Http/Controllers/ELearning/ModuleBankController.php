<?php

namespace App\Http\Controllers\ELearning;

use App\Exports\ELearning\QuestionBankExcelExport;
use App\Exports\ELearning\QuestionBankTemplateExport;
use App\Http\Controllers\Controller;
use App\Models\Division;
use App\Models\ELearning\ELearningAssessment;
use App\Models\ELearning\ELearningModule;
use App\Models\ELearning\ELearningQuestion;
use App\Services\ELearning\ELearningCsvExportService;
use App\Services\ELearning\ELearningPermissionService;
use App\Services\ELearning\ModuleBankService;
use App\Services\ELearning\QuestionBankService;
use App\Services\ELearning\QuestionImportPreviewService;
use App\Services\ELearning\TimezoneResolverService;
use App\Services\ELearning\YoutubeVerificationService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Maatwebsite\Excel\Facades\Excel;

class ModuleBankController extends Controller
{
    public function __construct(
        private readonly ELearningPermissionService $permissions,
        private readonly ModuleBankService $moduleBank,
        private readonly QuestionBankService $questionBank,
        private readonly QuestionImportPreviewService $importPreviewService,
        private readonly ELearningCsvExportService $csvExports,
        private readonly YoutubeVerificationService $youtubeVerifier,
    ) {}

    public function index(Request $request)
    {
        $user = $request->user();
        abort_unless($this->permissions->canAccessModuleBank($user), 403);

        $filters = $request->only(['search', 'content_type', 'division_id', 'status', 'sort']);
        $modules = $this->moduleBank->visibleModulesQuery($user, $filters)
            ->paginate(12)
            ->withQueryString();

        $tzResolver = app(TimezoneResolverService::class);
        $userBranch = $user->branches()->where('branches.is_active', true)->orderBy('branches.id')->first();
        $displayTimezone = $userBranch
            ? $tzResolver->resolveForBranch($userBranch)
            : $tzResolver->normalizeTimezone(config('app.timezone'));
        $displayTzShort = $tzResolver->shortLabel($displayTimezone);

        return view('e-learning.modules.index', [
            'modules' => $modules,
            'divisions' => Division::query()->orderBy('name')->get(),
            'filters' => $filters,
            'canCreate' => $this->permissions->canManageModule($user),
            'isKorwilReadOnly' => $user->hasRole('korwil') && ! $this->permissions->isSuperadminOrHr($user),
            'permissions' => $this->permissions,
            'displayTimezone' => $displayTimezone,
            'displayTzShort' => $displayTzShort,
        ]);
    }

    public function create(Request $request)
    {
        $user = $request->user();
        abort_unless($this->permissions->canManageModule($user), 403);

        return view('e-learning.modules.form', [
            'module' => null,
            'divisions' => Division::query()->orderBy('name')->get(),
            'willClone' => false,
            'isNonHrKadiv' => $user->hasRole('kadiv') && ! $this->permissions->isHr($user),
            'hasEmptyActivePostTest' => false,
        ]);
    }

    public function store(Request $request)
    {
        $user = $request->user();
        abort_unless($this->permissions->canManageModule($user), 403);

        $data = $this->validateModuleRequest($request);
        $module = $this->moduleBank->createModule($user, $data, $request->file('pdf_file'));

        return redirect()
            ->route('e-learning-karyawan.modules.questions.index', $module)
            ->with('success', "Modul \"{$module->title}\" (v{$module->version_label}) berhasil dibuat. Silakan kelola soal tes.");
    }

    public function show(Request $request, ELearningModule $module)
    {
        $user = $request->user();
        abort_unless($this->permissions->canViewModuleCatalog($user, $module), 403);

        $canSeeAnswerKeys = $this->permissions->canManageModule($user, $module);

        $assessments = $module->assessments()
            ->where('is_active', true)
            ->orderByRaw("CASE WHEN type = 'pre_test' THEN 0 ELSE 1 END")
            ->with(['activeQuestions.options'])
            ->get();

        if (! $canSeeAnswerKeys) {
            foreach ($assessments as $assessment) {
                foreach ($assessment->activeQuestions as $question) {
                    $question->setAttribute('grading_guide', null);
                    foreach ($question->options as $option) {
                        $option->makeHidden('is_correct');
                    }
                }
            }
        }

        return view('e-learning.modules.show', [
            'module' => $module->load(['division', 'ownerDivision', 'creator']),
            'assessments' => $assessments,
            'canManage' => $canSeeAnswerKeys,
            'canSeeAnswerKeys' => $canSeeAnswerKeys,
        ]);
    }

    public function exportCsv(Request $request, ELearningModule $module)
    {
        $user = $request->user();
        abort_unless($this->permissions->canViewModuleCatalog($user, $module), 403);

        $validated = $request->validate([
            'periode' => ['nullable', 'regex:'.ELearningCsvExportService::PERIODE_REGEX],
        ]);

        return $this->csvExports->exportModule($user, $module, $validated['periode'] ?? null);
    }

    public function edit(Request $request, ELearningModule $module)
    {
        $user = $request->user();
        abort_unless($this->permissions->canManageModule($user, $module), 403);

        $willClone = $this->moduleBank->requiresCloneOnEdit($module);
        $eligibleIncompleteCount = ($willClone && $module->content_type === 'youtube')
            ? $this->moduleBank->eligibleIncompleteLearnersQuery($module)->count()
            : 0;

        return view('e-learning.modules.form', [
            'module' => $module->load(['division', 'ownerDivision']),
            'divisions' => Division::query()->orderBy('name')->get(),
            'willClone' => $willClone,
            'eligibleIncompleteCount' => $eligibleIncompleteCount,
            'semverTargets' => [
                'patch' => ModuleBankService::bumpVersionLabel($module->version_label, 'patch'),
                'minor' => ModuleBankService::bumpVersionLabel($module->version_label, 'minor'),
                'major' => ModuleBankService::bumpVersionLabel($module->version_label, 'major'),
            ],
            'isNonHrKadiv' => $user->hasRole('kadiv') && ! $this->permissions->isHr($user),
            'hasEmptyActivePostTest' => $module->assessments()
                ->where('type', 'post_test')
                ->where('is_active', true)
                ->whereDoesntHave('activeQuestions')
                ->exists(),
        ]);
    }

    public function update(Request $request, ELearningModule $module)
    {
        $user = $request->user();
        abort_unless($this->permissions->canManageModule($user, $module), 403);

        $data = $this->validateModuleRequest($request);
        $result = $this->moduleBank->updateModule($user, $module, $data, $request->file('pdf_file'));
        /** @var ELearningModule $saved */
        $saved = $result['module'];

        $message = $result['cloned']
            ? "Modul berhasil di-clone ke versi baru (v{$saved->version_label}) dengan slug {$saved->slug}; versi lama tetap tersimpan nonaktif."
            : "Modul \"{$saved->title}\" (v{$saved->version_label}) berhasil diperbarui.";

        if (! empty($result['migrated_count'])) {
            $message .= " {$result['migrated_count']} peserta aktif belum selesai dialihkan ke versi baru.";
        }

        return redirect()
            ->route('e-learning-karyawan.modules.edit', $saved)
            ->with('success', $message);
    }

    public function deactivate(Request $request, ELearningModule $module)
    {
        $user = $request->user();
        abort_unless($this->permissions->canManageModule($user, $module), 403);

        $this->moduleBank->deactivateModule($module);

        return redirect()
            ->route('e-learning-karyawan.modules.index')
            ->with('success', "Modul \"{$module->title}\" (v{$module->version_label}) dinonaktifkan dari katalog.");
    }

    public function downloadPdf(Request $request, ELearningModule $module)
    {
        $user = $request->user();
        abort_unless($this->permissions->canViewModuleCatalog($user, $module), 403);
        abort_unless($module->content_type === 'pdf' && $module->file_path, 404, 'Dokumen PDF tidak tersedia.');
        abort_unless(Storage::disk('local')->exists($module->file_path), 404, 'Berkas PDF tidak ditemukan.');

        return Storage::disk('local')->download(
            $module->file_path,
            $module->slug.'.pdf',
            [
                'Content-Type' => 'application/pdf',
                'Cache-Control' => 'private, no-store, max-age=0',
                'Pragma' => 'no-cache',
            ]
        );
    }

    public function questions(Request $request, ELearningModule $module)
    {
        $user = $request->user();
        abort_unless($this->permissions->canManageModule($user, $module), 403);

        $preTest = $module->assessments()
            ->where('type', 'pre_test')
            ->with(['activeQuestions' => fn ($q) => $q->withCount('attemptAnswers')->with('options')])
            ->first();

        $postTest = $module->assessments()
            ->where('type', 'post_test')
            ->with(['activeQuestions' => fn ($q) => $q->withCount('attemptAnswers')->with('options')])
            ->first();

        $activeTab = $request->query('tab');
        if (! in_array($activeTab, ELearningAssessment::TYPES, true)) {
            $oldType = old('assessment_type');
            $activeTab = in_array($oldType, ELearningAssessment::TYPES, true) ? $oldType : 'post_test';
        }

        return view('e-learning.modules.questions', [
            'module' => $module->load(['division', 'ownerDivision']),
            'preTest' => $preTest,
            'postTest' => $postTest,
            'activeTab' => $activeTab,
        ]);
    }

    public function updateAssessment(Request $request, ELearningModule $module, string $type)
    {
        $user = $request->user();
        abort_unless($this->permissions->canManageModule($user, $module), 403);
        abort_unless(in_array($type, ELearningAssessment::TYPES, true), 404);

        $validated = $request->validate([
            'passing_grade' => ['nullable', 'integer', 'min:0', 'max:100'],
            'max_attempts' => ['nullable', 'integer', 'min:0', 'max:50'],
            'time_limit_minutes' => ['nullable', 'integer', 'min:1', 'max:300'],
            'shuffle_questions' => ['nullable', 'boolean'],
            'shuffle_options' => ['nullable', 'boolean'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $assessment = $this->questionBank->getOrCreateAssessment($module, $type);
        $this->questionBank->updateAssessmentSettings($assessment, [
            'passing_grade' => $validated['passing_grade'] ?? 80,
            'max_attempts' => $validated['max_attempts'] ?? 3,
            'time_limit_minutes' => $validated['time_limit_minutes'] ?? null,
            'shuffle_questions' => $request->boolean('shuffle_questions'),
            'shuffle_options' => $request->boolean('shuffle_options'),
            'is_active' => $request->boolean('is_active', true),
        ]);

        return redirect()
            ->route('e-learning-karyawan.modules.questions.index', ['module' => $module, 'tab' => $type])
            ->with('success', 'Pengaturan '.($type === 'pre_test' ? 'Pre-Test' : 'Post-Test').' berhasil disimpan.');
    }

    public function storeQuestion(Request $request, ELearningModule $module)
    {
        $user = $request->user();
        abort_unless($this->permissions->canManageModule($user, $module), 403);

        $request->validate([
            'assessment_type' => ['required', Rule::in(ELearningAssessment::TYPES)],
            'question_type' => ['required', Rule::in(ELearningQuestion::TYPES)],
            'question_text' => ['required', 'string'],
            'points' => ['required', 'integer', 'min:1', 'max:1000'],
        ]);

        $assessment = $this->questionBank->getOrCreateAssessment($module, $request->input('assessment_type'));
        $this->questionBank->createQuestion($assessment, $request->only([
            'question_type',
            'question_text',
            'points',
            'grading_guide',
            'sort_order',
            'options',
            'correct_option',
        ]));

        $assessmentType = (string) $request->input('assessment_type');

        return redirect()
            ->route('e-learning-karyawan.modules.questions.index', ['module' => $module, 'tab' => $assessmentType])
            ->with('success', 'Soal baru berhasil ditambahkan.');
    }

    public function updateQuestion(Request $request, ELearningModule $module, ELearningQuestion $question)
    {
        $user = $request->user();
        abort_unless($this->permissions->canManageModule($user, $module), 403);
        abort_unless((int) $question->assessment?->module_id === (int) $module->id, 404);

        $request->validate([
            'question_type' => ['required', Rule::in(ELearningQuestion::TYPES)],
            'question_text' => ['required', 'string'],
            'points' => ['required', 'integer', 'min:1', 'max:1000'],
        ]);

        $result = $this->questionBank->updateQuestion($question, $request->only([
            'question_type',
            'question_text',
            'points',
            'grading_guide',
            'sort_order',
            'options',
            'correct_option',
        ]));

        if ($result['cloned']) {
            $this->moduleBank->bumpModuleVersionForQuestionSync($module);
        }

        $message = $result['cloned']
            ? 'Soal sudah memiliki riwayat jawaban peserta sehingga di-clone menjadi soal aktif baru (versi modul otomatis naik ke v'.$module->fresh()->version_label.'); versi soal lama dinonaktifkan untuk menjaga arsip nilai.'
            : 'Soal berhasil diperbarui.';

        $tab = $question->assessment?->type ?? 'post_test';

        return redirect()
            ->route('e-learning-karyawan.modules.questions.index', ['module' => $module, 'tab' => $tab])
            ->with('success', $message);
    }

    public function destroyQuestion(Request $request, ELearningModule $module, ELearningQuestion $question)
    {
        $user = $request->user();
        abort_unless($this->permissions->canManageModule($user, $module), 403);
        abort_unless((int) $question->assessment?->module_id === (int) $module->id, 404);

        $tab = $question->assessment?->type ?? 'post_test';
        $this->questionBank->deactivateQuestion($question);

        return redirect()
            ->route('e-learning-karyawan.modules.questions.index', ['module' => $module, 'tab' => $tab])
            ->with('success', 'Soal dinonaktifkan dari daftar aktif.');
    }

    public function downloadTemplate(Request $request)
    {
        abort_unless($this->permissions->canManageModule($request->user()), 403);

        return Excel::download(
            new QuestionBankTemplateExport(),
            'template-bank-soal-elearning.xlsx'
        );
    }

    public function exportExcel(Request $request, ELearningModule $module)
    {
        abort_unless($this->permissions->canManageModule($request->user(), $module), 403);

        return Excel::download(
            new QuestionBankExcelExport($module),
            "bank-soal-{$module->slug}.xlsx"
        );
    }

    public function exportPdf(Request $request, ELearningModule $module)
    {
        abort_unless($this->permissions->canManageModule($request->user(), $module), 403);

        $assessments = $module->assessments()
            ->where('is_active', true)
            ->orderByRaw("CASE WHEN type = 'pre_test' THEN 0 ELSE 1 END")
            ->with(['activeQuestions.options'])
            ->get();

        $pdf = Pdf::loadView('e-learning.modules.pdf.questions', [
            'module' => $module->load(['division', 'ownerDivision']),
            'assessments' => $assessments,
        ])->setPaper('a4', 'portrait');

        return $pdf->download("bank-soal-{$module->slug}.pdf");
    }

    public function importForm(Request $request, ELearningModule $module)
    {
        abort_unless($this->permissions->canManageModule($request->user(), $module), 403);

        $previewState = session('preview_state', [
            'header_errors' => [],
            'rows' => [],
            'valid_count' => 0,
            'error_count' => 0,
        ]);

        return view('e-learning.modules.import-preview', [
            'module' => $module,
            'previewState' => $previewState,
        ]);
    }

    public function importPreview(Request $request, ELearningModule $module)
    {
        abort_unless($this->permissions->canManageModule($request->user(), $module), 403);

        $request->validate([
            'excel_file' => ['required', 'file', 'mimes:xlsx,xls,csv', 'max:5120'],
        ], [
            'excel_file.required' => 'Pilih file Excel/CSV terlebih dahulu.',
            'excel_file.mimes' => 'Format file harus .xlsx, .xls, atau .csv.',
            'excel_file.max' => 'Ukuran file Excel maksimal 5 MB.',
        ]);

        $previewState = $this->importPreviewService->parseUploadedFile($request->file('excel_file'));

        return view('e-learning.modules.import-preview', [
            'module' => $module,
            'previewState' => $previewState,
        ]);
    }

    public function importConfirm(Request $request, ELearningModule $module)
    {
        abort_unless($this->permissions->canManageModule($request->user(), $module), 403);

        $rows = $request->input('rows', []);
        if (! is_array($rows) || $rows === []) {
            return redirect()
                ->route('e-learning-karyawan.modules.questions.import', $module)
                ->withErrors(['rows' => 'Tidak ada data soal yang dikirim untuk disimpan.']);
        }

        $checked = $this->importPreviewService->validateRows($rows);
        if ($checked['error_count'] > 0) {
            return redirect()
                ->route('e-learning-karyawan.modules.questions.import', $module)
                ->with('preview_state', $checked)
                ->withErrors(['rows' => 'Masih terdapat '.$checked['error_count'].' baris tidak valid. Perbaiki langsung pada tabel preview sebelum menyimpan.']);
        }

        $included = array_filter($checked['rows'], fn (array $r): bool => (bool) $r['include']);
        if ($included === []) {
            return redirect()
                ->route('e-learning-karyawan.modules.questions.import', $module)
                ->with('preview_state', $checked)
                ->withErrors(['rows' => 'Pilih minimal 1 baris soal untuk disimpan.']);
        }

        $savedCount = $this->importPreviewService->commitPreviewRows($module, $checked['rows']);

        return redirect()
            ->route('e-learning-karyawan.modules.questions.index', $module)
            ->with('success', "{$savedCount} soal berhasil diimpor ke modul \"{$module->title}\".");
    }

    public function checkYoutube(Request $request)
    {
        $user = $request->user();
        abort_unless(
            $this->permissions->canManageModule($user) || $this->permissions->canAccessModuleBank($user),
            403
        );

        $validated = $request->validate([
            'url' => ['required', 'string', 'max:2000'],
        ]);

        return response()->json($this->youtubeVerifier->verifyUrl($validated['url'], 5));
    }

    public function recheckYoutube(Request $request, ELearningModule $module)
    {
        $user = $request->user();
        abort_unless(
            $this->permissions->canManageModule($user, $module) || $this->permissions->canViewModuleCatalog($user, $module),
            403
        );

        if ($module->content_type !== 'youtube') {
            return back();
        }

        $result = $this->youtubeVerifier->verifyUrl($module->content_url, 5);

        if ($result['status'] === 'ok') {
            $module->update([
                'last_video_error_at' => null,
                'last_video_error_code' => null,
            ]);

            return back()->with('success', 'Akses video YouTube terverifikasi aktif dan dapat diputar.');
        }

        if ($result['status'] === 'blocked') {
            $module->update([
                'last_video_error_at' => now(),
                'last_video_error_code' => (string) ($result['http_status'] ?? 'blocked'),
            ]);

            return back()->withErrors(['youtube' => $result['message'] ?? 'Video tidak dapat diputar.']);
        }

        return back()->with('warning', $result['message'] ?? 'Koneksi ke YouTube lambat. Silakan coba beberapa saat lagi.');
    }

    /**
     * @return array<string, mixed>
     */
    private function validateModuleRequest(Request $request): array
    {
        return $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'division_id' => ['nullable', 'integer', 'exists:divisions,id'],
            'owner_division_id' => ['nullable', 'integer', 'exists:divisions,id'],
            'content_type' => ['required', Rule::in(ELearningModule::CONTENT_TYPES)],
            'content_url' => [
                'nullable',
                'string',
                'max:2000',
                Rule::requiredIf(fn () => in_array($request->input('content_type'), ['youtube', 'canva', 'zoom'], true)),
            ],
            'zoom_passcode' => ['nullable', 'string', 'max:100'],
            'min_duration_seconds' => ['nullable', 'integer', 'min:0', 'max:86400'],
            'youtube_duration_seconds' => [
                'nullable',
                'integer',
                'min:1',
                'max:86400',
                Rule::requiredIf(fn () => $request->input('content_type') === 'youtube'),
            ],
            'is_public_library' => ['nullable', 'boolean'],
            'version_tier' => ['nullable', Rule::in(['patch', 'minor', 'major'])],
            'version_note' => ['nullable', 'string', 'max:255'],
            'migrate_incomplete' => ['nullable', Rule::in(['keep', 'migrate'])],
            'migration_due_date' => ['nullable', 'date', Rule::requiredIf(fn () => $request->input('migrate_incomplete') === 'migrate')],
            'pdf_file' => ['nullable', 'file', 'mimes:pdf', 'mimetypes:application/pdf', 'max:'.ModuleBankService::MAX_PDF_KB],
        ], [
            'youtube_duration_seconds.required' => 'Durasi video YouTube wajib terisi (klik "Ambil Data Video" atau isi manual jika jaringan lambat).',
            'youtube_duration_seconds.min' => 'Durasi video YouTube minimal 1 detik.',
        ]);
    }
}
