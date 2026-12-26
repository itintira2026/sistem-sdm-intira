<?php

namespace App\Exports\ELearning;

use App\Models\ELearning\ELearningModule;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithDrawings;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Worksheet\Drawing;

class QuestionBankExcelExport implements FromArray, ShouldAutoSize, WithHeadings, WithDrawings, WithEvents
{
    public function __construct(
        private readonly ELearningModule $module
    ) {}

    public function headings(): array
    {
        return QuestionBankTemplateExport::HEADINGS;
    }

    public function array(): array
    {
        $rows = [];
        $assessments = $this->module->assessments()
            ->where('is_active', true)
            ->orderByRaw("CASE WHEN type = 'pre_test' THEN 0 ELSE 1 END")
            ->with(['activeQuestions.options'])
            ->get();

        $letters = ['A', 'B', 'C', 'D'];

        foreach ($assessments as $assessment) {
            foreach ($assessment->activeQuestions as $question) {
                $options = $question->options->values();
                $correctLetter = '';

                if ($question->question_type === 'multiple_choice') {
                    foreach ($options as $idx => $opt) {
                        if ($opt->is_correct && isset($letters[$idx])) {
                            $correctLetter = $letters[$idx];
                            break;
                        }
                    }
                }

                $rows[] = [
                    $assessment->type,
                    $question->question_type,
                    $question->question_text,
                    $question->points,
                    $options->get(0)?->option_text ?? '',
                    $options->get(1)?->option_text ?? '',
                    $options->get(2)?->option_text ?? '',
                    $options->get(3)?->option_text ?? '',
                    $correctLetter,
                    $question->grading_guide ?? '',
                ];
            }
        }

        return $rows;
    }

    public function drawings(): array
    {
        $path = public_path('assets/logo-kspps.png');
        if (! is_file($path)) {
            return [];
        }

        $drawing = new Drawing();
        $drawing->setName('KSPP Syariah Intira');
        $drawing->setDescription('KSPP Syariah Intira — Inovasi Pasti Nusantara');
        $drawing->setPath($path);
        $drawing->setHeight(42);
        $drawing->setCoordinates('L1');

        return [$drawing];
    }

    public function registerEvents(): array
    {
        return [AfterSheet::class => function (AfterSheet $event): void {
            $sheet = $event->sheet->getDelegate();
            $sheet->setCellValue('L4', 'KSPP Syariah Intira');
            $sheet->setCellValue('L5', 'Inovasi Pasti Nusantara');
            $sheet->getStyle('L4:L5')->getFont()->setBold(true)->getColor()->setRGB('0B6B2E');
            $sheet->getColumnDimension('L')->setWidth(32);
        }];
    }
}
