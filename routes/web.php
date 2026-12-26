<?php

use App\Http\Controllers\AttendanceController;
use App\Http\Controllers\BranchController;
use App\Http\Controllers\BranchUserController;
use App\Http\Controllers\Contact90Controller;
use App\Http\Controllers\DailyReportController;
use App\Http\Controllers\DailyReportFoController;
use App\Http\Controllers\DailyReportFoPhotoCleanupController;
use App\Http\Controllers\ELearningKaryawanController;
use App\Http\Controllers\FotoClosingController;
use App\Http\Controllers\FotoPresensiController;
use App\Http\Controllers\KpiReconciliationController;
use App\Http\Controllers\KpiRoleController;
use App\Http\Controllers\MasterDataController;
use App\Http\Controllers\Payroll\GajihPokokController;
use App\Http\Controllers\Payroll\GajihPokokImportController;
use App\Http\Controllers\Payroll\PayrollController;
use App\Http\Controllers\Payroll\PotonganController;
use App\Http\Controllers\Payroll\PotonganImportController;
use App\Http\Controllers\PersonTargetController;
use App\Http\Controllers\PresensiController;
use App\Http\Controllers\PresensiExportController;
use App\Http\Controllers\PresensiImportController;
use App\Http\Controllers\PresensiKaryawanController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\Superadmin\PresensiPhotoCleanupController;
use App\Http\Controllers\RankingFoController;
use App\Http\Controllers\ReportOfficialDataController;
use App\Http\Controllers\ReportTargetController;
use App\Http\Controllers\ReportTemplateController;
use App\Http\Controllers\RoleDailyReportController;
use App\Http\Controllers\TaskAssigneeController;
use App\Http\Controllers\TaskAttachmentController;
use App\Http\Controllers\ThreeHourReportDashboardController;
// use App\Http\Controllers\Payroll\PotonganImportController;
use App\Http\Controllers\ThreeHourReportManagerController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\UserTemplateController;
use App\Http\Controllers\ValidationController;
// use App\Http\Controllers\ProfileController;
// use App\Http\Controllers\UserController;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;

Route::get('/', fn() => view('auth.login'))->middleware('guest');
Route::get('/kanban', fn() => view('kanban'))->middleware('guest'); // v before

Route::get('/superadmin-1-manajemen-role', fn() => view('kanbantest.superadmin-1-manajemen-role'))->middleware('guest');
Route::get('/superadmin-2-koreksi-data', fn() => view('kanbantest.superadmin-2-koreksi-data'))->middleware('guest');

Route::get('/owner-1-dashboard', fn() => view('kanbantest.owner-1-dashboard'))->middleware('guest');
Route::get('/owner-2-drilldown', fn() => view('kanbantest.owner-2-drilldown'))->middleware('guest');

Route::get('/ketua-1-board', fn() => view('kanbantest.ketua-1-board'))->middleware('guest');
Route::get('/ketua-2-list-goal', fn() => view('kanbantest.ketua-2-list-goal'))->middleware('guest');
Route::get('/ketua-3-form-goal', fn() => view('kanbantest.ketua-3-form-goal'))->middleware('guest');
Route::get('/ketua-4-drilldown', fn() => view('kanbantest.ketua-4-drilldown'))->middleware('guest');

Route::get('/direktur-1-board', fn() => view('kanbantest.direktur-1-board'))->middleware('guest');
Route::get('/direktur-2-list-goal', fn() => view('kanbantest.direktur-2-list-goal'))->middleware('guest');
Route::get('/direktur-3-form-breakdown', fn() => view('kanbantest.direktur-3-form-breakdown'))->middleware('guest');
Route::get('/direktur-4-drilldown', fn() => view('kanbantest.direktur-4-drilldown'))->middleware('guest');

Route::get('/spi-1-board', fn() => view('kanbantest.spi-1-board'))->middleware('guest');
Route::get('/spi-2-list-goal', fn() => view('kanbantest.spi-2-list-goal'))->middleware('guest');
Route::get('/spi-3-form-breakdown', fn() => view('kanbantest.spi-3-form-breakdown'))->middleware('guest');
Route::get('/spi-4-drilldown', fn() => view('kanbantest.spi-4-drilldown'))->middleware('guest');

Route::get('/kadiv-1-board', fn() => view('kanbantest.kadiv-1-board'))->middleware('guest');
Route::get('/kadiv-2-list-goal', fn() => view('kanbantest.kadiv-2-list-goal'))->middleware('guest');
Route::get('/kadiv-3-form-breakdown', fn() => view('kanbantest.kadiv-3-form-breakdown'))->middleware('guest');
Route::get('/kadiv-4-drilldown', fn() => view('kanbantest.kadiv-4-drilldown'))->middleware('guest');

Route::get('/korea-1-board', fn() => view('kanbantest.korea-1-board'))->middleware('guest');
Route::get('/korea-2-list-goal', fn() => view('kanbantest.korea-2-list-goal'))->middleware('guest');
Route::get('/korea-3-form-breakdown', fn() => view('kanbantest.korea-3-form-breakdown'))->middleware('guest');
Route::get('/korea-4-drilldown', fn() => view('kanbantest.korea-4-drilldown'))->middleware('guest');

Route::get('/am-1-board', fn() => view('kanbantest.am-1-board'))->middleware('guest');
Route::get('/am-2-list-goal', fn() => view('kanbantest.am-2-list-goal'))->middleware('guest');
Route::get('/am-3-form-breakdown', fn() => view('kanbantest.am-3-form-breakdown'))->middleware('guest');
Route::get('/am-4-drilldown', fn() => view('kanbantest.am-4-drilldown'))->middleware('guest');

Route::get('/staff-fo-1-board', fn() => view('kanbantest.staff-fo-1-board'))->middleware('guest');

Route::get('/gd-test', function () {
    dd(gd_info());
});
// Route::get('/dashboard', function () {
//     $today = \Carbon\Carbon::today();
//     $bulan = $today->month;
//     $tahun = $today->year;

//     $totalKaryawan = \App\Models\User::count();

//     $presensiHariIni = \App\Models\Presensi::whereDate('tanggal', $today)
//         ->where('status', 'CHECK_IN')
//         ->with(['user', 'branch'])
//         ->latest('jam')
//         ->get();

//     $hadirHariIni     = $presensiHariIni->count();
//     $terlambatHariIni = $presensiHariIni->filter(fn($p) => $p->hitungPotonganTerlambat()['menit_terlambat'] > 0)->count();
//     $presensiTerbaru  = $presensiHariIni->take(10);

//     $presensiCheckIn = \App\Models\Presensi::forMonth($bulan, $tahun)
//         ->checkIn()
//         ->with('user')
//         ->get();

//     $rekapBulanIni = ['hadir' => 0, 'terlambat' => 0, 'izin' => 0, 'absen' => 0];

//     foreach ($presensiCheckIn as $p) {
//         $ket = strtolower($p->keterangan ?? '');
//         if (str_contains($ket, 'sakit') || str_contains($ket, 'izin')) {
//             $rekapBulanIni['izin']++;
//         } else {
//             $pot = $p->hitungPotonganTerlambat();
//             $pot['menit_terlambat'] > 0 ? $rekapBulanIni['terlambat']++ : $rekapBulanIni['hadir']++;
//         }
//     }
//     $rekapBulanIni['absen'] = max(0, $totalKaryawan - $presensiCheckIn->pluck('user_id')->unique()->count());

//     $topTerlambat = collect();
//     foreach ($presensiCheckIn->groupBy('user_id') as $records) {
//         $jumlah = 0;
//         $totalPot = 0;
//         foreach ($records as $r) {
//             $pot = $r->hitungPotonganTerlambat();
//             if ($pot['menit_terlambat'] > 0) {
//                 $jumlah++;
//                 $totalPot += $pot['potongan'];
//             }
//         }
//         if ($jumlah > 0) {
//             $topTerlambat->push((object)['user' => $records->first()->user, 'jumlah_terlambat' => $jumlah, 'total_potongan' => $totalPot]);
//         }
//     }
//     $topTerlambat = $topTerlambat->sortByDesc('jumlah_terlambat')->take(5);

//     $reportToday    = \App\Models\DailyReportFo::whereDate('tanggal', $today);
//     $reportPending  = (clone $reportToday)->pendingValidation()->count();
//     $reportApproved = (clone $reportToday)->approved()->count();
//     $reportRejected = (clone $reportToday)->rejected()->count();

//     return view('dashboard', compact(
//         'totalKaryawan',
//         'hadirHariIni',
//         'terlambatHariIni',
//         'presensiTerbaru',
//         'rekapBulanIni',
//         'topTerlambat',
//         'reportPending',
//         'reportApproved',
//         'reportRejected'
//     ));
// })->middleware(['auth', 'verified'])->name('dashboard');
Route::get('/dashboard', fn() => view('dashboard'))
    ->middleware(['auth', 'verified'])
    ->name('dashboard');
Route::middleware('auth')->group(function () {

    Route::get('/panduan-sistem', [App\Http\Controllers\PanduanSistemController::class, 'index'])
        ->name('panduan-sistem.index');
    Route::get('/panduan-sistem/modul/{role}/download', [App\Http\Controllers\GuideModuleController::class, 'download'])
        ->name('guide-modules.download');
    Route::middleware('role:superadmin')->prefix('superadmin/modul-panduan')->name('guide-modules.admin.')->group(function () {
        Route::get('/', [App\Http\Controllers\GuideModuleController::class, 'index'])->name('index');
        Route::post('/{role}', [App\Http\Controllers\GuideModuleController::class, 'store'])->name('store');
    });
    Route::get('/gaji-pokok/{gajihPokok}/export-pdf', [GajihPokokController::class, 'exportPdf'])
        ->name('gaji-pokok.export-pdf');

    Route::prefix('absensi')->name('absensi.')->group(function () {

        // Halaman utama absensi
        Route::get('/', [AttendanceController::class, 'index'])->name('index');

        // Proses store absensi
        Route::post('/', [AttendanceController::class, 'store'])->name('store');
    });
    Route::get('/branch/switch/{branch}', [App\Http\Controllers\AttendanceController::class, 'switchBranch'])->name('branch.switch');
    Route::get('/absensi/riwayat',  [App\Http\Controllers\AttendanceController::class, 'riwayat'])->name('absensi.riwayat');

    Route::get('/gaji-saya', [PayrollController::class, 'show'])
        ->name('gaji-saya.show')
        ->middleware('auth');

    Route::resource('presensi-karyawan', PresensiKaryawanController::class);

    // E-Learning custom sub-routes MUST stay above Route::resource('e-learning-karyawan', ...)
    Route::prefix('e-learning-karyawan')->name('e-learning-karyawan.')->group(function () {
        Route::prefix('learn')->name('learn.')->group(function () {
            Route::get('/', [\App\Http\Controllers\ELearning\LearningSpaceController::class, 'index'])->name('index');
            Route::get('/courses/{assignment}', [\App\Http\Controllers\ELearning\LearningSpaceController::class, 'showCourse'])->name('course');
            Route::get('/courses/{assignment}/divisions/{divisionId}', [\App\Http\Controllers\ELearning\LearningSpaceController::class, 'courseDivision'])->name('course-division');
            Route::get('/modules/{assignment}', [\App\Http\Controllers\ELearning\LearningSpaceController::class, 'showModule'])->name('module');
            Route::get('/modules/{assignment}/pdf', [\App\Http\Controllers\ELearning\LearningSpaceController::class, 'streamPdf'])->name('pdf');
            Route::post('/modules/{assignment}/heartbeat', [\App\Http\Controllers\ELearning\LearningSpaceController::class, 'heartbeat'])->name('heartbeat');
            Route::post('/modules/{assignment}/complete', [\App\Http\Controllers\ELearning\LearningSpaceController::class, 'complete'])->name('complete');
            Route::post('/modules/{assignment}/report-video-error', [\App\Http\Controllers\ELearning\LearningSpaceController::class, 'reportVideoError'])->name('report-video-error');
            Route::get('/attempts/{attempt}/review', [\App\Http\Controllers\ELearning\LearningSpaceController::class, 'reviewAttempt'])->name('attempt-review');
            Route::get('/attempts/{attempt}/answers/{answer}/file', [\App\Http\Controllers\ELearning\LearningSpaceController::class, 'downloadOwnAnswerFile'])->name('attempt-answer-file');
        });
        Route::get('/certificates', [\App\Http\Controllers\ELearning\CertificateController::class, 'index'])->name('certificates.index');
        Route::get('/certificates/verify', [\App\Http\Controllers\ELearning\CertificateController::class, 'verify'])->name('certificates.verify');
        Route::get('/certificates/{assignment}/pdf', [\App\Http\Controllers\ELearning\CertificateController::class, 'download'])->name('certificates.download');
        Route::get('/monitoring/export', [\App\Http\Controllers\ELearning\MonitoringReportController::class, 'export'])->name('monitoring.export');
        Route::get('/monitoring/export-csv', [\App\Http\Controllers\ELearning\MonitoringReportController::class, 'exportCsv'])->name('monitoring.export-csv');
        Route::get('/monitoring/employees/{employee}/export-csv', [\App\Http\Controllers\ELearning\MonitoringReportController::class, 'exportEmployeeCsv'])->whereNumber('employee')->name('monitoring.employee-export-csv');
        Route::get('/monitoring/employees/{employee}', [\App\Http\Controllers\ELearning\MonitoringReportController::class, 'profile'])->whereNumber('employee')->name('monitoring.profile');
        Route::get('/monitoring/attempts/{attempt}', [\App\Http\Controllers\ELearning\MonitoringReportController::class, 'inspectAttempt'])->whereNumber('attempt')->name('monitoring.attempt');
        Route::get('/monitoring/answers/{answer}/file', [\App\Http\Controllers\ELearning\MonitoringReportController::class, 'downloadAnswerFile'])->whereNumber('answer')->name('monitoring.answer-file');
        Route::get('/monitoring', [\App\Http\Controllers\ELearning\MonitoringReportController::class, 'index'])->name('monitoring.index');

        Route::prefix('grading')->name('grading.')->group(function () {
            Route::get('/', [\App\Http\Controllers\ELearning\EssayGradingController::class, 'index'])->name('index');
            Route::get('/attempts/{attempt}', [\App\Http\Controllers\ELearning\EssayGradingController::class, 'show'])->name('show');
            Route::post('/attempts/{attempt}', [\App\Http\Controllers\ELearning\EssayGradingController::class, 'grade'])->name('grade');
            Route::get('/answers/{answer}/file', [\App\Http\Controllers\ELearning\EssayGradingController::class, 'downloadAnswerFile'])->name('answer-file');
        });

        Route::prefix('assessments')->name('assessments.')->group(function () {
            Route::get('/assignments/{assignment}/{type}', [\App\Http\Controllers\ELearning\AssessmentEngineController::class, 'intro'])->name('intro');
            Route::post('/assignments/{assignment}/{type}/start', [\App\Http\Controllers\ELearning\AssessmentEngineController::class, 'start'])->name('start');
            Route::get('/attempts/{attempt}', [\App\Http\Controllers\ELearning\AssessmentEngineController::class, 'attempt'])->name('attempt');
            Route::post('/attempts/{attempt}/questions/{question}/answer', [\App\Http\Controllers\ELearning\AssessmentEngineController::class, 'save'])->name('save');
            Route::post('/attempts/{attempt}/submit', [\App\Http\Controllers\ELearning\AssessmentEngineController::class, 'submit'])->name('submit');
            Route::get('/attempts/{attempt}/result', [\App\Http\Controllers\ELearning\AssessmentEngineController::class, 'result'])->name('result');
        });

        Route::prefix('assignments')->name('assignments.')->group(function () {
            Route::get('/', [\App\Http\Controllers\ELearning\AssignmentController::class, 'index'])->name('index');
            Route::get('/create', [\App\Http\Controllers\ELearning\AssignmentController::class, 'create'])->name('create');
            Route::post('/', [\App\Http\Controllers\ELearning\AssignmentController::class, 'store'])->name('store');
            Route::get('/{assignment}', [\App\Http\Controllers\ELearning\AssignmentController::class, 'show'])->whereNumber('assignment')->name('show');
            Route::post('/bulk-reset-attempt', [\App\Http\Controllers\ELearning\AssessmentEngineController::class, 'bulkResetAttempts'])->name('bulk-reset-attempt');
            Route::post('/{assignment}/reset-attempt', [\App\Http\Controllers\ELearning\AssessmentEngineController::class, 'resetAttempt'])->name('reset-attempt');
            Route::post('/{assignment}/excuse', [\App\Http\Controllers\ELearning\AssignmentController::class, 'excuse'])->name('excuse');
            Route::delete('/{assignment}', [\App\Http\Controllers\ELearning\AssignmentController::class, 'destroy'])->name('destroy');
        });

        Route::prefix('courses')->name('courses.')->group(function () {
            Route::get('/', [\App\Http\Controllers\ELearning\CourseEventController::class, 'index'])->name('index');
            Route::get('/create', [\App\Http\Controllers\ELearning\CourseEventController::class, 'create'])->name('create');
            Route::post('/', [\App\Http\Controllers\ELearning\CourseEventController::class, 'store'])->name('store');
            Route::get('/{course}', [\App\Http\Controllers\ELearning\CourseEventController::class, 'show'])->name('show');
            Route::get('/{course}/export-csv', [\App\Http\Controllers\ELearning\CourseEventController::class, 'exportCsv'])->name('export-csv');
            Route::get('/{course}/edit', [\App\Http\Controllers\ELearning\CourseEventController::class, 'edit'])->name('edit');
            Route::put('/{course}', [\App\Http\Controllers\ELearning\CourseEventController::class, 'update'])->name('update');
            Route::post('/{course}/select-modules', [\App\Http\Controllers\ELearning\CourseEventController::class, 'selectModules'])->name('select-modules');
            Route::post('/{course}/publish', [\App\Http\Controllers\ELearning\CourseEventController::class, 'publish'])->name('publish');
            Route::post('/{course}/late-joiners', [\App\Http\Controllers\ELearning\CourseEventController::class, 'enrollLateJoiners'])->name('late-joiners');
            Route::patch('/{course}/archive', [\App\Http\Controllers\ELearning\CourseEventController::class, 'archive'])->name('archive');
        });

        Route::prefix('modules')->name('modules.')->group(function () {
            Route::get('/', [\App\Http\Controllers\ELearning\ModuleBankController::class, 'index'])->name('index');
            Route::get('/create', [\App\Http\Controllers\ELearning\ModuleBankController::class, 'create'])->name('create');
            Route::post('/', [\App\Http\Controllers\ELearning\ModuleBankController::class, 'store'])->name('store');
            Route::post('/check-youtube', [\App\Http\Controllers\ELearning\ModuleBankController::class, 'checkYoutube'])->name('check-youtube');
            Route::get('/questions/template', [\App\Http\Controllers\ELearning\ModuleBankController::class, 'downloadTemplate'])->name('questions.template');

            Route::get('/{module}', [\App\Http\Controllers\ELearning\ModuleBankController::class, 'show'])->name('show');
            Route::post('/{module}/recheck-youtube', [\App\Http\Controllers\ELearning\ModuleBankController::class, 'recheckYoutube'])->name('recheck-youtube');
            Route::get('/{module}/export-csv', [\App\Http\Controllers\ELearning\ModuleBankController::class, 'exportCsv'])->name('export-csv');
            Route::get('/{module}/edit', [\App\Http\Controllers\ELearning\ModuleBankController::class, 'edit'])->name('edit');
            Route::put('/{module}', [\App\Http\Controllers\ELearning\ModuleBankController::class, 'update'])->name('update');
            Route::patch('/{module}/deactivate', [\App\Http\Controllers\ELearning\ModuleBankController::class, 'deactivate'])->name('deactivate');
            Route::get('/{module}/pdf', [\App\Http\Controllers\ELearning\ModuleBankController::class, 'downloadPdf'])->name('pdf');

            Route::get('/{module}/questions', [\App\Http\Controllers\ELearning\ModuleBankController::class, 'questions'])->name('questions.index');
            Route::put('/{module}/assessments/{type}', [\App\Http\Controllers\ELearning\ModuleBankController::class, 'updateAssessment'])->name('assessments.update');
            Route::post('/{module}/questions', [\App\Http\Controllers\ELearning\ModuleBankController::class, 'storeQuestion'])->name('questions.store');
            Route::put('/{module}/questions/{question}', [\App\Http\Controllers\ELearning\ModuleBankController::class, 'updateQuestion'])->name('questions.update');
            Route::delete('/{module}/questions/{question}', [\App\Http\Controllers\ELearning\ModuleBankController::class, 'destroyQuestion'])->name('questions.destroy');

            Route::get('/{module}/questions/export/excel', [\App\Http\Controllers\ELearning\ModuleBankController::class, 'exportExcel'])->name('questions.export-excel');
            Route::get('/{module}/questions/export/pdf', [\App\Http\Controllers\ELearning\ModuleBankController::class, 'exportPdf'])->name('questions.export-pdf');
            Route::get('/{module}/questions/import', [\App\Http\Controllers\ELearning\ModuleBankController::class, 'importForm'])->name('questions.import');
            Route::post('/{module}/questions/import/preview', [\App\Http\Controllers\ELearning\ModuleBankController::class, 'importPreview'])->name('questions.import-preview');
            Route::post('/{module}/questions/import/confirm', [\App\Http\Controllers\ELearning\ModuleBankController::class, 'importConfirm'])->name('questions.import-confirm');
        });
    });
    Route::resource('e-learning-karyawan', ELearningKaryawanController::class);

    Route::middleware('role:kadiv|superadmin')->group(function () {
        Route::prefix('data-resmi')->name('data-resmi.')->group(function () {
            Route::get('/', [ReportOfficialDataController::class, 'index'])->name('index');
            Route::get('/template', [ReportOfficialDataController::class, 'template'])->name('template');
            Route::post('/', [ReportOfficialDataController::class, 'store'])->name('store');
        });
    });

    Route::middleware('role:superadmin')->group(function () {
        Route::get('/kpi-roles', [KpiRoleController::class, 'index'])->name('kpi-roles.index');
        Route::put('/kpi-roles/{user}', [KpiRoleController::class, 'update'])->name('kpi-roles.update');
    });

    Route::middleware('role:superadmin|marketing|owner|ketua|direktur_utama|direktur_bisnis|direktur_operasional|kadiv|staff')->group(function () {
        Route::get('/rekonsiliasi', [App\Http\Controllers\ReportReconciliationController::class, 'index'])->name('rekonsiliasi.index');
    });

    Route::middleware('role:superadmin|marketing|owner|ketua|direktur_utama|direktur_bisnis|direktur_operasional|kadiv|staff|korwil|manager|fo')->group(function () {
        Route::get('/rekonsiliasi-kpi', [KpiReconciliationController::class, 'index'])->name('kpi-reconciliation.index');
        Route::get('/rekonsiliasi-kpi/export', [KpiReconciliationController::class, 'export'])->name('kpi-reconciliation.export');
        Route::get('/rekonsiliasi-kpi/stats', [KpiReconciliationController::class, 'stats'])->name('kpi-reconciliation.stats');
        Route::get('/rekonsiliasi-kpi/detail/{user}', [KpiReconciliationController::class, 'detail'])->whereNumber('user')->name('kpi-reconciliation.detail');
        Route::post('/rekonsiliasi-kpi/finalize', [KpiReconciliationController::class, 'finalize'])->name('kpi-reconciliation.finalize');
        Route::post('/rekonsiliasi-kpi/reopen', [KpiReconciliationController::class, 'reopen'])->name('kpi-reconciliation.reopen');
    });
    Route::middleware('role:manager|korwil|kadiv|staff')
        ->prefix('laporan-harian')
        ->name('role-daily.')
        ->group(function () {
            Route::get('/', [RoleDailyReportController::class, 'form'])->name('form');
            Route::post('/', [RoleDailyReportController::class, 'save'])->name('save');
            Route::delete('/lampiran/{attachment}', [RoleDailyReportController::class, 'destroyAttachment'])->name('attachment.destroy');
        });

    Route::middleware('role:superadmin|owner|ketua|direktur_utama|direktur_bisnis|direktur_operasional|kadiv|staff|korwil|manager')
        ->prefix('laporan-harian')
        ->name('role-daily.')
        ->group(function () {
            Route::get('/lihat', [RoleDailyReportController::class, 'overview'])->name('overview');
            Route::get('/lampiran/{attachment}', [RoleDailyReportController::class, 'attachment'])->name('attachment');
        });

    Route::middleware('role:superadmin|ketua|direktur_utama|direktur_bisnis|direktur_operasional')->group(function () {
        Route::get('/period-working-days', [App\Http\Controllers\PeriodWorkingDayController::class, 'index'])->name('period-working-days.index');
        Route::post('/period-working-days/toggle', [App\Http\Controllers\PeriodWorkingDayController::class, 'toggle'])->name('period-working-days.toggle');
    });

    Route::middleware('role:superadmin|kadiv|ketua|direktur_utama|direktur_bisnis|direktur_operasional')->group(function () {
        Route::get('/komposisi-kpi', [App\Http\Controllers\KpiCompositionController::class, 'index'])->name('kpi-compositions.index');
        Route::post('/komposisi-kpi', [App\Http\Controllers\KpiCompositionController::class, 'save'])->name('kpi-compositions.save');
    });
    Route::get('/tugas-penilaian-bawahan', [App\Http\Controllers\TaskSupervisorController::class, 'index'])->name('tasks.supervisor');
    Route::post('/tugas-penilaian-bawahan', [App\Http\Controllers\TaskSupervisorController::class, 'store'])->name('tasks.supervisor.store');

    Route::post('/task-delegations', [App\Http\Controllers\TaskDelegationController::class, 'store'])->name('task-delegations.store');
    Route::delete('/task-delegations/{delegation}', [App\Http\Controllers\TaskDelegationController::class, 'destroy'])->name('task-delegations.destroy');
    Route::get('/tasks/weight-guidance', [App\Http\Controllers\TaskController::class, 'weightGuidance'])->name('tasks.weight-guidance');
    Route::post('/tasks/weight-plan', [App\Http\Controllers\TaskController::class, 'weightPlan'])->name('tasks.weight-plan');
    Route::get('/tasks/templates/search', [App\Http\Controllers\TaskController::class, 'searchTemplates'])->name('tasks.templates.search');
    Route::get('/tasks/templates/{task}', [App\Http\Controllers\TaskController::class, 'template'])
        ->whereNumber('task')->name('tasks.templates.show');
    Route::get('/tasks/create', [App\Http\Controllers\TaskController::class, 'create'])->name('tasks.create');
    Route::post('/tasks', [App\Http\Controllers\TaskController::class, 'store'])->name('tasks.store');
    Route::get('/tasks/{task}/assignees-weight-status', [App\Http\Controllers\TaskController::class, 'assigneesWeightStatus'])->name('tasks.assignees-weight-status');

    Route::get('/tasks/weight-reinput/{user}', [App\Http\Controllers\TaskWeightController::class, 'edit'])->name('tasks.weight-reinput');
    Route::put('/tasks/weight-reinput/{user}', [App\Http\Controllers\TaskWeightController::class, 'update'])->name('tasks.weight-reinput.update');

    Route::post('/task-assignees/{taskAssignee}/remove', [TaskAssigneeController::class, 'remove'])
        ->name('task-assignees.remove');

    Route::get('/tasks/self-record/create', [App\Http\Controllers\SelfRecordTaskController::class, 'create'])->name('tasks.self-record.create');
    Route::post('/tasks/self-record', [App\Http\Controllers\SelfRecordTaskController::class, 'store'])->name('tasks.self-record.store');
    Route::put('/tasks/self-record/{assignee}', [App\Http\Controllers\SelfRecordTaskController::class, 'update'])->name('tasks.self-record.update');
    Route::delete('/tasks/self-record/{assignee}', [App\Http\Controllers\SelfRecordTaskController::class, 'destroy'])->name('tasks.self-record.destroy');

    Route::get('/tasks/{task}/edit', [App\Http\Controllers\TaskDetailController::class, 'edit'])->name('tasks.edit');
    Route::get('/tasks/{task}', [App\Http\Controllers\TaskDetailController::class, 'show'])->name('tasks.show');
    Route::delete('/tasks/{task}', [App\Http\Controllers\TaskDetailController::class, 'destroy'])->name('tasks.destroy');
    Route::put('/tasks/{task}', [App\Http\Controllers\TaskDetailController::class, 'update'])->name('tasks.update');

    Route::get('/task-entries/{entry}/edit', [App\Http\Controllers\TaskEntryController::class, 'edit'])->name('task-entries.edit');
    Route::put('/task-entries/{entry}', [App\Http\Controllers\TaskEntryController::class, 'update'])->name('task-entries.update');

    Route::get('/task-check-queue', [App\Http\Controllers\TaskCheckQueueController::class, 'index'])->name('task-check-queue.index');
    Route::post('/task-check-queue/bulk-check', [App\Http\Controllers\TaskCheckQueueController::class, 'bulkCheck'])->name('task-check-queue.bulk-check');

    Route::get('/task-approve-queue', [App\Http\Controllers\TaskApproveQueueController::class, 'index'])->name('task-approve-queue.index');
    Route::post('/task-approve-queue/bulk-approve', [App\Http\Controllers\TaskApproveQueueController::class, 'bulkApprove'])->name('task-approve-queue.bulk-approve');

    Route::get('/task-entries/{entry}/override', [App\Http\Controllers\TaskEntryOverrideController::class, 'edit'])->name('task-entries.override.edit');
    Route::put('/task-entries/{entry}/override', [App\Http\Controllers\TaskEntryOverrideController::class, 'update'])->name('task-entries.override.update');

    Route::get('/tugas-saya', [App\Http\Controllers\MyTasksController::class, 'index'])->name('tasks.my-tasks');
    Route::get('/kpi-saya', [App\Http\Controllers\MyKpiController::class, 'index'])->name('tasks.my-kpi');
    Route::get('/kpi-tim', [App\Http\Controllers\TeamDrilldownController::class, 'index'])->name('tasks.team-drilldown');
    Route::get('/kpi-tim/export-tugas', App\Http\Controllers\TeamTaskExportController::class)
        ->middleware('role:superadmin|marketing|owner|ketua|direktur_utama|direktur_bisnis|direktur_operasional|kadiv|manager|korwil')
        ->name('tasks.team-drilldown.export');
    Route::get('/kpi-tim/{user}', [App\Http\Controllers\TeamMemberDetailController::class, 'index'])
        ->name('tasks.team-member-detail');
    Route::get('/tugas-diberikan', [App\Http\Controllers\AssignedTasksController::class, 'index'])->name('tasks.assigned');
    Route::get('/tugas-diberikan/pembuat/{creator}', [App\Http\Controllers\AssignedTasksController::class, 'creatorTasks'])->middleware('role:superadmin')->name('tasks.assigned.creator');
    Route::get('/task-attachments/{attachment}', [TaskAttachmentController::class, 'show'])
        ->name('task-attachments.show');

    Route::middleware('role:superadmin')->group(function () {
        Route::get('/superadmin/koreksi-data', [App\Http\Controllers\PanelKoreksiDataController::class, 'index'])->name('superadmin.koreksi-data.index');
        Route::post('/superadmin/koreksi-data/{id}/restore', [App\Http\Controllers\PanelKoreksiDataController::class, 'restore'])->name('superadmin.koreksi-data.restore');
        Route::resource('divisions', App\Http\Controllers\DivisionController::class)->except(['show']);
        Route::prefix('superadmin/absensi/photo-cleanup')
            ->name('superadmin.absensi.photo-cleanup.')
            ->group(function () {
                // Halaman utama: preview + riwayat
                Route::get('/', [PresensiPhotoCleanupController::class, 'index'])
                    ->name('index');

                // Eksekusi hapus
                Route::post('/execute', [PresensiPhotoCleanupController::class, 'execute'])
                    ->name('execute');

                // BARU — preview by range
                Route::get('/preview-range', [PresensiPhotoCleanupController::class, 'previewRange'])
                    ->name('preview-range');

                // BARU — eksekusi hapus by range
                Route::post('/execute-range', [PresensiPhotoCleanupController::class, 'executeRange'])
                    ->name('execute-range');
            });
        Route::prefix('superadmin/daily-report-fo/photo-cleanup')
            ->name('superadmin.daily-report-fo.photo-cleanup.')
            ->group(function () {
                // Halaman utama: preview + riwayat
                Route::get('/', [DailyReportFoPhotoCleanupController::class, 'index'])
                    ->name('index');

                // Eksekusi hapus
                Route::post('/execute', [DailyReportFoPhotoCleanupController::class, 'execute'])
                    ->name('execute');

                // BARU — preview by range
                Route::get('/preview-range', [DailyReportFoPhotoCleanupController::class, 'previewRange'])
                    ->name('preview-range');

                // BARU — eksekusi hapus by range
                Route::post('/execute-range', [DailyReportFoPhotoCleanupController::class, 'executeRange'])
                    ->name('execute-range');
            });
        Route::get('/superadmin/lampiran', [App\Http\Controllers\AttachmentCleanupController::class, 'index'])
            ->name('superadmin.lampiran.index');
        Route::post('/superadmin/lampiran/hapus', [App\Http\Controllers\AttachmentCleanupController::class, 'destroyRange'])
            ->name('superadmin.lampiran.destroy-range');
        Route::get('/superadmin/e-learning-lampiran', [\App\Http\Controllers\ELearning\AttachmentCleanupController::class, 'index'])
            ->name('superadmin.e-learning-lampiran.index');
        Route::post('/superadmin/e-learning-lampiran/purge', [\App\Http\Controllers\ELearning\AttachmentCleanupController::class, 'purge'])
            ->name('superadmin.e-learning-lampiran.purge');
    });
    /*
    |--------------------------------------------------------------------------
    | DAILY REPORT FO - FO AREA
    |--------------------------------------------------------------------------
    */
    Route::middleware('role:fo|superadmin')->group(function () {
        Route::prefix('daily-reports-fo')->name('daily-reports-fo.')->group(function () {

            // Dashboard & Shift Selection
            Route::get('/', [DailyReportFoController::class, 'index'])
                ->name('index');
            Route::post('/select-shift', [DailyReportFoController::class, 'selectShift'])
                ->name('select-shift');

            // Slot Management
            Route::get('/slot/{slot}', [DailyReportFoController::class, 'showSlot'])
                ->name('slot.show');
            Route::post('/slot/{slot}', [DailyReportFoController::class, 'storeSlot'])
                ->name('slot.store');
            Route::get('/slot/{slot}/edit', [DailyReportFoController::class, 'editSlot'])
                ->name('slot.edit');
            Route::put('/slot/{slot}', [DailyReportFoController::class, 'updateSlot'])
                ->name('slot.update');

            // History
            Route::get('/history', [DailyReportFoController::class, 'history'])
                ->name('history');
        });
    });

    /*
    |--------------------------------------------------------------------------
    | PROFILE (ALL ROLES)
    |--------------------------------------------------------------------------
    */
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');

    // Route::middleware('role:fo|manager|superadmin|hr|marketing')->group(function () {

    Route::middleware('role:fo|superadmin|manager')->group(function () {
        /*
        |--------------------------------------------------------------------------
        | CONTACT 90 – FO AREA
        |--------------------------------------------------------------------------
        */
        Route::prefix('contact90')->name('contact90.')->group(function () {
            Route::get('/', [Contact90Controller::class, 'index'])->name('index');
            Route::get('/create', [Contact90Controller::class, 'create'])->name('create');
            Route::post('/', [Contact90Controller::class, 'store'])->name('store');
            Route::get('/{contact90}/edit', [Contact90Controller::class, 'edit'])->name('edit');
            Route::put('/{contact90}', [Contact90Controller::class, 'update'])->name('update');
            Route::delete('/{contact90}', [Contact90Controller::class, 'destroy'])->name('destroy');
        });

        Route::prefix('daily-reports')->name('daily-reports.')->group(function () {
            // Dashboard & List Laporan
            Route::get('/', [DailyReportController::class, 'index'])->name('index');

            // Create Laporan
            Route::get('/create', [DailyReportController::class, 'create'])->name('create');
            Route::post('/', [DailyReportController::class, 'store'])->name('store');

            // Edit & Update Laporan
            Route::get('/{dailyReport}/edit', [DailyReportController::class, 'edit'])->name('edit');
            Route::put('/{dailyReport}', [DailyReportController::class, 'update'])->name('update');

            // Delete Laporan
            Route::delete('/{dailyReport}', [DailyReportController::class, 'destroy'])->name('destroy');
        });
    });
    Route::middleware('role:fo|superadmin|marketing')->group(function () {
        Route::get('/branches/search', [BranchController::class, 'search'])->name('branches.search');
        Route::resource('daily-contents', App\Http\Controllers\DailyContentController::class);
    });

    Route::post('/{reportId}/check', [ValidationController::class, 'check'])->name('check');

    Route::middleware('role:manager|superadmin|marketing|owner|ketua|direktur_utama|direktur_bisnis|direktur_operasional|kadiv|staff')->group(function () {
        // Tambahkan di routes/web.php, di dalam middleware auth

        // ============================================================
        // VALIDASI LAPORAN FO
        // Akses: manager (cabangnya), marketing (read-only), superadmin
        // ============================================================
        Route::prefix('validation')->name('validation.')->group(function () {

            // Dashboard validasi (manager + marketing + superadmin)
            Route::get('/', [ValidationController::class, 'index'])->name('index');

            Route::get('/export', [ValidationController::class, 'export'])
                ->name('export'); //sementara pakai index, nanti ganti ke method export di ValidationController

            // Detail laporan + form validasi
            Route::get('/{reportId}', [ValidationController::class, 'show'])->name('show');

            Route::post('/{reportId}/check', [ValidationController::class, 'check'])->name('check'); // BARU
            // Proses validasi (approve/reject) — manager + superadmin
            Route::post('/{reportId}/validate', [ValidationController::class, 'validate'])->name('validate');

            // Reset validasi ke pending — superadmin only
            Route::delete('/{reportId}/reset', [ValidationController::class, 'reset'])->name('reset');
        });
    });

    Route::middleware('role:manager|superadmin')->group(function () {

        Route::prefix('daily-reports-fo/manager')->name('daily-reports-fo.manager.')->group(function () {

            Route::get('/dashboard', [DailyReportFOController::class, 'managerDashboard'])
                ->name('dashboard');
            Route::get('/fo-list', [DailyReportFOController::class, 'managerFOList'])
                ->name('fo-list');
            Route::get('/fo/{userId}', [DailyReportFOController::class, 'managerFODetail'])
                ->name('fo-detail');
            Route::get('/reports', [DailyReportFOController::class, 'managerReports'])
                ->name('reports');
            Route::get('/reports/{reportId}', [DailyReportFOController::class, 'managerReportDetail'])
                ->name('report-detail');
            Route::get('/export', [DailyReportFOController::class, 'managerExport'])
                ->name('export');
        });
        /*
        |--------------------------------------------------------------------------
        | CONTACT 90 – MANAGER AREA
        |--------------------------------------------------------------------------
        */
        Route::prefix('contact90/manager')->name('contact90.manager.')->group(function () {
            Route::get('/dashboard', [Contact90Controller::class, 'managerDashboard'])->name('dashboard');
            Route::get('/fo-list', [Contact90Controller::class, 'managerFoList'])->name('folist');
            Route::get('/fo/{user}', [Contact90Controller::class, 'managerFoDetail'])->name('fodetail');
            Route::post('/validate/{contact90}', [Contact90Controller::class, 'validate'])->name('validate');
            Route::post('/validate-bulk', [Contact90Controller::class, 'validateBulk'])->name('validate.bulk');
        });

        Route::prefix('daily-reports/manager')->name('daily-reports.manager.')->group(function () {
            // Dashboard Manager
            Route::get('/dashboard', [DailyReportController::class, 'managerDashboard'])->name('dashboard');

            // List Laporan untuk Validasi
            Route::get('/reports', [DailyReportController::class, 'managerReportList'])->name('reports');

            // Validasi Laporan (Single)
            Route::post('/validate/{dailyReport}', [DailyReportController::class, 'validate'])->name('validate');
        });
    });

    Route::middleware('role:superadmin|marketing')->group(function () {
        Route::get('/ranking-fo/export', [RankingFoController::class, 'export']) //sementara pakai index, nanti ganti ke method export di RankingFoController
            ->name('ranking-fo.export');

        Route::get('/ranking-fo', [RankingFoController::class, 'index'])
            ->name('ranking-fo.index');

        Route::post('/ranking-fo/refresh', [RankingFoController::class, 'refresh'])
            ->name('ranking-fo.refresh');


        Route::prefix('daily-reports-fo/marketing')->name('daily-reports-fo.marketing.')->group(function () {

            Route::get('/dashboard', [DailyReportFOController::class, 'marketingDashboard'])
                ->name('dashboard');
            Route::get('/analytics', [DailyReportFOController::class, 'marketingAnalytics'])
                ->name('analytics');
            Route::get('/reports', [DailyReportFOController::class, 'marketingReports'])
                ->name('reports');
            Route::get('/reports/{reportId}', [DailyReportFOController::class, 'marketingReportDetail'])
                ->name('report-detail');
            Route::get('/export', [DailyReportFOController::class, 'marketingExport'])
                ->name('export');
        });

        // Route::prefix('master')->name('master.')->group(function () {
        //     // Kategori Laporan
        //     Route::get('/categories',                    [MasterDataController::class, 'categoriesIndex'])->name('categories.index');
        //     Route::post('/categories',                   [MasterDataController::class, 'categoriesStore'])->name('categories.store');
        //     Route::put('/categories/{category}',         [MasterDataController::class, 'categoriesUpdate'])->name('categories.update');
        //     Route::delete('/categories/{category}',      [MasterDataController::class, 'categoriesDestroy'])->name('categories.destroy');

        //     // Field Laporan
        //     Route::get('/fields',                        [MasterDataController::class, 'fieldsIndex'])->name('fields.index');
        //     Route::post('/fields',                       [MasterDataController::class, 'fieldsStore'])->name('fields.store');
        //     Route::put('/fields/{field}',                [MasterDataController::class, 'fieldsUpdate'])->name('fields.update');
        //     Route::delete('/fields/{field}',             [MasterDataController::class, 'fieldsDestroy'])->name('fields.destroy');

        //     // Tindakan Validasi
        //     Route::get('/validation-actions',            [MasterDataController::class, 'validationActionsIndex'])->name('validation-actions.index');
        //     Route::post('/validation-actions',           [MasterDataController::class, 'validationActionsStore'])->name('validation-actions.store');
        //     Route::put('/validation-actions/{action}',   [MasterDataController::class, 'validationActionsUpdate'])->name('validation-actions.update');
        //     Route::delete('/validation-actions/{action}', [MasterDataController::class, 'validationActionsDestroy'])->name('validation-actions.destroy');
        // });

        /*
            |--------------------------------------------------------------------------
            | DAILY CONTENTS
            |--------------------------------------------------------------------------
            */
        // Route::get('/branches/search', [BranchController::class, 'search'])->name('branches.search');
        // Route::resource('daily-contents', App\Http\Controllers\DailyContentController::class);
    });
    Route::middleware('role:superadmin|kadiv')->prefix('master')->name('master.')->group(function () {
        Route::get('/fields', [MasterDataController::class, 'fieldsIndex'])->name('fields.index');
        Route::post('/fields', [MasterDataController::class, 'fieldsStore'])->name('fields.store');
        Route::put('/fields/{field}', [MasterDataController::class, 'fieldsUpdate'])->name('fields.update');
        Route::delete('/fields/{field}', [MasterDataController::class, 'fieldsDestroy'])->name('fields.destroy');
        Route::post('/fields/{field}/archive', [MasterDataController::class, 'fieldsArchive'])->name('fields.archive');
        Route::post('/fields/{field}/restore', [MasterDataController::class, 'fieldsRestore'])->name('fields.restore');
    });

    Route::middleware('role:superadmin')->prefix('master')->name('master.')->group(function () {
        Route::get('/categories', [MasterDataController::class, 'categoriesIndex'])->name('categories.index');
        Route::post('/categories', [MasterDataController::class, 'categoriesStore'])->name('categories.store');
        Route::put('/categories/{category}', [MasterDataController::class, 'categoriesUpdate'])->name('categories.update');
        Route::delete('/categories/{category}', [MasterDataController::class, 'categoriesDestroy'])->name('categories.destroy');

        Route::get('/validation-actions', [MasterDataController::class, 'validationActionsIndex'])->name('validation-actions.index');
        Route::post('/validation-actions', [MasterDataController::class, 'validationActionsStore'])->name('validation-actions.store');
        Route::put('/validation-actions/{action}', [MasterDataController::class, 'validationActionsUpdate'])->name('validation-actions.update');
        Route::delete('/validation-actions/{action}', [MasterDataController::class, 'validationActionsDestroy'])->name('validation-actions.destroy');
    });

    Route::middleware('role:superadmin|kadiv')
        ->prefix('template-laporan')
        ->name('report-templates.')
        ->group(function () {
            Route::get('/', [ReportTemplateController::class, 'index'])->name('index');
            Route::post('/save', [ReportTemplateController::class, 'save'])->name('save');
            Route::post('/activate', [ReportTemplateController::class, 'activate'])->name('activate');
            Route::post('/copy', [ReportTemplateController::class, 'copy'])->name('copy');
            Route::post('/reopen', [ReportTemplateController::class, 'reopen'])->name('reopen');
        });

    Route::middleware('role:superadmin|kadiv|direktur_utama|direktur_bisnis|direktur_operasional')
        ->prefix('template-orang')
        ->name('user-templates.')
        ->group(function () {
            Route::get('/', [UserTemplateController::class, 'index'])->name('index');
            Route::post('/save', [UserTemplateController::class, 'save'])->name('save');
            Route::post('/fields', [UserTemplateController::class, 'storeField'])->name('fields.store');
            Route::post('/activate', [UserTemplateController::class, 'activate'])->name('activate');
            Route::post('/copy', [UserTemplateController::class, 'copy'])->name('copy');
            Route::post('/reopen', [UserTemplateController::class, 'reopen'])->name('reopen');
        });

    Route::middleware('role:superadmin|kadiv|direktur_utama|direktur_bisnis|direktur_operasional')
        ->prefix('target-orang')
        ->name('person-targets.')
        ->group(function () {
            Route::get('/', [PersonTargetController::class, 'index'])->name('index');
            Route::get('/template', [PersonTargetController::class, 'template'])->name('template');
            Route::post('/import', [PersonTargetController::class, 'import'])->name('import');
        });

    Route::middleware('role:superadmin|kadiv')
        ->prefix('target-kpi')
        ->name('report-targets.')
        ->group(function () {
            Route::get('/', [ReportTargetController::class, 'index'])->name('index');
            Route::get('/template', [ReportTargetController::class, 'template'])->name('template');
            Route::post('/import', [ReportTargetController::class, 'import'])->name('import');
        });

    Route::middleware('role:superadmin|hr')->group(function () {
        /*
        |--------------------------------------------------------------------------
        | MASTER DATA
        |--------------------------------------------------------------------------
        */
        Route::resource('branches', BranchController::class);
        Route::patch('branches/{branch}/activate', [BranchController::class, 'activate'])->name('branches.activate');
        Route::patch('branches/{branch}/deactivate', [BranchController::class, 'deactivate'])->name('branches.deactivate');

        Route::get('/branches/{branch}/users', [BranchUserController::class, 'create'])->name('branchesusers.create');
        Route::post('/branches/{branch}/users', [BranchUserController::class, 'store'])->name('branches.users.store');
        Route::patch('/branches/{branch}/users/{user}/toggle-manager', [BranchUserController::class, 'toggleManager'])->name('branches.users.toggle-manager');
        Route::delete('/branches/{branch}/users/{user}', [BranchUserController::class, 'destroy'])->name('branches.users.destroy');

        Route::resource('users', UserController::class);
        Route::patch('users/{user}/activate', [UserController::class, 'activate'])->name('users.activate');
        Route::patch('users/{user}/deactivate', [UserController::class, 'deactivate'])->name('users.deactivate');

        Route::post('/import/users', [App\Http\Controllers\UserImportController::class, 'import'])->name('users.import.import');
        Route::post('/branches/import', [App\Http\Controllers\BranchImportController::class, 'store'])->name('branches.import.store');

        Route::get('/foto-presensi', [FotoPresensiController::class, 'index'])
            ->name('foto-presensi.index');

        Route::get('/foto-closing', [FotoClosingController::class, 'index'])
            ->name('foto-closing.index');
        /*
        |--------------------------------------------------------------------------
        | PRESENSI
        |--------------------------------------------------------------------------
        */
        // ✅ SEMUA ROUTE SPESIFIK DULU SEBELUM RESOURCE
        Route::get('/presensi/template', [PresensiImportController::class, 'template'])
            ->name('presensi.template');

        Route::post('/presensi/export/all', [PresensiExportController::class, 'exportAll'])
            ->name('presensi.export.all');

        Route::get('/presensi/export/download/{token}', [PresensiExportController::class, 'download'])
            ->name('presensi.export.download');

        Route::post('/presensi/{userId}/export', [PresensiExportController::class, 'exportUser'])
            ->name('presensi.export.user');

        Route::post('/presensi/{user}/izin', [PresensiController::class, 'storeIzin'])
            ->name('presensi.izin');

        Route::post('/presensi/{user}/sakit', [PresensiController::class, 'storeSakit'])
            ->name('presensi.sakit');

        Route::post('/presensi-import', [PresensiImportController::class, 'store'])
            ->name('presensi.import');

        // ✅ RESOURCE PALING BAWAH
        Route::resource('presensi', PresensiController::class);
        // Route::post('/presensi/export/all', [PresensiExportController::class, 'exportAll'])
        //     ->name('presensi.export.all');

        // Route::get('/presensi/export/download/{token}', [PresensiExportController::class, 'download'])
        //     ->name('presensi.export.download');

        // // ----- Export Perorangan (dari halaman show) -----
        // Route::post('/presensi/{userId}/export', [PresensiExportController::class, 'exportUser'])
        //     ->name('presensi.export.user');

        // Route::get('/presensi/template', [PresensiImportController::class, 'template'])->name('presensi.template');
        // Route::post('/presensi/{user}/izin', [PresensiController::class, 'storeIzin'])->name('presensi.izin');
        // Route::post('/presensi/{user}/sakit', [PresensiController::class, 'storeSakit'])->name('presensi.sakit');
        // Route::post('/presensi-import', [PresensiImportController::class, 'store'])->name('presensi.import');
        // Route::resource('presensi', PresensiController::class);

        // ----- Export All (dari halaman index) -----
        // Route::post('/presensi/export/all', [PresensiExportController::class, 'exportAll'])
        //     ->name('presensi.export.all');

        // Route::get('/presensi/export/progress/{progressKey}', [PresensiExportController::class, 'progress'])
        //     ->name('presensi.export.progress');

        // Route::get('/presensi/export/download/{progressKey}', [PresensiExportController::class, 'download'])
        //     ->name('presensi.export.download');

        /*
        |--------------------------------------------------------------------------
        | PAYROLL
        |--------------------------------------------------------------------------
        */
        Route::get('/gaji-pokok', [PayrollController::class, 'index'])->name('gaji-pokok.index');
        // Route::get('/payroll/{branch}/show', [PayrollController::class, 'show'])->name('gaji.show');
        // Route tanpa parameter {id}
        Route::get('/gaji-pokok/template', [GajihPokokImportController::class, 'template'])->name('gaji-pokok.template');

        // Route::get('/gaji-pokok', [GajihPokokController::class, 'index'])->name('gaji-pokok.index');
        Route::get('/gaji-pokok/{branch}/create', [GajihPokokController::class, 'create'])->name('gaji-pokok.create');
        Route::post('/gaji-pokok/{branch}', [GajihPokokController::class, 'store'])->name('gaji-pokok.store');
        Route::get('/gaji-pokok/{branch}/detail', [GajihPokokController::class, 'detail'])->name('gaji-pokok.detail');
        Route::get('/gaji-pokok/{gajihPokok}', [GajihPokokController::class, 'show'])->name('gaji-pokok.show');
        Route::delete('/gaji-pokok/{gajiPokok}', [GajihPokokController::class, 'destroy'])->name('gaji-pokok.destroy');

        Route::post('/gaji-pokok-import', [GajihPokokImportController::class, 'store'])->name('gaji-pokok.import');
        // Route::get('/gaji-pokok/{gajihPokok}/export-pdf', [GajihPokokController::class, 'exportPdf'])
        //     ->name('gaji-pokok.export-pdf');


        /*
        |--------------------------------------------------------------------------
        | POTONGAN
        |--------------------------------------------------------------------------
        */
        Route::get('/potongan/{branch}/detail', [PotonganController::class, 'index'])->name('potongan.index');
        Route::get('/potongan/{branch}/create', [PotonganController::class, 'create'])->name('potongan.create');
        Route::post('/potongan/{branch}/create', [PotonganController::class, 'store'])->name('potongan.store');
        Route::delete('/potongan/{branch}/{potongan}', [PotonganController::class, 'destroy'])->name('potongan.destroy');
        // Route::delete('/potongan/{potongan}', [PotonganController::class, 'destroy'])->name('potongan.destroy');

        Route::post('/potongan-import', [PotonganImportController::class, 'store'])->name('potongan.import');
        Route::get('/potongan/template', [PotonganImportController::class, 'template'])->name('potongan.template');
    });

    /*
    |--------------------------------------------------------------------------
    | SIMPANAN KARYAWAN (Sisi Karyawan - Semua User Login)
    |--------------------------------------------------------------------------
    */
    Route::prefix('simpanan-saya')->name('simpanan-saya.')->group(function () {
        Route::get('/', [\App\Http\Controllers\Simpanan\SimpananEmployeeController::class, 'index'])->name('index');
        Route::post('/penarikan', [\App\Http\Controllers\Simpanan\SimpananEmployeeController::class, 'requestWithdrawal'])->name('withdraw');
        Route::get('/penarikan/{withdrawal}/pdf', [\App\Http\Controllers\Simpanan\SimpananEmployeeController::class, 'downloadPdf'])->name('pdf');
        Route::patch('/penarikan/{withdrawal}/cancel', [\App\Http\Controllers\Simpanan\SimpananEmployeeController::class, 'cancelWithdrawal'])->name('cancel');
    });

    /*
    |--------------------------------------------------------------------------
    | DATA KARYAWAN & SIMPANAN KARYAWAN (Sisi Admin / HR / Finance)
    |--------------------------------------------------------------------------
    */
    Route::middleware('role:superadmin|hr|finance')->prefix('karyawan')->name('karyawan.')->group(function () {
        Route::get('/', [\App\Http\Controllers\KaryawanController::class, 'index'])->name('index');
        Route::post('/', [\App\Http\Controllers\KaryawanController::class, 'store'])->name('store');
        Route::post('/sync-users', [\App\Http\Controllers\KaryawanController::class, 'syncFromUsers'])->name('sync-users');
        Route::get('/template', [\App\Http\Controllers\KaryawanController::class, 'downloadTemplate'])->name('template');
        Route::post('/import', [\App\Http\Controllers\KaryawanController::class, 'import'])->name('import');
        Route::put('/{karyawan}', [\App\Http\Controllers\KaryawanController::class, 'update'])->name('update');
        Route::post('/{karyawan}/resign', [\App\Http\Controllers\KaryawanController::class, 'resign'])->name('resign');
        Route::post('/{karyawan}/reactivate', [\App\Http\Controllers\KaryawanController::class, 'reactivate'])->name('reactivate');
    });

    Route::middleware('role:superadmin|hr|finance')->prefix('simpanan')->name('simpanan.')->group(function () {
        Route::get('/', [\App\Http\Controllers\Simpanan\SimpananAdminController::class, 'index'])->name('index');
        Route::post('/', [\App\Http\Controllers\Simpanan\SimpananAdminController::class, 'store'])->name('store');
        Route::post('/sync-karyawan', [\App\Http\Controllers\Simpanan\SimpananAdminController::class, 'syncFromKaryawan'])->name('sync-karyawan');
        Route::post('/setoran-massal', [\App\Http\Controllers\Simpanan\SimpananAdminController::class, 'storeBulkDeposit'])->name('bulk-deposit');
        Route::get('/setoran-massal/template', [\App\Http\Controllers\Simpanan\SimpananAdminController::class, 'downloadBulkDepositTemplate'])->name('bulk-deposit.template');
        Route::post('/setoran-massal/import', [\App\Http\Controllers\Simpanan\SimpananAdminController::class, 'importBulkDeposit'])->name('bulk-deposit.import');
        Route::get('/template', [\App\Http\Controllers\Simpanan\SimpananAdminController::class, 'downloadTemplate'])->name('template');
        Route::post('/import', [\App\Http\Controllers\Simpanan\SimpananAdminController::class, 'import'])->name('import');
        Route::get('/export', [\App\Http\Controllers\Simpanan\SimpananAdminController::class, 'export'])->name('export');

        // Ditutup sementara — aktifkan kembali jika Sync dari Payroll dibutuhkan
        // Route::get('/sync', [\App\Http\Controllers\Simpanan\SimpananSyncController::class, 'index'])->name('sync.index');
        // Route::post('/sync', [\App\Http\Controllers\Simpanan\SimpananSyncController::class, 'store'])->name('sync.store');

        Route::get('/arus-kas', [\App\Http\Controllers\Simpanan\SimpananAdminController::class, 'cashflow'])->name('cashflow');
        Route::put('/transaksi/{transaction}', [\App\Http\Controllers\Simpanan\SimpananAdminController::class, 'updateTransaction'])->name('transactions.update');
        Route::delete('/transaksi/{transaction}', [\App\Http\Controllers\Simpanan\SimpananAdminController::class, 'destroyTransaction'])->name('transactions.destroy');

        Route::get('/penarikan', [\App\Http\Controllers\Simpanan\SimpananWithdrawalController::class, 'index'])->name('withdrawals.index');
        Route::get('/penarikan/{withdrawal}/pdf', [\App\Http\Controllers\Simpanan\SimpananWithdrawalController::class, 'downloadPdf'])->name('withdrawals.pdf');
        Route::post('/penarikan/{withdrawal}/approve', [\App\Http\Controllers\Simpanan\SimpananWithdrawalController::class, 'approve'])->name('withdrawals.approve');
        Route::post('/penarikan/{withdrawal}/reject', [\App\Http\Controllers\Simpanan\SimpananWithdrawalController::class, 'reject'])->name('withdrawals.reject');

        Route::get('/settings', [\App\Http\Controllers\Simpanan\SimpananAdminController::class, 'settings'])->name('settings');
        Route::post('/settings', [\App\Http\Controllers\Simpanan\SimpananAdminController::class, 'updateSettings'])->name('settings.update');

        Route::get('/{account}', [\App\Http\Controllers\Simpanan\SimpananAdminController::class, 'show'])->name('show');
        Route::put('/{account}', [\App\Http\Controllers\Simpanan\SimpananAdminController::class, 'update'])->name('update');
        Route::post('/{account}/transaksi', [\App\Http\Controllers\Simpanan\SimpananAdminController::class, 'storeTransaction'])->name('transactions.store');
    });

    // });
});

require __DIR__ . '/auth.php';
