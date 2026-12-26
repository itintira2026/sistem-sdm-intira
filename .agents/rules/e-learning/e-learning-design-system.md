---
trigger: always_on
description: Conceptual UI/UX design direction, visual tokens, responsive component patterns, and non-binding Stitch reference mapping for the E-Learning module in sistem-sdm-intira.
---

# E-LEARNING DESIGN SYSTEM & UI DIRECTION (`sistem-sdm-intira`)

This document serves as a **conceptual UI/UX reference and visual guideline** for building the E-Learning module views. Use it to achieve a clean, modern, mobile-first aesthetic inspired by the Stitch mockups while integrating seamlessly with Laravel 12, Blade, Tailwind CSS, and Alpine.js.

> **IMPORTANT AUTHORITY RULE:**
>
> - This file governs **visual direction, layout patterns, and UX ergonomics only**.
> - Do **NOT** copy raw HTML boilerplate, external CDN Tailwind scripts, or hardcoded mockup labels verbatim from Stitch files.
> - All routes, permissions, form fields, state machines, and business logic **MUST strictly follow** `.agents/rules/e-learning/e-learning-architecture.md` and `.agents/rules/e-learning/e-learning-base-rules.md`.

---

## 1. DESIGN PHILOSOPHY & THEME ISOLATION

1. **Modern Operational Clarity (Conceptual Direction):**
    - Prioritize high readability, generous whitespace, clear status indicators, and low cognitive load for field officers (`fo`) accessing the app on mobile devices between branch duties, as well as managers/admins reviewing dashboards on desktop.
    - Use **clean card-based surfaces** (`rounded-xl`, subtle borders `border-slate-200/80`, soft shadows `shadow-sm`) over dense legacy tables.

2. **Strict CSS & Stack Integration:**
    - Render all E-Learning pages inside the existing `<x-app-layout>` shell with `$visualTheme = 'elearning'` and `$pageClass = 'elearning-ui'`.
    - Use the project's existing **Tailwind CSS + Alpine.js + Vite** build (`resources/css/app.css`). Never inject external Tailwind CDNs or conflicting CSS resets.
    - Scope any custom utility classes or CSS variables under `.elearning-ui` so legacy operational modules (`presensi`, `gaji-pokok`, `kpi`, `daily-reports-fo`) remain visually untouched.

---

## 2. VISUAL TOKENS & TYPOGRAPHY DIRECTION

- **Font Family:** Retain the project's existing `Figtree` font family (`font-sans`), relying on crisp weight contrast (`font-semibold` / `font-bold` for headings and metrics, `font-normal` for body text) and `tabular-nums` for scores, timers, and dates.
- **Color Semantics (Tailwind Palette Alignment):**
    - **Primary Brand / Action:** Deep Indigo or Emerald-Teal accent (`indigo-600` / `emerald-600` — align with Intira's primary brand tone in `app.css`) for primary CTAs, active tabs, and progress bars.
    - **Canvas & Surfaces:** Light neutral canvas (`bg-slate-50` / `bg-gray-100`) with pure white cards (`bg-white`) for clear visual separation.
    - **Status Badges (Consistent Across All Screens):**
        - `assigned` / `pre_test_pending`: Neutral / Sky (`bg-sky-50 text-sky-700 border-sky-200`)
        - `in_progress` / `post_test_pending`: Amber / Blue (`bg-blue-50 text-blue-700 border-blue-200`)
        - `waiting_essay_review`: Purple / Indigo (`bg-purple-50 text-purple-700 border-purple-200`)
        - `remedial`: Orange (`bg-amber-50 text-amber-700 border-amber-200`)
        - `passed`: Emerald Green (`bg-emerald-50 text-emerald-700 border-emerald-200`)
        - `failed` / `is_overdue`: Rose Red (`bg-rose-50 text-rose-700 border-rose-200`)

---

## 3. CORE COMPONENT PATTERNS (CONCEPTUAL)

### A. Learner Portal & Course Cards (`Belajar Saya` & `Detail Event`)

- **Card Anatomy:** Display a concise header badge (Content Type: `YouTube`, `PDF`, `Canva`, `Zoom`, `Tugas Tanpa Materi`, or `Event Besar`), Division tag, Title, Due Date (with branch timezone label), Assignment Sequence badge (e.g., `Penugasan #2 — Ulang` when `assignment_sequence > 1`), and a clear single primary action button (`Mulai Belajar`, `Lanjutkan`, `Kerjakan Tes`, or `Lihat Hasil`).
- **Large Event Layout (Multi-Division):**
    - Top summary header with Event title, date range, overall completion progress bar (e.g., `2 / 4 Modul Selesai`), and certificate CTA once `passed`.
    - Group modules by **Division Tabs (Desktop) / Collapsible Division Accordions (Mobile)**, fetching tab items lazily via lightweight JSON/partial requests so mobile cellular connections load fast.

### B. Distraction-Free Learning & Assessment Workspace

- **Focused Learning Player:**
    - Clean, distraction-free container (`max-w-4xl mx-auto`).
    - **YouTube Player:** Responsive `aspect-video` container with custom Play/Pause/Rewind/Fullscreen controls (`1x` speed locked, forward-seek locked). **Do NOT display live percentage counters to the learner**; show a clean disabled CTA (`Tonton video hingga selesai untuk melanjutkan`) that unlocks automatically upon `ENDED`.
    - **PDF / Canva / Zoom / Assessment-Only:** Embedded responsive viewer or clean instruction card with minimum-read countdown or Zoom attendance passcode input, leading smoothly to the primary action button.
- **Test & Quiz Interface (`Pre-Test` & `Post-Test`):**
    - Sticky top bar on mobile/desktop showing assessment title, countdown timer (if configured), and question progress indicator.
    - Large, touch-friendly radio cards (`min-h-[48px]`, full-card clickable area) for Multiple Choice options, clean auto-expanding textareas for Essays, and styled dropzones (max `5 MB`) for File Upload tasks.
    - Auto-save visual indicator (`Tersimpan otomatis`) on option selection so field users feel confident on unstable networks.
- **Results Breakdown (`Hasil Tes`):**
    - Clearly separate **Skor Pilihan Ganda** and **Skor Esai** (or `Menunggu Penilaian Esai`), displaying **Total Nilai Akhir** and passing threshold once grading completes.

### C. Supervisor Grading & Management Views

- **Essay & File Grading Queue (`Koreksi Esai`):**
    - Split-pane layout on desktop (`>= 1024px`) and stacked cards on mobile: display the question prompt and `grading_guide` rubric right next to the participant's answer / downloadable file, with quick numeric score input and optional grader note.
- **Monitoring & Employee Learning Profile:**
    - Top KPI summary strip (Total Assigned, Passed, In Progress, Overdue/Failed, Average Score).
    - Chronological learning history table (desktop) / stacked cards (mobile) with expandable drill-down for **Attempt History** and the **Supervisor-Only Hidden Video Watch Log** (`watch_started_at`, `watch_ended_at`, `watched_seconds`, `replay_count`).
- **Digital Certificate (`Sertifikat PDF A4 Landscape`):**
    - Formal print-ready layout featuring Intira branding, participant identity (with snapshot fallback), module/event title, final score, completion date, **Penyusun Materi (`Role/Divisi`)**, **Pemberi Tugas (`Nama & Role`)**, and unique verification code (`CERT-INTIRA-YYYY-XXXXXX`).

---

## 4. RESPONSIVE ADAPTATION RULES

- **Mobile (`< 1024px`):**
    - Convert all multi-column data tables into **stacked vertical cards** with clear key-value pairs—never force horizontal table scrolling for primary learner workflows.
    - Enforce minimum `44px` tap target height for all buttons, tabs, and quiz options.
    - Keep bottom action bars sticky where appropriate (e.g., quiz navigation `Sebelumnya` / `Selanjutnya` / `Kumpulkan`).
- **Desktop (`>= 1024px`):**
    - Use 2-to-3 column responsive grids (`grid-cols-1 md:grid-cols-2 lg:grid-cols-3`) for module catalogs and learner dashboards.
    - Use clean, scannable tables with filter toolbars (Select2 for multi-branch/division filters) for Bank Materi, Event Management, and Team Monitoring.

---

## 5. STITCH MOCKUP REFERENCE MAP (INSPIRATION ONLY)

If the Stitch UI reference archive (`stitch_intira_e_learning_module_ui_ux/`) is present in the workspace, developers may inspect these folders purely for **visual layout and spacing inspiration** per phase:

- **Phase 2 (Bank Materi & Soal):** `d1._bank_materi_soal_*`, `d2._form_modul_*`, `d3._kelola_soal_*`, `d4._impor_soal_excel_*`
- **Phase 3 (Event Besar & Penugasan):** `e1._daftar_event_course_besar_*`, `e2._buat_ubah_event_*`, `e3._pilih_modul_divisi_*`, `e4._detail_event_monitoring_*`, `c2._buat_penugasan_*`
- **Phase 4A (Learner Portal & Learning Players):** `a1._belajar_saya_*`, `a2._detail_event_*`, `a3._layar_materi_*`, `a3._layar_tugas_saja_*`
- **Phase 4B (Assessment Engine & Results):** `a4._pengantar_tes_*`, `a5._pengerjaan_tes_*`, `a6._hasil_tes_*`
- **Phase 4C (Essay Grading & Certificates):** `c1._penugasan_koreksi_esai_*`, `c3._layar_koreksi_esai_*`, `a7._riwayat_sertifikat_saya_*`, `a8._sertifikat_template_pdf_a4_lanskap`, `b3._verifikasi_sertifikat_*`
- **Phase 5 (Monitoring, Profile Drill-Down & Cleanup):** `b1._monitoring_tim_lapangan_*`, `b2._profil_belajar_karyawan_*`, `f1._pembersihan_data_lampiran_*`
