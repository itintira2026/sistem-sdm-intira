---
trigger: always_on
description: Foundational architecture rules, safety guardrails, and mobile-first UI/UX standards for the E-Learning module in sistem-sdm-intira (Laravel 12).
---

# E-LEARNING MODULE BASE RULES (`sistem-sdm-intira`)

Read and strictly follow these foundational rules before creating, modifying, or deleting any code related to the E-Learning module or UI/UX updates.

---

## 1. CORE PRINCIPLES (LOW-IMPACT & NON-INVASIVE)

1. **Zero Breaking Changes on Existing Features:**
    - E-Learning is an isolated domain separate from core operations (Attendance/Presensi, Payroll/Gaji Pokok, Deductions/Potongan, Tasks & KPI, FO Daily Reports, Contact 90).
    - **DO NOT** alter existing database schemas, model relationships, or core business logic without explicit user confirmation.
2. **Mandatory Confirmation Before Modifying Shared/Global Files:**
    - Before editing shared files—including `app/Models/User.php`, `app/Models/Branch.php`, `app/Models/Division.php`, `routes/web.php`, `resources/views/layouts/app.blade.php`, `resources/views/layouts/sidebar.blade.php`, or existing seeders—explain **what will change, why it is needed, and its potential impact**, then wait for user approval.
3. **Verification & Regression Check:**
    - After any update to layouts, routes, or shared models, verify that existing modules render and function properly without breaking authentication, navigation, role middleware, or legacy styles.

---

## 2. EXISTING ARCHITECTURE CONTEXT

### A. Tech Stack & Layout Shell

- **Backend:** Laravel 12, PHP, Spatie Laravel Permission (`teams => false`)[cite: 1].
- **Frontend:** Blade Components (`<x-app-layout>`), Tailwind CSS, Alpine.js (`x-data`, `x-show`, `x-transition`), Vite (`@vite(['resources/css/app.css', 'resources/js/app.js'])`).
- **Global Libraries in `<head>`:** jQuery 3.6.0 and Select2 4.1.0 (use Select2 for multi-select or large searchable dropdowns).
- **Page Shell Structure:**
    - `resources/views/layouts/app.blade.php` includes `@include('layouts.sidebar')`.
    - Page content renders inside `{{ $slot }}` within `<main>`, and page headers render via `@isset($header) {{ $header }} @endisset`.

### B. Organization & Employee Data Structure

- **`users` Table:**
    - Contains `division_id` (nullable). **Crucial constraint:** `division_id` is populated **only** for `kadiv` and `staff` roles (10 divisions available). Branch roles (`fo`, `manager`, `korwil`) and top management (`ketua`, `direktur_*`, `owner`, `superadmin`) have `division_id = NULL`[cite: 1].
    - Active user status uses the boolean `is_active` flag (never use hard-delete)[cite: 1].
- **Branch Relationship (`users` <-> `branches` via `branch_users`):**
    - Many-to-many relationship via the `branch_users` pivot table containing `is_manager` (boolean) and `is_active` (boolean)[cite: 1].
    - Deactivating a user from a branch uses soft-deactivation (`is_active = false`), not record deletion[cite: 1].
- **Roles & Permissions (Spatie):**
    - 14 registered roles: `fo`, `manager`, `finance`, `hr`, `marketing`, `superadmin`, `owner`, `ketua`, `direktur_utama`, `direktur_bisnis`, `direktur_operasional`, `kadiv`, `staff`, `korwil`[cite: 1].
    - Permission naming MUST follow the `action:resource` convention (e.g., `manage:user`, `view:dashboard_ho`)[cite: 1].

### C. Current E-Learning Scaffolding

- `e_learning_karyawans` table exists (currently contains only `id` and `timestamps`)[cite: 1].
- `App\Models\ELearningKaryawan` and `App\Http\Controllers\ELearningKaryawanController` exist (`index()` currently returns `view('on-working-page')`)[cite: 1].
- `Route::resource('e-learning-karyawan', ELearningKaryawanController::class)` is active inside the `auth` middleware group in `routes/web.php`[cite: 1].

---

## 3. UI/UX STANDARDS & RESPONSIVENESS (MOBILE & DESKTOP)

### A. Strict CSS & Visual Theme Isolation

- `layouts/app.blade.php` supports page-level visual theming on `<body>` via `$visualTheme` and `$pageClass`.
- E-Learning serves as the pilot for the new UI refresh. To prevent CSS leaks into legacy pages:
    - Scope all new E-Learning styles using dedicated theme variables (e.g., `$visualTheme = 'elearning'` / `$pageClass = 'elearning-ui'`) or a scoped wrapper class.
    - **DO NOT** override global base styles that affect unmigrated pages.

### B. Mobile-First & Desktop-Friendly Design

- All E-Learning views and layout updates MUST be built **mobile-first** while scaling cleanly to desktop:
    - **Mobile (`< 1024px`):** Avoid wide horizontal-scrolling tables; use stacked card layouts, touch-friendly tap targets (minimum `40px–44px` height), and responsive embeds/media (`w-full`, `aspect-video`).
    - **Desktop (`>= 1024px`):** Use clean responsive grids, clear typographic hierarchy, and spacious layouts inside `<main>`.

### C. Sidebar Redesign Rules (`resources/views/layouts/sidebar.blade.php`)

- Redesigning the visual styling, spacing, and mobile/desktop responsiveness of `sidebar.blade.php` is **permitted**.
- **NON-NEGOTIABLE SIDEBAR CONSTRAINTS:**
    1. **DO NOT** remove, add unauthorized items, or alter the target routes of any existing menu links.
    2. Preserve 100% of existing `@role(...)` directives, `route(...)` targets, and `request()->routeIs(...)` active-state checks.
    3. Maintain smooth mobile drawer and desktop collapse behavior (compatible with existing Alpine.js state `sidebarOpen`, `desktopOpen`, `isMobile`).

---

## 4. EXECUTION WORKFLOW

1. **Inspect Before Writing:** Before creating new views or controllers, read at least one existing view and `resources/css/app.css` to align with current Tailwind configurations and asset setups.
2. **Incremental Execution:** Build and verify changes step-by-step (Database/Models -> Controllers/Routes -> Desktop & Mobile Views).
3. **Ask When Ambiguous:** If any E-Learning business rule or requirement is not yet defined in the architecture spec, ask the user before assuming design decisions.
