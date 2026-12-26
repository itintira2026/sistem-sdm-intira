<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Bank Soal - {{ $module->title }}</title>
    <style>
        body { font-family: DejaVu Sans, sans-serif; font-size: 11px; color: #1e293b; line-height: 1.5; }
        .header { border-bottom: 2px solid #0B6B2E; padding-bottom: 10px; margin-bottom: 16px; }
        .brand { color: #0B6B2E; font-size: 12px; font-weight: bold; margin: 0 0 2px; }
        .brand-tagline { color: #6A6A5C; font-size: 9px; letter-spacing: 1px; margin: 0 0 8px; }
        .title { font-size: 16px; font-weight: bold; color: #0f172a; margin: 0 0 4px 0; }
        .meta { font-size: 10px; color: #475569; margin: 0; }
        .section-title { background: #f0fdfa; border-left: 4px solid #0f766e; padding: 6px 10px; font-size: 12px; font-weight: bold; color: #115e59; margin: 16px 0 10px 0; }
        .q-card { border: 1px solid #cbd5e1; border-radius: 6px; padding: 10px; margin-bottom: 10px; page-break-inside: avoid; }
        .q-head { font-weight: bold; margin-bottom: 6px; color: #0f172a; }
        .q-badge { display: inline-block; background: #f1f5f9; color: #334155; padding: 1px 6px; border-radius: 4px; font-size: 9px; margin-right: 6px; }
        .opt { margin: 2px 0 2px 14px; }
        .opt-correct { font-weight: bold; color: #047857; }
        .rubric { margin-top: 6px; padding: 6px 8px; background: #f8fafc; border-left: 2px solid #94a3b8; font-size: 10px; color: #475569; }
        .empty { color: #64748b; font-style: italic; }
    </style>
</head>
<body>
    <div class="header">
        @if (is_file(public_path('assets/logo-kspps.png')))
            <img src="{{ public_path('assets/logo-kspps.png') }}" alt="KSPP Syariah Intira" style="height: 42px; width: auto;">
        @endif
        <p class="brand">KSPP Syariah Intira</p>
        <p class="brand-tagline">INOVASI PASTI NUSANTARA</p>
        <h1 class="title">Bank Soal: {{ $module->title }}</h1>
        <p class="meta">
            Versi: v{{ $module->version_label }} |
            Tipe Materi: {{ strtoupper(str_replace('_', ' ', $module->content_type)) }} |
            Divisi Pemilik: {{ $module->ownerDivision?->name ?? 'Lintas Divisi' }} |
            Dicetak: {{ now()->format('d/m/Y H:i') }}
        </p>
    </div>

    @forelse ($assessments as $assessment)
        <div class="section-title">
            {{ $assessment->type === 'pre_test' ? 'PRE-TEST (Baseline)' : 'POST-TEST (Kelulusan)' }}
            — {{ $assessment->activeQuestions->count() }} Soal
            @if ($assessment->type === 'post_test')
                | KKM: {{ $assessment->passing_grade ?? 80 }} | Maks. Percobaan: {{ $assessment->max_attempts === 0 ? 'Tak Terbatas' : $assessment->max_attempts . 'x' }}
            @endif
        </div>

        @forelse ($assessment->activeQuestions as $index => $question)
            <div class="q-card">
                <div class="q-head">
                    <span class="q-badge">{{ strtoupper(str_replace('_', ' ', $question->question_type)) }}</span>
                    <span class="q-badge">{{ $question->points }} Poin</span>
                    {{ $index + 1 }}. {{ $question->question_text }}
                </div>

                @if ($question->question_type === 'multiple_choice')
                    @php $letters = ['A', 'B', 'C', 'D', 'E', 'F']; @endphp
                    @foreach ($question->options as $oIdx => $opt)
                        <div class="opt {{ $opt->is_correct ? 'opt-correct' : '' }}">
                            {{ $letters[$oIdx] ?? ($oIdx + 1) }}. {{ $opt->option_text }}
                            @if ($opt->is_correct) [JAWABAN BENAR] @endif
                        </div>
                    @endforeach
                @elseif ($question->grading_guide)
                    <div class="rubric">
                        <strong>Panduan Penilaian:</strong> {{ $question->grading_guide }}
                    </div>
                @endif
            </div>
        @empty
            <p class="empty">Belum ada soal aktif pada sesi tes ini.</p>
        @endforelse
    @empty
        <p class="empty">Modul ini belum memiliki soal tes.</p>
    @endforelse
</body>
</html>
