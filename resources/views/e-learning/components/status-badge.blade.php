@php
    $statusKey = (string) ($status ?? 'assigned');
    $badgeSize = $size ?? 'sm';
    $extraClass = $class ?? '';

    $map = [
        'assigned' => ['Belum Dimulai', 'border-slate-200 bg-slate-50 text-slate-700'],
        'pre_test_pending' => ['Wajib Pre-Test', 'border-sky-200 bg-sky-50 text-sky-800'],
        'in_progress' => ['Sedang Dipelajari', 'border-teal-200 bg-teal-50 text-[#0D9488]'],
        'post_test_pending' => ['Siap Post-Test', 'border-sky-200 bg-sky-50 text-sky-800'],
        'waiting_essay_review' => ['Menunggu Koreksi', 'border-amber-200 bg-amber-50 text-amber-800'],
        'waiting_review' => ['Menunggu Koreksi', 'border-amber-200 bg-amber-50 text-amber-800'],
        'remedial' => ['Remedial', 'border-amber-200 bg-amber-50 text-amber-800'],
        'passed' => ['Lulus', 'border-emerald-200 bg-emerald-50 text-[#0B6B2E]'],
        'failed' => ['Tidak Lulus', 'border-rose-200 bg-rose-50 text-rose-800'],
        'excused' => ['Dikecualikan — Kendala Materi', 'border-amber-300 bg-amber-50 text-amber-900'],
        'draft' => ['Draft', 'border-slate-200 bg-slate-50 text-slate-700'],
        'published' => ['Terbit', 'border-emerald-200 bg-emerald-50 text-[#0B6B2E]'],
        'active' => ['Aktif', 'border-emerald-200 bg-emerald-50 text-[#0B6B2E]'],
        'inactive' => ['Nonaktif', 'border-slate-200 bg-slate-100 text-slate-600'],
    ];

    [$defaultLabel, $classes] = $map[$statusKey] ?? [ucfirst(str_replace('_', ' ', $statusKey)), 'border-slate-200 bg-slate-50 text-slate-700'];
    $text = $label ?? $defaultLabel;
    $padding = $badgeSize === 'xs' ? 'px-2 py-0.5 text-[11px]' : 'px-2.5 py-1 text-xs';
@endphp

<span class="inline-flex items-center rounded-lg border font-semibold whitespace-nowrap {{ $padding }} {{ $classes }} {{ $extraClass }}">
    {{ $text }}
</span>
