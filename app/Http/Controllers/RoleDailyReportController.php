<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\BranchUser;
use App\Models\RoleDailyReport;
use App\Models\RoleDailyReportAttachment;
use App\Services\Daily\ReportDayResolver;
use App\Services\RoleDailyReportAccess;
use App\Services\RoleDailyReportService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;

class RoleDailyReportController extends Controller
{
    // private const ROLES = ['manager' => 'AM', 'korwil' => 'Korwil'];
    private const ROLES = ['manager' => 'AM', 'korwil' => 'Korwil', 'kadiv' => 'Kadiv', 'staff' => 'Staff'];

    public function __construct(
        private RoleDailyReportService $service,
        private RoleDailyReportAccess $access,
        private ReportDayResolver $days,
    ) {}

    public function form()
    {
        $user = Auth::user();
        abort_unless($this->service->roleKey($user), 403);

        $tz = $this->service->timezoneFor($user);
        $today = $this->service->today($user);
        $report = $this->service->reportFor($user, $today);

        return view('role-daily.form', [
            'tz'          => $tz,
            'today'       => Carbon::parse($today),
            'items'       => $this->service->fieldsFor($user, $today),
            'report'      => $report,
            'entries'     => $report ? $report->entries->keyBy('field_id') : collect(),
            'secondsLeft' => $this->days->secondsUntilClose(now(), $tz),
            'attendance'  => $this->service->attendance($user),
            'fileKind'    => fn($field) => $this->service->fileKind($field),
        ]);
    }

    public function save(Request $request)
    {
        $user = Auth::user();
        abort_unless($this->service->roleKey($user), 403);

        $today = $this->service->today($user);
        $items = $this->service->fieldsFor($user, $today);

        [$rules, $messages] = $this->service->rules($items);
        $request->validate($rules, $messages);

        $files = [];

        foreach ($items as $item) {
            if ($item->field->input_type === 'file') {
                $files[$item->field_id] = Arr::wrap($request->file("file_{$item->field_id}"));
            }
        }

        $result = $this->service->save($user, $today, $items, $request->input(), $files);

        if (! $result['ok']) {
            return back()->withInput()->withErrors($result['errors']);
        }

        return redirect()->route('role-daily.form')
            ->with('success', 'Laporan hari ini tersimpan. Anda masih bisa mengubahnya sampai pukul 00:00.');
    }

    public function destroyAttachment(RoleDailyReportAttachment $attachment)
    {
        $error = $this->service->deleteAttachment(Auth::user(), $attachment);

        return redirect()->route('role-daily.form')
            ->with($error ? 'error' : 'success', $error ?? 'Lampiran dihapus.');
    }

    /** Membuka lampiran lewat pengecekan hak akses. Tidak ada tautan terbuka. */
    public function attachment(RoleDailyReportAttachment $attachment)
    {
        $owner = $attachment->report()->with('user')->firstOrFail()->user;

        abort_unless($owner && $this->access->canView(Auth::user(), $owner), 403);

        $disk = Storage::disk($attachment->disk ?: 'local');
        abort_unless($disk->exists($attachment->file_path), 404);

        $inline = $attachment->isImage();

        return $disk->response(
            $attachment->file_path,
            $attachment->original_name,
            [
                'Content-Type'            => $inline ? $attachment->mime : 'application/octet-stream',
                'X-Content-Type-Options'  => 'nosniff',
                'Content-Security-Policy' => "default-src 'none'; sandbox",
                'Cache-Control'           => 'private, no-store',
            ],
            $inline ? 'inline' : 'attachment'
        );
    }

    public function overview(Request $request)
    {
        $request->validate([
            'role' => 'nullable|in:manager,korwil,kadiv,staff',
            'date' => 'nullable|date',
        ]);

        $viewer = Auth::user();
        $role = $request->input('role') ?: $this->firstRoleWithOwners($viewer);
        $date = Carbon::parse($request->input(
            'date',
            now()->setTimezone(config('daily_report_fo.daily_report.default_timezone'))->toDateString()
        ))->toDateString();

        $owners = $this->access->ownersFor($viewer, $role);
        $ownerIds = $owners->pluck('id');

        $reports = RoleDailyReport::with(['entries.field', 'attachments'])
            ->whereIn('user_id', $ownerIds)
            ->where('report_date', $date)
            ->get()
            ->keyBy('user_id');

        if (in_array($role, ['kadiv', 'staff'], true)) {
            $branches = $owners->mapWithKeys(fn($o) => [$o->id => $o->division?->name ?? '-']);
        } else {
            $branchNames = Branch::pluck('name', 'id');
            $branches = BranchUser::whereIn('user_id', $ownerIds)
                ->where('is_active', true)->where('is_manager', true)
                ->get()->groupBy('user_id')
                ->map(fn($rows) => $rows->pluck('branch_id')->map(fn($id) => $branchNames[$id] ?? '-')->implode(', '));
        }

        return view('role-daily.overview', [
            'roles'    => self::ROLES,
            'role'     => $role,
            'date'     => $date,
            'owners'   => $owners,
            'reports'  => $reports,
            'branches' => $branches,
            'reported' => $reports->count(),
        ]);
    }

    private function firstRoleWithOwners($viewer): string
    {
        foreach (array_keys(self::ROLES) as $role) {
            if ($this->access->ownersFor($viewer, $role)->isNotEmpty()) {
                return $role;
            }
        }

        return 'manager';
    }
}
