@if ($modules->isEmpty())
    <p class="p-4 text-sm border rounded-xl border-slate-200 bg-slate-50 text-slate-500">
        Tidak ada modul pada divisi ini.
    </p>
@else
    <div class="grid grid-cols-1 gap-3 md:grid-cols-2">
        @foreach ($modules as $entry)
            @php
                $item = $entry['item'];
                $module = $entry['module'];
                $child = $entry['assignment'];
                $childStatus = $child?->status ?? 'assigned';
                $isExhausted = $childStatus === 'failed';
                $isExpired = $childStatus !== 'passed' && (($child && $child->is_overdue) || ($courseAssignment?->is_overdue ?? false));
                $isLocked = $isExhausted || $isExpired;
                $assignerName = $child?->assigned_by_name_snapshot ?: ($courseAssignment?->assigned_by_name_snapshot ?: 'Supervisor');

                $statusStyles = [
                    'assigned' => ['Belum Mulai', 'border-slate-200 bg-slate-50 text-slate-700'],
                    'pre_test_pending' => ['Belum Mulai', 'border-sky-200 bg-sky-50 text-sky-800'],
                    'in_progress' => ['Sedang Berjalan', 'border-teal-200 bg-teal-50 text-[#0D9488]'],
                    'post_test_pending' => ['Sedang Berjalan', 'border-sky-200 bg-sky-50 text-sky-800'],
                    'waiting_essay_review' => ['Menunggu Koreksi', 'border-amber-200 bg-amber-50 text-amber-800'],
                    'remedial' => ['Remedial', 'border-amber-200 bg-amber-50 text-amber-800'],
                    'passed' => ['Lulus', 'border-emerald-200 bg-emerald-50 text-[#0B6B2E]'],
                    'failed' => ['Gagal', 'border-rose-200 bg-rose-50 text-rose-800'],
                ];
                [$statusLabel, $statusClass] = $statusStyles[$childStatus] ?? ['Aktif', 'border-slate-200 bg-slate-100 text-slate-700'];

                $contentTypes = [
                    'youtube' => 'Video YouTube',
                    'pdf' => 'Dokumen PDF',
                    'canva' => 'Link Canva',
                    'zoom' => 'Sesi Zoom',
                    'assessment_only' => 'Tugas / Evaluasi',
                ];
                $actionLabel = match ($childStatus) {
                    'passed' => 'Lihat Hasil',
                    'assigned', 'pre_test_pending' => 'Mulai Belajar',
                    default => 'Lanjutkan',
                };
            @endphp
            <article class="flex flex-col justify-between gap-4 p-4 rounded-xl el-card {{ $isLocked ? 'border-l-4 border-l-rose-600' : 'el-hover-lift' }}">
                <div>
                    <div class="flex flex-wrap items-center gap-1.5">
                        <span class="px-2 py-0.5 text-xs font-semibold border rounded-lg border-slate-200 bg-slate-50 text-slate-700">
                            {{ $contentTypes[$module->content_type] ?? strtoupper(str_replace('_', ' ', $module->content_type)) }}
                        </span>
                        <span class="px-2 py-0.5 text-xs font-semibold border rounded-lg {{ $statusClass }}">
                            {{ $statusLabel }}
                        </span>
                        <span class="px-2 py-0.5 text-xs font-semibold border rounded-lg {{ $item->is_mandatory ? 'border-emerald-200 bg-emerald-50 text-[#0B6B2E]' : 'border-slate-200 bg-white text-slate-600' }}">
                            {{ $item->is_mandatory ? 'Wajib' : 'Opsional' }}
                        </span>
                        @if ($isExpired)
                            <span class="px-2 py-0.5 text-xs font-semibold border rounded-lg border-rose-200 bg-rose-50 text-rose-700">
                                Terlambat
                            </span>
                        @endif
                    </div>
                    <div class="flex flex-wrap items-start justify-between gap-2 mt-3">
                        <h3 class="flex-1 min-w-0 text-sm font-bold leading-5 text-slate-900">{{ $module->title }}</h3>
                        <span class="px-2 py-1 text-xs font-semibold rounded-md shrink-0 bg-slate-100 text-slate-600 tabular-nums">
                            v{{ $module?->version_label ?? (($item->locked_module_version ?? 1).'.0.0') }}
                        </span>
                    </div>
                </div>

                @if ($child)
                    <div class="pt-3 mt-1 space-y-1.5 border-t border-slate-100">
                        @if ($isLocked)
                            <button
                                type="button"
                                disabled
                                class="w-full el-btn border border-slate-200 bg-slate-100 text-slate-500 cursor-not-allowed"
                            >
                                {{ $isExhausted ? 'Kuota Percobaan Habis' : 'Tenggat Berakhir' }}
                            </button>
                            <p class="text-[11px] leading-4 text-rose-700">
                                Hubungi <strong>{{ $assignerName }}</strong> atau HR untuk {{ $isExhausted ? 'tambahan percobaan' : 'perpanjangan' }}.
                            </p>
                        @else
                            <a
                                href="{{ route('e-learning-karyawan.learn.module', $child) }}"
                                class="w-full el-btn {{ $childStatus === 'passed' ? 'el-btn-secondary' : 'el-btn-primary' }}"
                            >
                                {{ $actionLabel }}
                            </a>
                        @endif
                    </div>
                @endif
            </article>
        @endforeach
    </div>
@endif
