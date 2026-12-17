---
trigger: always_on
description: Phased implementation rules for E-Learning Wave 5 (YouTube video verification & Shorts 16:9 support, SemVer v1.0.0 versioning with clone/in-place rules, sudden-private video error logging, retroactive yellow excused status, and explicit learner migration on video replacement).
---

# E-LEARNING WAVE 5: VIDEO VERIFICATION, SEMVER & EXCUSED STATUS (`sistem-sdm-intira`)

## 0. EXECUTION PROTOCOL & RULE OVERRIDES

1. **Strict Single-Phase Execution:** Execute **ONLY ONE sub-phase per prompt** (`Phase 7A` -> `Phase 7B` -> `Phase 7C`). Do not jump ahead.
2. **Scoped Overrides Over `e-learning-architecture.md`:**
    - This document **extends/overrides** `e-learning-architecture.md` solely for: (a) YouTube URL verification + Shorts `/shorts/{id}` parsing (rendered in standard `16:9` ratio), (b) display `version_label` (`1.0.0`) + `version_note` alongside legacy integer `version`, (c) `excused` yellow status excluded from `is_overdue`/KPI/averages/course-blocking, and (d) explicit optional migration of active incomplete learners when replacing a module's `youtube_url`.
    - Core HRIS tables (`users`, `branches`, `branch_users`, `divisions`) remain **100% untouched**.
3. **Database Compatibility (MySQL + SQLite Testing):** Any additive migration touching `e_learning_assignments.status` must follow existing repository migration patterns so both MySQL and SQLite `:memory:` PHPUnit tests pass cleanly.
4. **Route Ordering & UI Isolation:** Register all new sub-routes BEFORE `Route::resource('e-learning-karyawan', ...)` inside `middleware(['auth'])`. Keep CSS scoped inside `.elearning-ui`, reuse `el-confirm` & `el-toast`, and compile via `npm.cmd run build`.
5. **Verification Gate:** Every sub-phase must pass `npm.cmd run build` and `php artisan test --filter=ELearning`, ending with at most 3 manual browser checkpoints.

---

## PHASE 7A — YouTube `Ambil Data Video`, Shorts (16:9), Pre-Flight Check & Error Logging

### 1. Additive Schema (Error Evidence Columns)

Create migration `add_video_error_tracking_to_e_learning_tables`:

- `e_learning_modules`: add `last_video_error_at` (`timestamp`, nullable), `last_video_error_code` (`string(20)`, nullable).
- `e_learning_assignments`: add `last_video_error_at` (`timestamp`, nullable), `last_video_error_code` (`string(20)`, nullable).

### 2. Shared YouTube URL Parser & Backend `oEmbed` Proxy

- Update all YouTube URL parsers (backend helper/service & frontend JS) to extract the 11-char video ID from `watch?v=`, `youtu.be/`, `embed/`, `live/`, AND **`youtube.com/shorts/{id}`**.
- Add authenticated backend proxy route `POST /e-learning-karyawan/modules/check-youtube` (restricted strictly to validated YouTube hostnames to prevent SSRF, HTTP timeout `5s`, no Google API Key required) calling `https://www.youtube.com/oembed?url=...&format=json`:
    - Returns normalized status:
        - `ok` (HTTP 200): returns `video_id`, `title`, `thumbnail_url`, `embed_url`.
        - `blocked` (HTTP `401`, `403`, `404`, or invalid URL): private, deleted, or embedding disabled.
        - `timeout` (connection error / timeout / 5xx): network failure; must NOT hard-block saving if user supplies manual duration.

### 3. Module Form (`modules/form.blade.php`) — `Ambil Data Video` & Save Gating

- Make `youtube_duration_seconds` validation `required|integer|min:1` when `content_type === 'youtube'` (either auto-filled from API or manually entered during `partial` timeout fallback).
- Next to the URL input, place button **`Ambil Data Video`** (no auto-save):
    - **5 UI States:**
        1. `dirty` (new URL pasted or edited after verification): neutral notice _"Klik 'Ambil Data Video' untuk memverifikasi link dan durasi."_, **Save disabled**.
        2. `loading`: button disabled with spinner _"Memeriksa video..."_, **Save disabled**.
        3. `verified_ok` (proxy `ok` + `YT.Player` `getDuration()` > 0 within 8s timeout): green banner _"Video siap digunakan — Durasi MM:SS (N detik)."_ + standard **16:9** preview player + title/thumbnail; **Save enabled**. (Include optional small link _Ubah durasi manual_.)
        4. `partial` (proxy `ok` or `timeout`, but duration unreadable within 8s): yellow banner _"Video ditemukan, namun durasi gagal dibaca otomatis. Isi durasi manual untuk melanjutkan."_ + **`Coba Ambil Ulang`** button + required **`Menit` + `Detik`** inputs syncing to hidden `youtube_duration_seconds`; **Save disabled** until total seconds `> 0`.
        5. `blocked` (proxy `blocked` or IFrame `onError` `100`/`101`/`150`): red banner with fix instructions (_"Video tidak bisa diputar (Pribadi / dihapus / embed dimatikan). Ubah ke 'Tidak Publik (Unlisted)' dan aktifkan 'Izinkan penyematan', lalu cek ulang."_), manual duration stays locked, **Save disabled**.
    - **Edit-Mode Grace:** Existing saved YouTube module opens as `verified_ok` until `youtube_url` is modified; touching `youtube_url` immediately drops state to `dirty`.
    - Keep non-YouTube content types unaffected.

### 4. Pre-Flight Check & Module Detail Re-Check

- On `AssignmentController::store()` and `CourseEventController::publish()`, run fast backend `oEmbed` check (timeout `3–4s`) for any included YouTube module:
    - If `blocked` (`401`/`403`/`404`): reject action with clear red error naming the broken module so learners do not receive dead assignments.
    - If `timeout`: allow proceeding with a non-blocking yellow warning toast/flash.
- On `modules/show.blade.php`, add button **`Cek Ulang Akses Video`** and show a prominent red warning banner if `last_video_error_at` is present (cleared automatically once re-check returns `ok`).

### 5. Learner Player (`learn/module.blade.php`) — Shorts 16:9, Short Videos & Friendly `onError`

- Keep standard **16:9** container (`.el-youtube-container`) for all YouTube videos including `/shorts/{id}` (no 9:16 toggle needed).
- Ensure videos shorter than 30 seconds (e.g., 15s Shorts) unlock properly on `YT.PlayerState.ENDED` with final heartbeat sync.
- Handle `YT.Player` `onError` (`100`, `101`, `150`):
    - Cover the iframe with a calm branded curtain: _"Video materi sedang tidak dapat diputar (akses video dibatasi atau sedang diperbarui). Progres Anda tetap aman—silakan coba lagi nanti atau hubungi atasan/HR."_ + **`Coba Muat Ulang`** button.
    - Send silent `POST /e-learning-karyawan/learn/modules/{module}/report-video-error` (authorized to learner holding the assignment) recording `last_video_error_at = now()` and `last_video_error_code` on both the assignment (only recording the earliest timestamp per unresolved incident or updating latest while keeping first-seen) and the module. Preserve `max_watched_seconds`.

### 6. Phase 7A Verification

- Add `tests/Feature/ELearning/Phase7AYouTubeVerificationTest.php` using `Http::fake()` testing:
    - Shorts `/shorts/{id}` ID parsing & standard 16:9 render.
    - Proxy `oEmbed` returning `ok`, `blocked` (`401`/`403`/`404`), `timeout`, and rejecting non-YouTube URLs.
    - Pre-flight blocking on `Assignment`/`Publish` for `blocked` video while allowing with warning on `timeout`.
    - Silent learner error ping storing `last_video_error_at` and surfacing red alert on module detail.

---

## PHASE 7B — Semantic Versioning (`v1.0.0` + `version_note`) & Question Bank Sync

### 1. Additive Schema (`e_learning_modules`)

Create migration `add_semver_columns_to_e_learning_modules_table`:

- `version_label` (`string(20)`, default `'1.0.0'`). Backfill existing rows: `CONCAT(version, '.0.0')` (database-agnostic loop in migration so SQLite works cleanly).
- `version_note` (`string(255)`, nullable).
- Keep existing integer `version`, `slug` (`slug-v2`, `slug-v3`), and `e_learning_course_items.locked_module_version` intact under the hood for compatibility.

### 2. SemVer Bump Rules (`ModuleBankService` & Helper)

- Create pure helper `bumpVersionLabel(string $current, string $tier): string`:
    - `patch` (**Kecil**, `+0.0.1`): `3.0.2` -> `3.0.3` (in-place update, NO clone).
    - `minor` (**Sedang**, `+0.1.0`): `3.0.2` -> `3.1.0` (reset trailing digit to `0`; clone-on-edit).
    - `major` (**Besar**, `+1.0.0`): `3.0.2` -> `4.0.0` (reset middle & trailing digits to `0`; clone-on-edit).
- **Draft / Unused Module** (zero assignments AND not in any `published` course):
    - Hide tier selector; edit in-place; `version_label` stays `1.0.0`.
- **Used Module** (has assignments OR is in a `published` course):
    - Show compact 3-tier radio selector directly above Save on `modules/form.blade.php` with plain Indonesian copy + optional 1-line `version_note`:
        - **Kecil (`+0.0.1`)** — _"Perbaiki typo judul / deskripsi saja"_ (**in-place**, no new DB row).
        - **Sedang (`+0.1.0`)** — _"Revisi materi, durasi, atau soal"_ (**clone** baris baru, default automatically whenever content/URL/PDF/duration/passing_grade changes).
        - **Besar (`+1.0.0`)** — _"Ganti total SOP / video baru"_ (**clone** baris baru, reset `.0.0`).
    - **Strict Backend Guard:** If ANY field other than `title`, `description`, or `version_note` changes, **force/require** `minor` or `major` (reject `patch` on backend with validation message so active learners/events are never mutated in-place).
- **Question Bank Sync (`Kelola Soal`):**
    - When any question/assessment modification triggers the existing unified clone on a used module, automatically bump `version_label` by **`minor` (`+0.1.0`)** (and optionally persist a short `version_note`, e.g., `"Pembaruan soal / evaluasi"` if blank).

### 3. Uniform `v{version_label}` Display Across All Views & CSV Exports

- Replace hardcoded `v{{ $module->version }}` display labels with `v{{ $module->version_label }}` (fallback `'1.0.0'`) across:
    - `modules/index.blade.php`, `modules/show.blade.php`, `modules/questions.blade.php`
    - `learn/index.blade.php`, `learn/module.blade.php`, `learn/course.blade.php`
    - `assignments/index.blade.php`, `assignments/show.blade.php`
    - `courses/show.blade.php`, `monitoring/profile.blade.php`, `monitoring/attempt.blade.php`, `certificates/pdf.blade.php`
    - `ELearningCsvExportService.php` (`Versi Modul` column)
- Display `version_note` subtly on `modules/show.blade.php` (when non-empty).

### 4. Phase 7B Verification

- Add `tests/Feature/ELearning/Phase7BModuleVersioningTest.php` verifying:
    - Draft edits keep `v1.0.0`.
    - Used module typo-only edit with `patch` updates in-place (`1.0.0` -> `1.0.1`, still 1 row).
    - Used module media/URL change rejects `patch` and clones with `minor` (`3.0.2` -> `3.1.0`) or `major` (`3.0.2` -> `4.0.0`).
    - Editing questions on a used module clones and auto-bumps `minor` (`+0.1.0`).
    - `v{version_label}` renders uniformly in module catalog and CSV exports.

---

## PHASE 7C — Retroactive Yellow Status (`excused`) & Learner Migration on Replaced Video

### 1. Additive Schema (`e_learning_assignments`)

Create migration `add_excused_and_replacement_to_e_learning_assignments`:

- Extend `status` enum/check safely to include **`'excused'`** (follow repository SQLite-safe pattern).
- Add columns:
    - `excused_reason` (`text`, nullable)
    - `excused_by_user_id` (`foreignId` nullable -> `users.id` `nullOnDelete()`)
    - `excused_by_name_snapshot` (`string`, nullable)
    - `excused_at` (`timestamp`, nullable)
    - `replaced_by_assignment_id` (`foreignId` nullable -> `e_learning_assignments.id` `nullOnDelete()`)
    - `is_replacement` (`boolean`, default `false`)

### 2. Retroactive Admin Yellow Action (`Dikecualikan — Kendala Materi`)

- **Authorization (`ELearningPermissionService::canExcuseAssignment()`):**
    - Allowed for `superadmin`, `hr` / HR Division, module/course owner (`owner_role` + `owner_division_id`), and `assigned_by_user_id`.
- **Endpoint:** `POST /e-learning-karyawan/assignments/{assignment}/excuse` requiring `excused_reason` (`string|min:5|max:500`). Works retroactively at ANY time—even weeks after `due_date`—without deleting the assignment row.
- **Keep Existing Clean Cancel:** Untouched `assigned` tasks can still be hard-deleted via `DELETE /assignments/{assignment}` as before.
- **System-Wide Impact of `status === 'excused'`:**
    - **Badge:** Distinct amber/yellow badge **`Dikecualikan — Kendala Materi`** (with tooltip/subtext showing `excused_reason`, `excused_by_name_snapshot`, and `excused_at`).
    - **Excluded from `is_overdue` & `scopeOverdue`:** Never shows red `Terlambat`.
    - **Excluded from KPI Penalties & Averages:** Excluded from `overdue`, `failed`, and `average_score` denominators on Monitoring & CSV summary exports.
    - **Parent Course Completion:** Inside an Event Besar, an `excused` child module does NOT block the parent Course assignment from completing/passing once all non-excused required items are `passed`.
    - **CSV Exports:** Export status text cleanly as `Dikecualikan (Kendala Materi)` (plus reason in detailed/module/profile CSVs).
- **UI Placement:**
    - On `assignments/show.blade.php` and `monitoring/profile.blade.php` (plus `monitoring/attempt.blade.php`), show recorded `last_video_error_at` alongside `due_date` (e.g., _"Kendala video tercatat 17 Des 2026 — sebelum tenggat 18 Des 2026"_) and provide the **`Tandai Kendala / Kecualikan`** button with modal reason input (`el-confirm`-style form).
    - On `learn/index.blade.php`, display `excused` assignments cleanly in Zone 3 (compact archive grid) with the yellow badge and reason—never in Zone 1 urgent or red overdue.

### 3. Explicit Migration Prompt When Replacing `youtube_url` on Used Module

- On `modules/form.blade.php` (edit mode of a used YouTube module), when `youtube_url` is changed and backend detects eligible active incomplete learners on the current version:
    - **Eligible definition:** `users.is_active = true` AND `user_id IS NOT NULL` AND `status NOT IN ('passed', 'waiting_essay_review', 'excused')` (includes overdue incomplete assignments).
    - **Never touch:** `passed` learners, `waiting_essay_review` learners, or inactive/deleted users (`users.is_active = false` or `user_id = NULL`).
- Display a clean 2-option panel before Save showing the exact count of eligible active incomplete learners:
    1. **`Biarkan di versi lama`** (default for normal curriculum edits where old video is still live).
    2. **`Alihkan peserta aktif yang belum selesai ke versi baru`** (with required fresh **`Tenggat Baru`** date picker):
        - Runs inside `DB::transaction()`:
            - Marks each eligible old assignment as `status = 'excused'`, `excused_reason = "Digantikan oleh v{new_version_label} karena pembaruan video"`, `excused_by_*` = current user, `excused_at = now()`, `replaced_by_assignment_id = $newAssignment->id`.
            - Creates a new assignment pointing to the newly cloned module version with `is_replacement = true`, `due_date` from admin input (timezone-aware), preserving `parent_assignment_id` / `parent_assignment_key` if inside a Course so parent Event progress stays seamless.
            - UI cards label `is_replacement === true` assignments as **`Pengganti Materi`** instead of `Penugasan #2 — Ulang`.

### 4. Phase 7C Verification

- Add `tests/Feature/ELearning/Phase7CExcusedAndMigrationTest.php` verifying:
    - Retroactive `excuse` clears `is_overdue` / `Terlambat`, removes item from Monitoring failure/overdue KPIs and average score denominator, preserves audit metadata, and allows parent Course completion.
    - Replacing `youtube_url` with migration enabled moves ONLY active incomplete learners (`users.is_active = true`), skips `passed`, `waiting_essay_review`, and inactive/deleted users, marks old assignments `excused` with `replaced_by_assignment_id`, labels new assignments `Pengganti Materi`, and preserves parent Course linkage.
    - Non-authorized roles (e.g., `fo`, `manager`, unrelated `korwil`) receive `403` on `/excuse`.
    - CSV exports display `Dikecualikan (Kendala Materi)` and exclude `excused` from penalty counts.
