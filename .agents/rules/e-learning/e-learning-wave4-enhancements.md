---
trigger: always_on
description: Phased implementation rules for E-Learning Wave 4 operational enhancements (Learner Urgent Highlight & Attempt Review, Supervisor Batch Detail & Answer Inspection, and 5-Path Monthly CSV Exports).
---

# E-LEARNING WAVE 4 ENHANCEMENTS (`sistem-sdm-intira`)

## 0. EXECUTION & SAFETY PROTOCOL

1. **Strict Single-Phase Execution:** Execute **ONLY ONE sub-phase per prompt** (`Phase 6A` -> `Phase 6B` -> `Phase 6C`). Do not jump ahead.
2. **Zero Database Migrations Needed:** Use the existing 11 isolated `e_learning_*` tables (`e_learning_modules`, `e_learning_courses`, `e_learning_course_divisions`, `e_learning_course_items`, `e_learning_assessments`, `e_learning_questions`, `e_learning_question_options`, `e_learning_assignments`, `e_learning_attempts`, `e_learning_attempt_answers`, `e_learning_watch_logs`). Do NOT alter core tables (`users`, `branches`, `branch_users`, `divisions`).
3. **Route Ordering:** Register all new sub-routes BEFORE `Route::resource('e-learning-karyawan', ...)` inside `routes/web.php` (or `routes/e_learning.php`) under `middleware(['auth'])`.
4. **UI Isolation & Assets:** Keep all styles scoped under `.elearning-ui`, reuse `el-confirm`, `el-toast`, and `[data-el-select2]`, and compile assets via `npm.cmd run build`.
5. **Mandatory Verification Gate:** Every phase must pass `npm.cmd run build`, `php artisan test --filter=ELearning`, and `php artisan test` before finishing, ending with at most 3 manual browser checkpoints.

---

## PHASE 6A — Learner Urgent Highlight Grid (`Belajar Saya`), Overdue Fix, & Learner Attempt Review

### 1. Fix `Belajar Saya` (`/e-learning-karyawan/learn`) Layout & Overdue Bug

- **Fix `Terlambat` Label Bug:** Exclude `status === 'passed'` from any `Terlambat` pill/badge on `learn/index.blade.php`. Render only one clear primary status badge per card (`Lulus`, `Sedang Berjalan`, `Remedial`, `Menunggu Koreksi`, `Terlambat`, or `Kuota Habis`).
- **3-Zone Responsive Hierarchy (`xl:grid-cols-4` Desktop + Thumb-Zone Mobile):**
    - **Zone 1 — Sorotan Tugas Aktif & Terbaru (`col-span-full`):** Group actionable assignments (`in_progress`, `remedial`, `assigned`, `pre_test_pending`, `post_test_pending`) that have NOT passed and are not locked out, sorted by active progress / newest assignment / nearest branch-timezone `due_date` first. Render as prominent full-width cards on desktop with progress bar, human-readable branch-timezone countdown cue (e.g., `"Berakhir hari ini pukul 23:59 WITA"` or `"Sisa 2 hari lagi"`), and full-width bottom action buttons (`w-full min-h-[44px]`) on mobile.
    - **Zone 2 — Menunggu Koreksi (`Under Review`):** Group assignments with `status === 'waiting_essay_review'` clearly labeled **`Menunggu Koreksi (Under Review)`** showing temporary MCQ score and submission date.
    - **Zone 3 — Arsip Selesai (`Lulus`) & Berakhir:** Render `passed` and expired/exhausted assignments in a compact **4-column desktop grid** (`grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4`).
- **Mobile Sticky Thumb-Zone Bar (`fixed bottom-0 md:hidden`):** When the learner has at least one active in-progress/remedial assignment, render a sleek sticky bottom quick-action bar with the active task title and a primary **`Lanjutkan`** button.

### 2. Explicit `Under Review` & Learner Attempt Review (`/e-learning-karyawan/learn/attempts/{attempt}/review`)

- Display **`Menunggu Koreksi (Under Review)`** badges consistently on `learn/index.blade.php`, `assessments/result.blade.php`, and `certificates/index.blade.php`.
- Add a **`Lihat Jawaban Saya`** link on each submitted attempt in `assessments/result.blade.php` and `certificates/index.blade.php` pointing to `LearningSpaceController::reviewAttempt(ELearningAttempt $attempt)` (strictly authorized to `$attempt->assignment->user_id === Auth::id()`).
- **Anti-Answer-Leak Security Rule:**
    - Display the questions in the attempt's recorded order, the learner's chosen MCQ option, essay text, uploaded file link, earned points, and `grader_note` (once graded).
    - While `$assignment->status` is `'remedial'`, `'in_progress'`, or `'waiting_essay_review'` (i.e., learner still has remaining attempts and has not passed), **NEVER expose `is_correct` flags of unselected MCQ options**. Only show which option was the correct answer key after `$assignment->status === 'passed'` or `$assignment->status === 'failed'` (quota exhausted).

### 3. Phase 6A Verification

- Add feature tests in `tests/Feature/ELearning/Phase6ALearnerReviewAndLayoutTest.php` verifying:
    - `passed` assignments never display `Terlambat` on `/learn`.
    - Active tasks render in the highlight section and `Under Review` status appears for `waiting_essay_review`.
    - Learner can view their own submitted answers on `/learn/attempts/{attempt}/review`, cannot view another user's attempt (403), and correct MCQ answer keys remain hidden while `status === 'remedial'` but become visible after `passed` or `failed`.

---

## PHASE 6B — Supervisor Assignment Batch Detail & Attempt Answer Inspection

### 1. Supervisor Assignment Batch Detail (`/e-learning-karyawan/assignments/{assignment}`)

- Make assignment rows/cards on `/e-learning-karyawan/assignments` clickable into `AssignmentController::show(ELearningAssignment $assignment)` (scoped via `ELearningPermissionService` so supervisors only inspect batches within their RBAC hierarchy).
- Display batch metadata (Module/Course title, version `vN`, assigner snapshot, branch-aware `due_date`), 6 status KPI pills (`Total Peserta`, `Belum Mulai`, `Sedang Belajar`, `Under Review`, `Lulus`, `Gagal`), and a paginated/filterable participant table with quick actions:
    - **`Lihat Jawaban`** (links to latest attempt inspection)
    - **`Koreksi Esai`** (when `waiting_essay_review`)
    - **`+ Tambah Percobaan`** (individual & bulk, defaulting to `+1`)
    - **`+ Tambah Peserta Susulan`** (for published Courses)
    - **`Batalkan`** (for unstarted assignments)

### 2. Supervisor Attempt Answer Inspection (`/e-learning-karyawan/monitoring/attempts/{attempt}`)

- Add `MonitoringReportController::inspectAttempt(ELearningAttempt $attempt)` accessible from both Assignment Batch Detail and Employee Learning Profile (`/monitoring/employees/{user}`), authorized via `ELearningPermissionService::canViewLearnerProfile()`.
- **Top Context Summary Bar:** Display learner identity, attempt number (`Percobaan #N`), **Material Watch / Reading Log summary** (total watched duration & completed sessions from `e_learning_watch_logs`), and **Assessment Duration** (`started_at` to `submitted_at`).
- **Full Question-by-Question Answer Breakdown:** Render each question in order, showing the employee's selected MCQ option alongside the true answer key (`is_correct`), full `essay_answer` text + `earned_points` + `grader_note`, and secure download/preview link for uploaded files (`file_path`).

### 3. Phase 6B Verification

- Add feature tests in `tests/Feature/ELearning/Phase6BSupervisorInspectionTest.php` verifying RBAC access (Korwil can inspect subordinate FO attempts, blocked from other Korwils' branches; AM can inspect branch FO attempts; HO roles can inspect globally) and full answer/watch-log rendering.

---

## PHASE 6C — 5-Path Contextual CSV Exports (`UTF-8 BOM`) with Monthly Period Filter (`YYYY-MM`)

### 1. CSV Streaming Standards (Scalable for 300+ FOs)

- Create `app/services/ELearning/ELearningCsvExportService.php` using `response()->streamDownload()` + `fputcsv()` with leading UTF-8 BOM (`"\xEF\xBB\xBF"`) so Indonesian headers and values open cleanly in Excel without high memory usage.
- Support optional monthly period filter `periode` (`YYYY-MM`, validated via regex `/^\d{4}-(0[1-9]|1[0-2])$/`). When `periode` is provided, filter records whose `assigned_at` or `completed_at` falls within that calendar month; when empty, export all periods.

### 2. Five Contextual CSV Export Endpoints (All RBAC-Scoped)

1. **Path 1 — Export CSV per Event Besar (`GET /e-learning-karyawan/courses/{course}/export-csv`):**
    - Placed on `courses/show.blade.php` with a month picker (`periode`). Columns: `Nama Karyawan, Role, Cabang, Pemberi Tugas, Periode Tugas, Tanggal Selesai, [Dynamic Division Score Columns...], Nilai Akhir Event, Status, Kode Sertifikat`.
2. **Path 2 — Export CSV per Modul (`GET /e-learning-karyawan/modules/{module}/export-csv`):**
    - Placed on `modules/show.blade.php` with a month picker (`periode`). Columns: `Nama Karyawan, Role, Cabang, Konteks (Satuan / Nama Event), Penugasan Ke, Versi Modul, Pemberi Tugas, Tanggal Tugas, Tenggat, Tanggal Lulus, Skor Pre-Test, Skor PG, Skor Esai, Nilai Akhir, Jumlah Percobaan, Status`.
3. **Path 3 — Export CSV Individual (`By User`, `GET /e-learning-karyawan/monitoring/employees/{user}/export-csv`):**
    - Placed on `monitoring/profile.blade.php` with a month picker (`periode`). Chronological report of all Events and standalone modules for that employee.
4. **Path 4 — Export CSV Ringkasan Karyawan (`All Users` / Filtered, `GET /e-learning-karyawan/monitoring/export-csv?mode=summary`):**
    - Placed on `monitoring/index.blade.php` respecting active `periode` (`YYYY-MM`), `role`, `branch_id`, `division_id`, and `status` filters. `1 row = 1 employee` (`Nama, Role, Cabang, Total Tugas, Lulus, Sedang Berjalan, Under Review, Terlambat, Gagal, Rata-rata Nilai`).
5. **Path 5 — Export CSV Rincian Penugasan (`By Role / Branch / Division / Status / Period`, `GET /e-learning-karyawan/monitoring/export-csv?mode=detailed`):**
    - Placed on `monitoring/index.blade.php` respecting active `periode` (`YYYY-MM`), `role`, `branch_id`, `division_id`, and `status` filters. `1 row = 1 assignment` across all matching employees within the viewer's RBAC scope.

### 3. Phase 6C Verification

- Add feature tests in `tests/Feature/ELearning/Phase6CCsvExportTest.php` verifying `text/csv` content-type, UTF-8 BOM presence, monthly `periode=YYYY-MM` filtering, and RBAC boundary enforcement across all 5 CSV export routes.
