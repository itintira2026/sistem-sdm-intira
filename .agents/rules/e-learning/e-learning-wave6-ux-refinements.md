---
trigger: always_on
description: Flexible, low-impact UX refinements for E-Learning Wave 6 (updated_at sorting, auto min-duration percentage slider, division filter on assignment module picker, and Pre/Post-Test tabs with smart KKM guidance).
---

# E-LEARNING WAVE 6: UX REFINEMENTS (`sistem-sdm-intira`)

## 0. FLEXIBLE & LOW-IMPACT PRINCIPLES

1. **Inspect Existing Code First:** Before editing any file, inspect the current controller, view, service, and Alpine/JS bindings. Adapt implementation details (variable names, route parameters, CSS classes, Select2 hooks) to match the actual codebase rather than rewriting working code.
2. **Zero Database Migrations:** All 4 improvements below MUST be implemented without altering database schemas or adding migrations.
3. **Minimal Blast Radius:**
    - Do NOT break existing E-Learning flows (SemVer `v1.0.0`, clone-on-edit, `Ambil Data Video` 5-state gating, Shorts 16:9, `excused` status, or RBAC scoping).
    - Keep CSS strictly scoped inside `.elearning-ui` and follow existing Select2 / Alpine.js patterns.
    - Core HRIS tables and non-E-Learning modules remain untouched.
4. **Verification Gate:** Run `npm.cmd run build` and `php artisan test --filter=ELearning` after finishing, and summarize at most 3 short manual browser checks.

---

## 1. Module Catalog: `updated_at` Display & Default Sorting (`/e-learning-karyawan/modules`)

- **Controller:** Update the default ordering in `ModuleBankController@index` to sort by **`updated_at` descending** (with a sensible tie-breaker like `id DESC`), preserving all existing filters (`division_id`, `content_type`, `status`, search) and pagination.
    - Optional: support a lightweight `sort` query param (`updated_desc` default, `created_desc`, `title_asc`) if clean to add without disrupting existing tests.
- **View (`modules/index.blade.php`):** Display a compact, readable last-updated timestamp on each module card/row (e.g., `Diperbarui 29 Des 2026 • 08:50 WITA`), formatted using the existing timezone convention (`branches.timezone` or `app.timezone`).

---

## 2. Module Form: Auto-Calculated Minimal Duration Slider (`modules/create` & `edit`)

- **Goal:** After `Ambil Data Video` successfully resolves YouTube duration (or when duration is manually entered in `partial` fallback), automatically populate `min_duration_seconds` so creators do not need to calculate seconds by hand.
- **UI Control:**
    - Add a percentage slider (`50%` to `100%`, step `5%`, defaulting to **`100%`** on new YouTube modules) bound to the detected/entered `youtube_duration_seconds`.
    - Compute `min_duration_seconds = Math.round(durationSeconds * (percent / 100))` dynamically as the slider moves, while showing a clear helper readout (e.g., `Minimal: 02:55 (175 detik) — 100% dari 02:55`).
    - On **edit mode** for an existing module, derive the initial slider percentage from the saved `min_duration_seconds / youtube_duration_seconds` so existing saved values are never unexpectedly overwritten on open.
- **Compatibility Guard:** Keep the backend `ENDED` completion tolerance (e.g., `>= 90%` when `YT.PlayerState.ENDED` fires) intact so a `100%` UI default never traps learners due to sub-second `player.getDuration()` rounding.
- Keep manual numeric override working cleanly if needed and leave non-YouTube content types unaffected.

---

## 3. Assignment Create: Division Filter for Module Picker (`/e-learning-karyawan/assignments/create`)

- **Goal:** Let assigners narrow down the module dropdown by division first before picking a module.
- **Implementation Approach:**
    - Inspect how `assignments/create.blade.php` currently renders the module list and Select2/Alpine state.
    - Add a **Filter Divisi Modul** control above/beside the module selector (show automatically when the user has access to modules across more than 1 division, or includes public-library modules; gracefully keep RBAC visibility unchanged).
    - Filter the available module options **client-side** (preserving selected participants, due date, and other form inputs without reloading the page). Remember to refresh Select2 cleanly if the module `<select>` uses `[data-el-select2]`.

---

## 4. Questions Manager: Pre-Test / Post-Test Tabs & Smart KKM Guidance (`/modules/{module}/questions`)

### A. Tabbed Layout (`Pre-Test` | `Post-Test`)

- Split the `Pre-Test` and `Post-Test` configuration + question list sections into **2 clean tabs** showing each tab's active question count badge (e.g., `Pre-Test (5)`, `Post-Test (10)`).
- **Persist Active Tab:** Maintain the active tab via query param (`?tab=post_test` / `?tab=pre_test`) or URL hash so saving settings, adding/editing/deactivating a question, or toggling options returns the user directly to the same tab instead of jumping back to `Pre-Test`.
- Inspect existing tests (`Phase2ModuleAndQuestionBankTest`, etc.) to ensure assertions still pass when both tabs are rendered in the DOM (e.g., toggled via Alpine `x-show` rather than omitting markup).

### B. Non-Blocking Smart KKM Guidance

- **Do NOT hard-block saving KKM** (admins may save draft questions incrementally).
- Display live, helpful feedback directly beside the `passing_grade` (KKM) input for the active assessment:
    - Show **Total Poin Soal Aktif** and the converted threshold (e.g., _"Dengan KKM 80%, peserta wajib meraih minimal 48 dari 60 poin"_).
    - Show a calm amber/yellow **informational warning** (non-blocking) when the KKM is mathematically tight or ambiguous for the current question count (for example: _4 equal-weight MCQ questions with KKM 80 means learners must answer 4/4 = 100% correctly_, or active Post-Test with `0` total points).
    - Optional lightweight convenience button if it fits cleanly with existing forms (e.g., quick-fill `80` or equalizing points to `100`).

---

## 5. Verification

- Add or update concise assertions in E-Learning feature tests covering:
    - Default `updated_at DESC` ordering on `/e-learning-karyawan/modules`.
    - Division filtering metadata present on `/e-learning-karyawan/assignments/create`.
    - Question tabs & existing question management flows staying green.
- Confirm `npm.cmd run build` and `php artisan test --filter=ELearning` pass cleanly.
