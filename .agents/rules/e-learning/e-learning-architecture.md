---
trigger: always_on
description: Phased execution blueprint, 11-table database schema, explicit 14-role RBAC hierarchy, anti-skip playback & watch-log rules, assessment workflow, automated testing gates, and minimal manual verification checklists for the E-Learning module in sistem-sdm-intira (Laravel 12).
---

# E-Learning Module Technical Architecture & Phased Implementation (`sistem-sdm-intira`)

## 0. Mandatory Phased Execution Protocol (CRITICAL FOR ANTIGRAVITY)

* **ONE PHASE AT A TIME:** NEVER build multiple phases or sub-phases in a single turn. Execute ONLY the exact phase/sub-phase requested by the user (`Phase 1`, `Phase 2`, `Phase 3`, `Phase 4A`, `Phase 4B`, `Phase 4C`, or `Phase 5`).
* **MANDATORY AUTOMATED TEST GATE:** Every phase MUST include dedicated Laravel Feature/Unit tests (`tests/Feature/ELearning/PhaseXTest.php`). Before concluding any phase, run BOTH:
  1. `php artisan test --filter=ELearning`
  2. Full regression test suite (`php artisan test`) using the isolated test database configured in `phpunit.xml` (`DB_DATABASE` testing / `:memory:` — NEVER run `RefreshDatabase` against the primary development database).
  Fix ALL failures before concluding the phase.
* **END-OF-PHASE REPORT FORMAT:** At the end of every phase, output ONLY:
  1. Summary of files created/updated.
  2. Automated test pass confirmation (`php artisan test` summary).
  3. **Ultra-Short Manual Check (2–3 bullet points, < 2 minutes)** so the user can visually verify the phase in the browser without tedious manual data entry.
  4. Ask confirmation before proceeding to the next phase.

## 1. Core Architectural Guardrails (Zero Breaking Changes)

* **Strict Core Isolation:** NEVER modify existing core tables (`users`, `branches`, `branch_users`, `divisions`, `roles`, `permissions`, `presensis`, `gajih_pokoks`, `potongans`, `tasks`). Build all E-Learning entities on isolated modular tables.
* **Safe User Deletion Compatibility:** Existing `users` table does NOT use `SoftDeletes` and `UserController::destroy` performs hard deletes. Therefore, `e_learning_assignments.user_id` MUST be `nullable` with `nullOnDelete()` accompanied by snapshot columns (`participant_name_snapshot`, `participant_role_snapshot`, `participant_branch_snapshot`). Hard-deleting a user in `UserController` will NEVER throw an unhandled `QueryException`, while historical learning records and certificates remain intact for audit.
* **Route Ordering & Scaffolding Preservation:**
  * Keep `Route::resource('e-learning-karyawan', ELearningKaryawanController::class)` intact in `routes/web.php` inside the `auth` middleware group as the primary entry point (`e-learning-karyawan.index`).
  * **CRITICAL:** Register ALL custom E-Learning sub-routes (`/e-learning-karyawan/modules/...`, `/e-learning-karyawan/courses/...`, `/e-learning-karyawan/assignments/...`, `/e-learning-karyawan/monitoring/...`, `/e-learning-karyawan/certificates/...`) **BEFORE** `Route::resource('e-learning-karyawan', ...)` so they are never swallowed by the `{e_learning_karyawan}` `show` wildcard.
  * Every route referenced in `sidebar.blade.php` MUST exist from Phase 1 (pointing either to its active controller or a temporary `on-working-page` placeholder route) so existing pages never throw `RouteNotFoundException`.
* **Visual Theme Scoping:** Every E-Learning Blade view MUST activate `$visualTheme = 'elearning'` and `$pageClass = 'elearning-ui'` on `<x-app-layout>` so modern mobile-first styles never leak into existing operational pages.
* **Audit-Safe Deletion & Clone-on-Edit Immutability:** Never hard-delete modules, courses, questions, or historical assignments. Use `is_active = false` and `restrictOnDelete` / `nullOnDelete` on historical foreign keys. Any edit to a module or question that already has historical assignments, published courses, or submitted answers MUST perform a **Clone-on-Edit** (soft-deactivate the old row with `is_active = false`, keep old private files intact, and insert a new active row with incremented version) so historical learners and in-flight cohorts remain unaffected.
* **`is_active` Semantics (Hidden, Not Blocked):** `is_active = false` on a module, assessment, or question means ONLY that the row is hidden from the catalog, from new assignments, from Event module selection, and from new attempts. It NEVER blocks access to content, assessments, or answered questions for assignments and attempts that already exist. Learner-facing viewers and historical profile/certificate views MUST resolve content through the assignment (not through an `is_active` filter), and deactivating a module does NOT deactivate its assessments or questions.
* **Clone Rule Scope:** Module-level and question-level Clone-on-Edit are independent rules, each applying to its own entity. A module clone duplicates its active assessments, questions, and options into the new module row. A question clone (only when the question already has `e_learning_attempt_answers`) duplicates that question and its options inside the same assessment and deactivates the old question. Editing a question that has no answers is always in-place, even if its module has assignments. Assessment settings (`passing_grade`, `max_attempts`, `time_limit_minutes`, `shuffle_*`) are edited in place and apply to future attempts only; stored scores of past attempts are never recalculated.
* **Private Storage & MIME Validation:** Store uploaded PDF modules (`<= 15 MB`) and learner answer files (`<= 5 MB`) on a private/protected disk (`storage/app/private/e-learning/...`) with strict server-side MIME validation, served through authorized controller endpoints. **File Reference Safety:** A cloned module row reuses its source `file_path` unless a new file is uploaded, so a private file MUST NEVER be deleted (by replacement or by storage cleanup) while any `is_active = true` module references it, or while any assignment in a non-final status (`assigned`, `pre_test_pending`, `in_progress`, `post_test_pending`, `waiting_essay_review`, `remedial`, `failed`) belongs to a module that references it. Only files that fail both checks are purge-eligible.
* **Timezone Resolution:** Assignment `due_date` evaluations MUST resolve dynamically using `branches.timezone` from `assigned_branch_id`. When assigning to multi-branch users (`manager`/`korwil`), require an explicit target branch selection; for single-branch `fo`, resolve deterministically via `$user->branches()->orderBy('branches.id')->first()`; for Head Office users without branches, fall back to `'Asia/Makassar'`.

## 2. Role-Based Access Control (RBAC) & Anti-Rolling Ownership

### 2.1 Hybrid HR Detection & Anti-Rolling Ownership
* **HR Detection Helper:** Treat a user as HR if `$user->hasRole('hr')` OR (`$user->hasAnyRole(['kadiv', 'staff'])` AND `$user->division?->code === 'hr'`).
* **Anti-Rolling Ownership:** Bind content ownership to `owner_role` + `owner_division_id` alongside `created_by` (`users.id`). When a `kadiv` or `korwil` is rotated (*rolling*), the incoming successor with the same role and division automatically inherits management, grading, attempt-reset, and reporting access.

### 2.2 Explicit 14-Role Access Matrix
All 14 roles from `RolesAndPermissionsSeeder` (`fo`, `manager`, `finance`, `hr`, `marketing`, `superadmin`) and `NewRolesSeeder` (`owner`, `ketua`, `direktur_utama`, `direktur_bisnis`, `direktur_operasional`, `kadiv`, `staff`, `korwil`) are mapped explicitly:

| Exact Role(s) | Content & Question Bank | Course / Event Management | Assignment, Grading & Attempt Reset | Monitoring & Profile History | Learner Portal |
| :--- | :--- | :--- | :--- | :--- | :--- |
| `superadmin` | Full CRUD + Excel/PDF Export & Import across all divisions + Storage Cleanup | Create Event (locks 1 `target_role`), mention divisions, publish & auto-distribute | Assign to any role/branch/user; grade essays/files; **Reset Attempt** on any `failed` assignment | Global access (filter by Division, Korwil, Branch, Role, Status) + Internal Cert Verify + Export | Yes (if assigned) |
| `hr` (or `kadiv`/`staff` with `division.code === 'hr'`) | Full CRUD + Excel/PDF Export & Import across all divisions | Create Event (locks 1 `target_role`), mention divisions, publish & auto-distribute | Assign to any role/branch/user; grade essays/files; **Reset Attempt** on any `failed` assignment | Global access (filter by Division, Korwil, Branch, Role, Status) + Internal Cert Verify + Export | Yes (if assigned) |
| `direktur_utama`, `direktur_bisnis`, `direktur_operasional`, `ketua`, `owner` | View global catalog + create strategic modules | View & monitor all Events | Assign to `kadiv` (and cross-level); grade essays/files; **Reset Attempt** on own/supervised assignments | Global access + Internal Cert Verify + Export | Yes (if assigned) |
| `kadiv` (non-HR divisions) | Full CRUD + Export/Import for own `owner_division_id`; view `is_public_library` modules | Tick/select own division's modules inside invited Events before `module_selection_deadline` | Assign to `staff` in own `division_id`, plus `korwil`, `manager`, and `fo`; grade & **Reset Attempt** for own/division assignments | Global read/monitor across all divisions & field staff + Internal Cert Verify + Export | Yes (if assigned) |
| `korwil` | Read-only catalog of `is_public_library = true` modules (**hide `is_correct` & answer keys**) | View Events relevant to field roles | Locked to active `manager` (AM) & `fo` in Korwil's `branches()` (`is_active = true`); grade & **Reset Attempt** for own assignments | Monitor & view profiles of `manager` & `fo` in own branches + Internal Cert Verify + Export | Yes (if assigned) |
| `manager` (Area Manager) | None | None | None | **Read-only** list & detailed learning history of `fo` in `managedBranches()` + Export | Yes (`Belajar Saya`, `Riwayat & Sertifikat`) |
| `staff`, `finance`, `marketing` | None | None | None | **Read-only** list & detailed learning history of all field roles (`fo`, `manager`, `korwil`) across all divisions | Yes (tasks assigned by `kadiv`/HR) |
| `fo` | None | None | None | Personal history only | Yes (`Belajar Saya`, `Riwayat & Sertifikat`) |

### 2.3 Subordinate Query Rules
* **`korwil` Assignment Scope:** Query `User::where('is_active', true)->role(['fo', 'manager'])->whereHas('branchAssignments', fn($q) => $q->whereIn('branch_id', $korwilBranchIds)->where('is_active', true))`.
* **`manager` (AM) Monitoring Scope:** Resolve `$branchIds = $am->managedBranches()->pluck('branches.id')` (fallback to `$am->branches()->pluck('branches.id')`), then filter active users with role `fo` in those branches.

## 3. Modular Database Schema (11 Isolated Tables)

1. **`e_learning_modules`**:
   * `id`, `title`, `slug` (unique), `description` (nullable), `division_id` (nullable FK -> `divisions.id`, `nullOnDelete` — display/category division), `content_type` (enum: `youtube, pdf, canva, zoom, assessment_only`), `content_url` (nullable), `file_path` (nullable), `zoom_passcode` (nullable, plain string session attendance code), `min_duration_seconds` (uint, default 30), `youtube_duration_seconds` (uint, nullable), `is_public_library` (bool, default false), `version` (uint, default 1), `owner_role` (string), `owner_division_id` (nullable FK -> `divisions.id`, `nullOnDelete` — ownership binding), `created_by` (nullable FK -> `users.id`, `nullOnDelete`), `is_active` (bool, default true), `timestamps`.
   * *Clone-on-Edit rule:* If `e_learning_modules` row has NO existing `e_learning_assignments` and NO `e_learning_course_items` in a `published` course, allow in-place update. Otherwise, clone into a new row (`version = old.version + 1`, `is_active = true`, duplicate active assessments/questions) and set `old.is_active = false` while leaving `old.file_path` untouched on private disk.
   * *Clone details:* (1) the clone's `slug` MUST be regenerated as `{base-slug}-v{version}` (append `-2`, `-3`, ... if still taken) so the `slug` unique index never collides; (2) the clone reuses `old.file_path` unless a new file is uploaded (see *File Reference Safety*); (3) any `e_learning_course_items` rows of **draft** (non-published) courses that referenced the old module are re-pointed to the new clone, while course items of `published` courses keep pointing to the old row so in-flight Event cohorts stay unaffected.

2. **`e_learning_courses`**:
   * `id`, `title`, `description` (nullable), `start_date` (date, nullable), `end_date` (date, nullable), `target_role` (string — locks 1 target role per Event), `module_selection_deadline` (timestamp, nullable), `status` (enum: `draft, published, archived`, default `draft`), `owner_role` (string), `owner_division_id` (nullable FK -> `divisions.id`, `nullOnDelete`), `created_by` (nullable FK -> `users.id`, `nullOnDelete`), `is_active` (bool, default true), `timestamps`.
   * *Behavior on deadline/publish:* Divisions that have not ticked any modules by `module_selection_deadline` are highlighted as pending on HR's Event screen; HR may still publish with completed divisions or extend the deadline.

3. **`e_learning_course_divisions`**:
   * `id`, `course_id` (FK -> `e_learning_courses.id`, `cascadeOnDelete`), `division_id` (FK -> `divisions.id`, `cascadeOnDelete`), `is_completed` (bool, default false), `completed_by_user_id` (nullable FK -> `users.id`, `nullOnDelete`), `completed_at` (timestamp, nullable), `timestamps`.
   * *Unique constraint:* `['course_id', 'division_id']`.

4. **`e_learning_course_items`**:
   * `id`, `course_id` (FK -> `e_learning_courses.id`, `cascadeOnDelete`), `module_id` (FK -> `e_learning_modules.id`, `restrictOnDelete`), `locked_module_version` (uint, nullable — populated automatically with `module.version` when Event is published — informational/display snapshot only, shown on the Event detail and certificate; immutability of in-flight content is guaranteed by Clone-on-Edit, which never mutates the module row referenced by `module_id` in a published course), `division_id` (nullable FK -> `divisions.id`, `nullOnDelete`), `sort_order` (uint, default 1), `is_mandatory` (bool, default true), `timestamps`.
   * *Unique constraint:* `['course_id', 'module_id']`.

5. **`e_learning_assessments`**:
   * `id`, `module_id` (FK -> `e_learning_modules.id`, `cascadeOnDelete`), `type` (enum: `pre_test, post_test`), `passing_grade` (tinyInt, nullable, default 80 — `null` for `pre_test` since `pre_test` is baseline-only with 1 attempt), `max_attempts` (tinyInt, default 3 — `0` means unlimited attempts; forced to `1` for `pre_test`), `time_limit_minutes` (smallInt, nullable), `shuffle_questions` (bool, default true), `shuffle_options` (bool, default true), `is_active` (bool, default true), `timestamps`.
   * *Unique constraint:* `['module_id', 'type']`.

6. **`e_learning_questions`**:
   * `id`, `assessment_id` (FK -> `e_learning_assessments.id`, `cascadeOnDelete`), `question_type` (enum: `multiple_choice, essay, file_upload`), `question_text` (text), `points` (smallInt, default 10), `grading_guide` (text, nullable), `sort_order` (uint, default 1), `is_active` (bool, default true — used for clone-on-edit preservation), `timestamps`.
   * *MCQ invariant:* Every `multiple_choice` question MUST have **exactly 1** option with `is_correct = true`.

7. **`e_learning_question_options`**:
   * `id`, `question_id` (FK -> `e_learning_questions.id`, `cascadeOnDelete`), `option_text` (text), `is_correct` (bool, default false — NEVER serialize to learner JSON/Blade), `timestamps`.

8. **`e_learning_assignments`**:
   * `id`, `user_id` (nullable FK -> `users.id`, `nullOnDelete` — safe against hard user deletion), `participant_name_snapshot` (string), `participant_role_snapshot` (string), `participant_branch_snapshot` (string, nullable), `parent_assignment_id` (nullable FK -> `e_learning_assignments.id`, `cascadeOnDelete` — links child module assignments to their parent Course assignment), `parent_assignment_key` (ubigint, default 0 — stores `parent_assignment_id ?? 0` so composite `UNIQUE` indexes enforce uniqueness cleanly without `NULL` bypasses), `assignable_type` (string), `assignable_id` (ubigint), `assignment_sequence` (smallInt, default 1 — calculated atomically inside `DB::transaction()` with `lockForUpdate()` within the same `(user_id, parent_assignment_key, assignable_type, assignable_id)` context; because `lockForUpdate()` locks nothing for the very first assignment, the composite `UNIQUE` index is the final guard and the service MUST catch the duplicate-key `QueryException` and retry the calculation, max 3 attempts), `module_version` (uint, default 1), `assigned_by_user_id` (nullable FK -> `users.id`, `nullOnDelete`), `assigned_by_role` (string), `assigned_branch_id` (nullable FK -> `branches.id`, `nullOnDelete`), `assigned_at` (timestamp), `due_date` (timestamp, nullable), `completed_at` (timestamp, nullable), `status` (enum: `assigned, pre_test_pending, in_progress, post_test_pending, waiting_essay_review, remedial, passed, failed` — overdue is computed dynamically via `$assignment->is_overdue` accessor to keep a single source of truth without cron jobs), `watched_seconds` (uint, default 0), `max_watched_seconds` (uint, default 0 — furthest legitimate YouTube timestamp reached), `material_opened_at` (timestamp, nullable), `pre_test_score` (decimal(5,2), nullable), `pg_score` (decimal(5,2), nullable), `essay_score` (decimal(5,2), nullable), `final_score` (decimal(5,2), nullable), `attempt_count` (tinyInt, default 0), `reset_count` (tinyInt, default 0), `last_reset_by_user_id` (nullable FK -> `users.id`, `nullOnDelete`), `last_reset_at` (timestamp, nullable), `certificate_code` (string, unique, nullable), `timestamps`.
   * *Unique constraint:* `['user_id', 'parent_assignment_key', 'assignable_type', 'assignable_id', 'assignment_sequence']`.

9. **`e_learning_attempts`**:
   * `id`, `assignment_id` (FK -> `e_learning_assignments.id`, `cascadeOnDelete`), `assessment_id` (FK -> `e_learning_assessments.id`, `restrictOnDelete` — preserves audit trail), `attempt_number` (tinyInt), `started_at` (timestamp), `submitted_at` (timestamp, nullable), `pg_score` (decimal(5,2), nullable), `essay_score` (decimal(5,2), nullable), `total_score` (decimal(5,2), nullable), `status` (enum: `in_progress, waiting_review, completed, passed, failed` — `completed` is used for `pre_test` submissions), `graded_by_user_id` (nullable FK -> `users.id`, `nullOnDelete`), `graded_at` (timestamp, nullable), `timestamps`.

10. **`e_learning_attempt_answers`**:
    * `id`, `attempt_id` (FK -> `e_learning_attempts.id`, `cascadeOnDelete`), `question_id` (FK -> `e_learning_questions.id`, `restrictOnDelete` — prevents deleting questions that have historical answers), `selected_option_id` (nullable FK -> `e_learning_question_options.id`, `nullOnDelete`), `essay_answer` (text, nullable), `file_path` (string, nullable — max `5 MB` for `file_upload`), `earned_points` (decimal(5,2), nullable), `grader_note` (text, nullable), `timestamps`.

11. **`e_learning_watch_logs`**:
    * `id`, `assignment_id` (FK -> `e_learning_assignments.id`, `cascadeOnDelete`), `started_at` (timestamp), `ended_at` (timestamp, nullable), `duration_seconds` (uint, default 0), `is_completed_session` (bool, default false), `timestamps`.
    * *Purpose & Replay Count:* Appends chronological playback sessions for supervisors' read-only employee learning profile without overwriting prior sessions; a session = one player initialization that sends at least one valid heartbeat; sessions are never merged or overwritten. `replay_count` is derived dynamically as the number of sessions whose `started_at` is later than the `ended_at` of the FIRST session with `is_completed_session = true` (page refreshes or reconnects before the first completion never count as replays); it is `0` when no completed session exists.

## 4. State Machine & Domain Rules

* **8-State Assignment Lifecycle + Computed Overdue:** `assigned` -> `pre_test_pending` (if active pre-test exists) -> `in_progress` -> `post_test_pending` (if active post-test exists; otherwise directly `passed` upon content completion) -> `waiting_essay_review` (if post-test contains `essay` or `file_upload` questions) -> `passed` (if `final_score >= passing_grade`, triggers `certificate_code` generation) OR `remedial` (if `final_score < passing_grade` AND (`max_attempts === 0` OR `attempt_count < max_attempts`)) OR `failed` (if `final_score < passing_grade` AND `max_attempts > 0` AND `attempt_count >= max_attempts`). Any non-`passed` assignment past `due_date` in its branch timezone resolves `$assignment->is_overdue === true`. For filtering and monitoring, `overdue` is exposed as a reusable Eloquent query scope (`scopeOverdue`) using the same branch-timezone resolution as the accessor; it is NEVER a `status` column filter.
* **Course / Event Parent Status Rules:**
  * A parent Course assignment becomes `passed` when ALL `is_mandatory = true` child module assignments reach `passed`.
  * If ANY `is_mandatory = true` child module assignment reaches `failed`, the parent Course assignment status becomes `failed` (and reverts to `in_progress` if a supervisor resets that failed child module).
* **Attempt Reset Rule (Supervisor Recovery):** Authorized supervisors (`superadmin`, HR, `direktur_*`/`ketua`/`owner` for supervised assignments, `kadiv` for own/division assignments, `korwil` for own assignments, or the original `assigned_by_user_id`) may click **Reset Attempt** on a `failed` assignment. This sets `attempt_count = 0`, increments `reset_count`, records `last_reset_by_user_id` and `last_reset_at`, and transitions `status` back to `remedial` while preserving all historical rows in `e_learning_attempts`.
* **Scoring Formula:**
  * `pre_test`: Baseline-only (`1` attempt, `passing_grade = null`, transitions attempt to `completed` and assignment to `in_progress`).
  * `post_test`: `pg_score` = `(earned_pg_points / total_pg_max_points) * 100` (if PG questions exist); `essay_score` = `(earned_essay_and_file_points / total_essay_and_file_max_points) * 100` (if Essay/File questions exist); `final_score` = `(total_earned_points / total_max_points) * 100`.
* **YouTube Anti-Skip Playback:** Lock playback speed at `1x`, lock forward-seeking beyond `max_watched_seconds` (server heartbeat validates elapsed real-time delta so client timestamps cannot jump forward), allow backward rewind (`<= max_watched_seconds`), hide watch percentage indicators on the learner screen, unlock the "Next / Post-Test" button strictly on `YT.PlayerState.ENDED`, and record chronological sessions in `e_learning_watch_logs`.

## 5. Phased Implementation Plan & Verification Gates

### Phase 1: Database Foundation, Models, RBAC Helper, Placeholder Routes & Sidebar
* **Scope:**
  * Create migrations for all 11 `e_learning_*` tables with proper indexes, `nullOnDelete` user safety, `parent_assignment_key` unique constraints, and `locked_module_version`.
  * Create Eloquent models under `app/Models/ELearning/` (`ELearningModule`, `ELearningCourse`, `ELearningCourseDivision`, `ELearningCourseItem`, `ELearningAssessment`, `ELearningQuestion`, `ELearningQuestionOption`, `ELearningAssignment`, `ELearningAttempt`, `ELearningAttemptAnswer`, `ELearningWatchLog`) with `$assignment->is_overdue` and `$assignment->replay_count` accessors, and connect `App\Models\ELearningKaryawan` safely.
  * Build `ELearningPermissionService` (`isHr()`, `canManageModule()`, `canAssignTo()`, `canResetAttempt()`, `subordinateScope()`) and `TimezoneResolverService`.
  * Register sub-routes in `routes/web.php` **above** `Route::resource('e-learning-karyawan', ...)` with temporary `on-working-page` fallbacks so the 6-item dropdown menu (`Belajar Saya`, `Riwayat & Sertifikat Saya`, `Monitoring Tim & Lapangan`, `Penugasan & Koreksi Esai`, `Bank Materi & Soal`, `Event / Course Besar`) plus `superadmin` `Lampiran E-Learning` in `sidebar.blade.php` never throw `RouteNotFoundException`.
  * Create `ELearningDemoSeeder` (strictly guarded with `if (!app()->environment(['local', 'testing', 'staging'])) return;`) seeding 1 multi-division Course, 3 Modules (`youtube`, `pdf`, `assessment_only`), PG + Essay + File questions, and sample assignments.
* **Automated Test Gate (`tests/Feature/ELearning/Phase1FoundationTest.php` + full `php artisan test`):**
  * Verify all 11 tables migrate cleanly, `ELearningDemoSeeder` populates sample records without touching core tables, hard-deleting a seeded test user sets `e_learning_assignments.user_id` to `null` without throwing a `QueryException`, and all 14 roles load `/e-learning-karyawan` with HTTP `200`.
* **User Manual Check (2 items):**
  1. Log in as `fo` and `kadiv` -> verify the **E-Learning Karyawan** dropdown appears cleanly in the sidebar and opens without errors.
  2. Visit existing **Presensi** or **KPI Tugas** page -> confirm zero visual or routing regressions.

### Phase 2: Module Bank CRUD, Question Bank, Clone-on-Edit & Excel Import Preview
* **Scope:**
  * Build `ModuleBankController` and mobile-first views (`$visualTheme = 'elearning'`) for creating/editing/soft-deactivating (`is_active = false`) modules across all 5 `content_type` options (`youtube`, `pdf <= 15 MB` stored on private disk, `canva`, `zoom`, `assessment_only`), **Clone-on-Edit** version bumping (`v1 -> v2`) when a module already has assignments or published courses, and `owner_role` + `owner_division_id` binding.
  * Build Question CRUD supporting `multiple_choice` (enforcing exactly 1 `is_correct = true` option), `essay` (`grading_guide`), and `file_upload`. Enforce **Clone-on-Edit** on questions that already have `e_learning_attempt_answers`, following the *Clone Rule Scope* guardrail (module and question clones are independent; a module clone regenerates `slug`, re-points draft-course items, and reuses `file_path` safely).
  * Build Excel template download, Bank Soal Excel/PDF export, and **2-step Excel Import** (Upload -> Interactive Preview & Inline Edit Validation Screen -> Confirm Save).
  * Enforce `korwil` read-only catalog visibility (`is_public_library = true`) with all `is_correct` flags stripped from responses.
* **Automated Test Gate (`tests/Feature/ELearning/Phase2ModuleAndQuestionBankTest.php` + full `php artisan test`):**
  * Test `kadiv` division scoping, anti-rolling successor inheritance, PDF > 15 MB rejection, MCQ single-correct validation, clone-on-edit immutability for both modules and answered questions (including unique `slug` regeneration on module clone, re-pointing of draft-course items to the clone while published-course items keep the old row, and in-place edit of unanswered questions), `korwil` answer-key redaction, and 2-step Excel import preview -> save.
* **User Manual Check (2 items):**
  1. Log in as `kadiv` -> open **Bank Materi & Soal** -> view the seeded modules, test creating a module, and try the Excel Question Template download + Import Preview page.
  2. Log in as `korwil` -> open **Bank Materi & Soal** -> confirm only public modules appear and answer keys are hidden.

### Phase 3: Multi-Division Course/Event Workflow & Hierarchical Assignment Engine
* **Scope:**
  * Build `CourseEventController`: HR (`hr` or Divisi HR) & `superadmin` create Events locking 1 `target_role`, `start_date`/`end_date`, `module_selection_deadline`, and mentioned divisions (`e_learning_course_divisions`).
  * Invited `kadiv` users tick/select modules from their own division's Bank Materi inside their division tab; upon **Publish**, record `locked_module_version` (informational version snapshot) on each `e_learning_course_items` row and auto-distribute Course + child module assignments (`parent_assignment_id` set) to active users matching `target_role`.
  * Build `AssignmentController` for standalone module assignments (`parent_assignment_key = 0`): enforce strict hierarchy (`korwil` locked to active `manager` & `fo` in own branches; `kadiv` to own division `staff` + `korwil`/`manager`/`fo`; HR/`superadmin` to all), multi-branch explicit branch selector for timezone accuracy, and atomic `lockForUpdate()` sequence increment (`Penugasan #1, #2...`) ONLY for standalone re-assignments (transaction + `lockForUpdate()` with duplicate-key retry, max 3 attempts).
* **Automated Test Gate (`tests/Feature/ELearning/Phase3CourseAndAssignmentTest.php` + full `php artisan test`):**
  * Test HR Event creation + Kadiv mention + division tab lock + Publish auto-distribution + `locked_module_version`, `korwil` subordinate lock (cannot assign outside own branches), branch timezone `due_date` calculation, and `parent_assignment_key` isolation so Course modules do not falsely increment standalone re-training sequence, plus concurrent standalone re-assignment of the same module to the same user (duplicate-key retry yields distinct sequences without an unhandled exception).
* **User Manual Check (3 items):**
  1. Log in as HR / `superadmin` -> open **Event / Course Besar** -> create a draft Event targeting `fo` and mention 2 divisions.
  2. Log in as `kadiv` -> tick a module in your division tab -> log back in as HR -> publish the Event.
  3. Log in as `korwil` -> open **Penugasan & Koreksi Esai** -> verify the recipient dropdown only lists `manager` & `fo` from your assigned branches.

### Phase 4A: Learner Portal (`Belajar Saya`) & Anti-Skip Content Player
* **Scope:**
  * Build `LearningSpaceController` (`Belajar Saya`) with mobile-first stacked cards, tabbed Course view (flexible tab order across divisions), and content viewers.
  * Implement YouTube IFrame Player API wrapper: `1x` speed lock, `max_watched_seconds` forward-seek lock with server-validated heartbeat delta, clean UI with zero watch-percentage display for learners, unlock strictly on `YT.PlayerState.ENDED`, and chronological `e_learning_watch_logs` recording.
  * Implement private PDF viewer + minimum read timer, Canva embed + timer, Zoom link + optional `zoom_passcode` verification, and `assessment_only` direct task screen. Content viewers MUST resolve material through the assignment so existing assignments keep working even when the source module is `is_active = false`.
* **Automated Test Gate (`tests/Feature/ELearning/Phase4ALearnerPlayerTest.php` + full `php artisan test`):**
  * Test heartbeat anti-skip validation (rejects time jumps exceeding real elapsed seconds), `e_learning_watch_logs` session creation, PDF/Canva minimum duration enforcement, and Zoom passcode validation (rejects premature completion or invalid/missing Zoom `zoom_passcode`), `replay_count` counting only sessions started after the first completed session (refreshes before completion do not count), and continued access for an existing assignment whose source module was deactivated by Clone-on-Edit.
* **User Manual Check (2 items):**
  1. Log in as `fo` -> open **Belajar Saya** -> open the YouTube module and verify forward-dragging is blocked while backward rewind works and no percentage is shown.
  2. Open the PDF/Zoom module -> confirm the completion button unlocks only after the timer/passcode condition is met.

### Phase 4B: Pre-Test & Post-Test Engine, Auto-Save & Remedial Lifecycle
* **Scope:**
  * Build `AssessmentEngineController`: Pre-Test gate (1 attempt, `completed` status), randomized question/option rendering (`shuffle_questions`, `shuffle_options`) without exposing `is_correct`, per-question auto-save on network hiccups, and `file_upload` (`<= 5 MB`: PDF, `.xlsx`, `.xls`, `.docx`, `.jpg`, `.png` to private disk).
  * Implement auto-grading for `multiple_choice` + state transitions (`waiting_essay_review`, `passed`, `remedial`, `failed`), parent Course completion propagation, and supervisor **Reset Attempt** backend endpoint (`POST /e-learning-karyawan/assignments/{assignment}/reset-attempt` guarded by `ELearningPermissionService::canResetAttempt()`).
* **Automated Test Gate (`tests/Feature/ELearning/Phase4BAssessmentEngineTest.php` + full `php artisan test`):**
  * Test Pre-Test gating, auto-save persistence, MCQ auto-scoring, `remedial` -> `failed` transition at `max_attempts`, parent Course `failed` propagation, supervisor Reset Attempt RBAC + audit fields, and `file_upload` MIME/5 MB validation.
* **User Manual Check (2 items):**
  1. Log in as `fo` -> complete a Pre-Test and Post-Test -> confirm separated PG score appears immediately while Essay shows "Menunggu Penilaian".
  2. Test the `assessment_only` task -> upload a sample file (`< 5 MB`) and submit.

### Phase 4C: Essay/File Grading Queue & PDF Digital Certificate Generation
* **Scope:**
  * Build `EssayGradingController`: streamlined single-screen grading queue displaying question prompt, `grading_guide`, learner text answer / private file download link, point input, and `grader_note`. Upon grading all items, compute `essay_score` and `final_score`, transition assignment to `passed` / `remedial` / `failed`, and update parent Course status if applicable.
  * Build `CertificateController`: auto-generate `CERT-INTIRA-YYYY-XXXXXX` upon `passed`, render downloadable PDF certificate showing participant snapshot (`name`, `role`, `branch`), module/event title & version, separated & final scores, pass date, Material Creator (`Role & Division`), Assigner (`Name & Role`), and verification code, plus an internal `auth`-protected verification lookup modal/page.
* **Automated Test Gate (`tests/Feature/ELearning/Phase4CGradingAndCertificateTest.php` + full `php artisan test`):**
  * Test essay + file grading calculation (`pg_score`, `essay_score`, `final_score`), unauthorized grader rejection, automatic certificate code generation on `passed`, PDF download response (`application/pdf`), and internal certificate verification lookup.
* **User Manual Check (2 items):**
  1. Log in as `kadiv` -> open **Penugasan & Koreksi Esai** -> grade the `fo`'s essay and uploaded file -> verify `final_score` updates automatically.
  2. Log in as `fo` -> open **Riwayat & Sertifikat Saya** -> download the PDF certificate and confirm creator, assigner, scores, and verification code render properly.

### Phase 5: Hierarchical Monitoring, Employee Learning Profile, Attempt Reset UI, Exports & Admin Storage Cleanup
* **Scope:**
  * Build `MonitoringReportController`: role-scoped dashboards with filters (`Division`, `Korwil`, `Branch`, `Role`, `Status` (its `overdue` option uses `scopeOverdue`, not a `status` column match), `Search`) and Excel/PDF progress report exports, falling back gracefully to `participant_name_snapshot`, `participant_role_snapshot`, and `participant_branch_snapshot` when `user_id` is `null`.
  * Build **Employee Learning Profile Detail** view (`read-only` for `manager` on own branches' `fo`; `korwil` on own branches' `manager`/`fo`; `staff`/`finance`/`marketing` on all field staff; `kadiv`/HR/Directors/`superadmin` globally) showing summary KPIs, chronological assignment history (including `Penugasan #1, #2...` re-training runs), separated PG/Essay/Final scores, attempt logs, **Reset Attempt** action button on `failed` rows (visible only when `canResetAttempt()` is true), certificate download links, and chronological `e_learning_watch_logs` + computed `replay_count`.
  * Build `superadmin` **Lampiran E-Learning** storage cleanup utility under *Pembersihan Data* to purge inactive/expired PDF & submission attachments without deleting learning history or certificates. Purge eligibility MUST follow the *File Reference Safety* guardrail (never delete a file still referenced by an active module or by the module of a non-final assignment).
* **Automated Test Gate (`tests/Feature/ELearning/Phase5MonitoringAndCleanupTest.php` + full `php artisan test`):**
  * Test strict RBAC isolation on Monitoring & Employee Profile (`manager` cannot view other branches' `fo`; `staff`/`finance`/`marketing` can view all field staff read-only; `fo` gets `403` on other users' profiles), snapshot rendering when `user_id` is `null`, Reset Attempt UI action on `failed` assignments, watch-log + `replay_count` visibility, Excel/PDF export responses, `scopeOverdue` status filtering, and `superadmin`-only attachment cleanup that preserves database records and skips any file still referenced by an active (cloned) module or a non-final assignment.
* **User Manual Check (2 items):**
  1. Log in as `manager` (AM) and `staff` -> open **Monitoring Tim & Lapangan** -> click an `fo` name to inspect their detailed learning profile, re-training history, and video watch logs.
  2. Log in as `superadmin` -> verify **Pembersihan Data -> Lampiran E-Learning** loads cleanly, and run a final check on **Presensi**, **Gaji**, and **KPI**.