<?php

namespace App\Services;

use App\Models\Branch;
use App\Models\PeriodWorkingDay;
use App\Models\ReportField;
use App\Models\ReportTemplateItem;
use App\Models\RoleDailyReport;
use App\Models\RoleDailyReportAttachment;
use App\Models\RoleDailyReportEntry;
use App\Models\User;
use App\Services\Daily\AttendanceCalculator;
use App\Services\Daily\ImageSanitizer;
use App\Services\Daily\ReportDayResolver;
use App\Services\Daily\UploadPolicy;
use Carbon\Carbon;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Throwable;

class RoleDailyReportService
{
    private const SUPPORTED_TYPES = ['number', 'checkbox', 'text', 'file'];

    public function __construct(
        private KpiOrgService $org,
        private ReportDayResolver $days,
        private AttendanceCalculator $attendance,
        private ImageSanitizer $images,
    ) {}

    /** korwil | manager (AM) | null. Korwil juga punya role manager, jadi korwil dicek lebih dulu. */
    public function roleKey(User $user): ?string
    {
        foreach (['korwil', 'manager', 'kadiv', 'staff'] as $role) {
            if ($user->hasRole($role)) {
                return $role;
            }
        }

        return null;
    }

    /** AM dan Korwil memakai template role, Kadiv dan Staff memakai template per orang. */
    public function templateSubjectKey(User $user): ?string
    {
        $key = $this->roleKey($user);

        return match ($key) {
            'korwil', 'manager' => "role:{$key}",
            'kadiv', 'staff'    => "user:{$user->id}",
            default             => null,
        };
    }
    public function timezoneFor(User $user): string
    {
        $branchId = $this->org->managedBranchIds($user)[0] ?? null;
        $tz = $branchId ? Branch::find($branchId)?->timezone : null;

        if ($tz && str_contains($tz, '/')) {
            return $tz;
        }

        return config("daily_report_fo.timezones.{$tz}")
            ?? config('daily_report_fo.daily_report.default_timezone', 'Asia/Makassar');
    }

    public function today(User $user, ?Carbon $now = null): string
    {
        return $this->days->localDate($now ?? now(), $this->timezoneFor($user));
    }

    /** Item template aktif bulan itu yang bersumber 'daily' dan tipenya didukung form. */
    public function fieldsFor(User $user, string $date): Collection
    {
        $subjectKey = $this->templateSubjectKey($user);

        if (! $subjectKey) {
            return collect();
        }

        $month = Carbon::parse($date)->startOfMonth();

        return ReportTemplateItem::forSubject($subjectKey)->forMonth($month)
            ->whereNotNull('activated_at')
            ->whereHas('field', fn($q) => $q
                ->where('input_source', 'daily')
                ->where('is_active', true)
                ->whereIn('input_type', self::SUPPORTED_TYPES))
            ->with('field.category')
            ->get()
            ->sort(fn($a, $b) => [$a->field->category->order ?? 0, $a->field->order, $a->id]
                <=> [$b->field->category->order ?? 0, $b->field->order, $b->id])
            ->values();
    }

    public function reportFor(User $user, string $date): ?RoleDailyReport
    {
        return RoleDailyReport::with(['entries', 'attachments'])
            ->where('user_id', $user->id)
            ->where('report_date', $date)
            ->first();
    }

    public function fileKind(ReportField $field): string
    {
        $kind = ($field->validation_rules ?? [])['kind'] ?? 'any';

        return in_array($kind, ['any', 'image', 'document'], true) ? $kind : 'any';
    }

    /** @return array{0:array,1:array} [rules, messages] */
    public function rules(Collection $items): array
    {
        $rules = ['keterangan' => 'nullable|string|max:1000'];
        $messages = [];

        foreach ($items as $item) {
            $f = $item->field;
            $name = "field_{$f->id}";

            switch ($f->input_type) {
                case 'number':
                    $rules[$name] = ($f->is_required ? 'required' : 'nullable') . '|numeric|min:0';

                    if ($f->is_required) {
                        $messages["{$name}.required"] = "{$f->name} wajib diisi (isi 0 jika tidak ada).";
                    }
                    break;

                case 'checkbox':
                    $rules[$name] = 'nullable|boolean';
                    break;

                case 'text':
                    $rules[$name] = ($f->is_required ? 'required' : 'nullable') . '|string|max:1000';

                    if ($f->is_required) {
                        $messages["{$name}.required"] = "{$f->name} wajib diisi.";
                    }
                    break;
            }
        }

        return [$rules, $messages];
    }

    /**
     * Menyimpan laporan hari ini. Semua atau tidak sama sekali.
     *
     * @param array<int,array<int,UploadedFile>> $filesByField
     * @return array{ok:bool,errors:array<int,string>}
     */
    public function save(User $user, string $date, Collection $items, array $input, array $filesByField): array
    {
        $policy = $this->policy();
        $report = $this->reportFor($user, $date);
        $reportCount = $report ? $report->attachments->count() : 0;
        $errors = [];
        $plan = [];

        foreach ($items as $item) {
            $field = $item->field;

            if ($field->input_type !== 'file') {
                continue;
            }

            $existing = $report ? $report->attachments->where('field_id', $field->id)->count() : 0;
            $new = array_values(array_filter($filesByField[$field->id] ?? [], fn($f) => $f instanceof UploadedFile));

            if ($field->is_required && $existing === 0 && count($new) === 0) {
                $errors[] = "Lampiran {$field->name} wajib diisi.";
                continue;
            }

            if (! $new) {
                continue;
            }

            if ($message = $policy->withinLimits($existing, $reportCount, count($new))) {
                $errors[] = "{$field->name}: {$message}";
                continue;
            }

            $reportCount += count($new);
            $kind = $this->fileKind($field);

            foreach ($new as $file) {
                $label = "{$field->name} ({$file->getClientOriginalName()})";

                if (! $file->isValid()) {
                    $errors[] = "{$label}: unggahan gagal, kemungkinan file terlalu besar.";
                    continue;
                }

                $mime = (string) $file->getMimeType();
                $size = (int) $file->getSize();

                if ($message = $policy->check($file->getClientOriginalName(), $mime, $size, $kind)) {
                    $errors[] = "{$label}: {$message}";
                    continue;
                }

                $ext = $policy->extension($file->getClientOriginalName());
                $entry = [
                    'field_id' => $field->id,
                    'original' => $policy->sanitizeName($file->getClientOriginalName()),
                    'mime'     => $mime,
                    'ext'      => $ext,
                    'size'     => $size,
                    'file'     => $file,
                    'data'     => null,
                ];

                if ($policy->kind($ext) === 'image') {
                    $clean = $this->images->clean($file->getRealPath(), $mime);

                    if (! $clean) {
                        $errors[] = "{$label}: gambar tidak dapat diproses atau rusak.";
                        continue;
                    }

                    $entry['data'] = $clean['data'];
                    $entry['mime'] = $clean['mime'];
                    $entry['ext'] = $clean['ext'];
                    $entry['size'] = strlen($clean['data']);
                }

                $plan[] = $entry;
            }
        }

        if ($errors) {
            return ['ok' => false, 'errors' => $errors];
        }

        $disk = config('daily_report_fo.daily_report.attachments.disk', 'local');
        $stored = [];

        try {
            DB::transaction(function () use ($user, $date, $items, $input, $plan, $policy, $disk, &$stored) {
                $report = RoleDailyReport::firstOrNew(['user_id' => $user->id, 'report_date' => $date]);
                $keterangan = trim((string) ($input['keterangan'] ?? ''));

                $report->branch_id = $this->org->managedBranchIds($user)[0] ?? null;
                $report->keterangan = $keterangan === '' ? null : $keterangan;
                $report->saved_at = $report->saved_at ?? now();
                $report->last_edited_by = $user->id;
                $report->save();

                foreach ($items as $item) {
                    $this->saveEntry($report, $item->field, $input);
                }

                $dir = trim(config('daily_report_fo.daily_report.attachments.directory', 'role-daily-reports'), '/')
                    . "/{$report->id}";

                foreach ($plan as $p) {
                    $name = $policy->storedName($p['ext']);
                    $path = "{$dir}/{$name}";

                    if ($p['data'] !== null) {
                        Storage::disk($disk)->put($path, $p['data']);
                    } else {
                        Storage::disk($disk)->putFileAs($dir, $p['file'], $name);
                    }

                    $stored[] = [$disk, $path];

                    RoleDailyReportAttachment::create([
                        'role_daily_report_id' => $report->id,
                        'field_id'             => $p['field_id'],
                        'disk'                 => $disk,
                        'file_path'            => $path,
                        'original_name'        => $p['original'],
                        'mime'                 => $p['mime'],
                        'size'                 => $p['size'],
                        'uploaded_by'          => $user->id,
                    ]);
                }
            });
        } catch (Throwable $e) {
            foreach ($stored as [$d, $p]) {
                Storage::disk($d)->delete($p);
            }

            throw $e;
        }

        return ['ok' => true, 'errors' => []];
    }

    /** Menghapus lampiran. Hanya pemilik, hanya di hari yang sama. Mengembalikan pesan error atau null. */
    public function deleteAttachment(User $user, RoleDailyReportAttachment $attachment): ?string
    {
        $report = $attachment->report;

        if (! $report || (int) $report->user_id !== (int) $user->id) {
            return 'Lampiran ini bukan milik Anda.';
        }

        if (! $this->days->canEdit($report->report_date->toDateString(), now(), $this->timezoneFor($user))) {
            return 'Lampiran hanya bisa dihapus di hari yang sama.';
        }

        $attachment->delete();

        return null;
    }

    /** Kepatuhan bulan berjalan: hari ada laporan / hari kerja yang sudah lewat. */
    public function attendance(User $user): array
    {
        $today = $this->today($user);
        $start = Carbon::parse($today)->startOfMonth();
        $end = $start->copy()->endOfMonth();

        $workdays = PeriodWorkingDay::whereBetween('tanggal', [$start->toDateString(), $end->toDateString()])
            ->pluck('tanggal')->map(fn($d) => $d->format('Y-m-d'))->all();

        $dates = RoleDailyReport::where('user_id', $user->id)
            ->whereBetween('report_date', [$start->toDateString(), $end->toDateString()])
            ->get()->map(fn($r) => $r->report_date->format('Y-m-d'))->all();

        return $this->attendance->compute($workdays, $dates, $today);
    }

    private function saveEntry(RoleDailyReport $report, ReportField $field, array $input): void
    {
        if ($field->input_type === 'file') {
            return;
        }

        $name = "field_{$field->id}";
        $match = ['role_daily_report_id' => $report->id, 'field_id' => $field->id, 'branch_key' => 0];

        if ($field->input_type === 'checkbox') {
            RoleDailyReportEntry::updateOrCreate($match, [
                'branch_id'     => null,
                'value_boolean' => filter_var($input[$name] ?? false, FILTER_VALIDATE_BOOLEAN),
            ]);

            return;
        }

        $raw = $input[$name] ?? null;
        $value = is_string($raw) ? trim($raw) : $raw;

        if ($value === null || $value === '') {
            RoleDailyReportEntry::where($match)->delete();

            return;
        }

        RoleDailyReportEntry::updateOrCreate($match, [
            'branch_id'    => null,
            'value_number' => $field->input_type === 'number' ? (float) $value : null,
            'value_text'   => $field->input_type === 'text' ? (string) $value : null,
        ]);
    }

    private function policy(): UploadPolicy
    {
        return new UploadPolicy(config('daily_report_fo.daily_report.attachments'));
    }
}
