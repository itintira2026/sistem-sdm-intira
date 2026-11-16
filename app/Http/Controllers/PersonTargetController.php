<?php

namespace App\Http\Controllers;

use App\Exports\ReportTargetTemplateExport;
use App\Imports\PersonTargetImport;
use App\Services\PersonTargetService;
use App\Services\ReportTemplateService;
use App\Services\Target\TargetRowParser;
use App\Services\UserTemplateService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Maatwebsite\Excel\Facades\Excel;

class PersonTargetController extends Controller
{
    private const KINDS = ['staff' => 'Staff', 'kadiv' => 'Kadiv'];

    public function __construct(
        private UserTemplateService $users,
        private PersonTargetService $targets,
        private ReportTemplateService $templates,
    ) {}

    public function index(Request $request)
    {
        [$kind, $month, $subjects] = $this->context($request);
        $columns = $this->targets->columnsByUser($this->targets->itemsByUser($subjects, $month));

        return view('person-targets.index', [
            'kinds' => collect($this->users->kindsFor(Auth::user()))
                ->mapWithKeys(fn ($k) => [$k => self::KINDS[$k]])->all(),
            'kind' => $kind,
            'month' => $month,
            'subjects' => $subjects,
            'templateStatuses' => \App\Support\KpiTemplateStatus::forPeople($subjects, $month),
            'columns' => $columns,
            'headers' => $this->targets->unionHeaders($columns),
            'completeness' => $this->targets->completeness($columns, $month),
            'editable' => $this->templates->isMonthEditable(Auth::user(), $month),
        ]);
    }

    public function template(Request $request)
    {
        [$kind, $month, $subjects] = $this->context($request);
        $columns = $this->targets->columnsByUser($this->targets->itemsByUser($subjects, $month));

        if (empty($columns)) {
            return $this->back($kind, $month)->with('error', 'Belum ada item yang perlu diupload di template bulan ini.');
        }

        [$headings, $rows] = $this->targets->templateSheet($subjects, $columns, $month);

        return Excel::download(
            new ReportTargetTemplateExport($headings, $rows),
            \App\Support\KpiTemplateFilename::make($kind, $subjects->filter(fn ($u) => ! empty($columns[$u->id]))->map(fn ($u) => $u->division?->name)->all(), 'user', $month)
        );
    }

    public function import(Request $request)
    {
        [$kind, $month, $subjects] = $this->context($request);
        app(\App\Services\KpiCompositionService::class)->assertEditable($month);

        if (! $this->templates->isMonthEditable(Auth::user(), $month)) {
            return $this->back($kind, $month)->with('error', 'Target bulan yang sudah lewat hanya bisa diubah superadmin.');
        }

        $request->validate([
            'file' => 'required|file|mimes:xlsx,xls,csv|max:5120',
        ], [
            'file.required' => 'File wajib diupload.',
            'file.mimes' => 'File harus berformat Excel (.xlsx/.xls) atau CSV.',
            'file.max' => 'Ukuran file maksimal 5MB.',
        ]);

        $columns = $this->targets->columnsByUser($this->targets->itemsByUser($subjects, $month));

        if (empty($columns)) {
            return $this->back($kind, $month)->with('error', 'Belum ada item yang perlu diupload di template bulan ini.');
        }

        $import = new PersonTargetImport(
            Auth::id(),
            $month,
            $subjects->keyBy(fn ($u) => strtolower($u->username)),
            $columns,
            $this->targets->unionHeaders($columns),
            new TargetRowParser
        );

        Excel::import($import, $request->file('file'));

        if ($import->headerErrors) {
            return $this->back($kind, $month)->withErrors($import->headerErrors);
        }

        return $this->back($kind, $month)
            ->with('success', "{$import->successCount} baris berhasil disimpan, {$import->failCount} baris gagal.")
            ->with('importResults', $import->results);
    }

    /** @return array{0:string,1:Carbon,2:Collection} */
    private function context(Request $request): array
    {
        $viewer = Auth::user();
        $kinds = $this->users->kindsFor($viewer);

        abort_if(empty($kinds), 403, 'Anda tidak memiliki orang yang targetnya dapat Anda upload.');

        $kind = in_array($request->input('kind'), $kinds, true) ? $request->input('kind') : $kinds[0];

        return [$kind, $this->templates->month($request->input('month')), $this->users->subjects($viewer, $kind)];
    }

    private function back(string $kind, Carbon $month)
    {
        return redirect()->route('person-targets.index', ['kind' => $kind, 'month' => $month->format('Y-m')]);
    }
}
