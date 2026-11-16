<?php

namespace App\Http\Controllers;

use App\Models\Division;
use App\Models\ReportCategory;
use App\Models\ReportField;
use App\Models\ReportTarget;
use App\Models\ReportTemplateItem;
use App\Models\RoleDailyReportAttachment;
use App\Models\RoleDailyReportEntry;
use App\Models\ValidationAction;
use App\Services\Template\FieldOwnership;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class MasterDataController extends Controller
{
    // =========================================================
    // MIDDLEWARE — superadmin & marketing saja
    // =========================================================

    // public function __construct()
    // {
    //     $this->middleware(function ($request, $next) {
    //         if (! auth()->user()->hasAnyRole(['superadmin', 'marketing'])) {
    //             abort(403, 'Anda tidak memiliki akses ke halaman ini.');
    //         }
    //         return $next($request);
    //     });
    // }

    // =========================================================
    // KATEGORI LAPORAN
    // =========================================================

    public function categoriesIndex()
    {
        $categories = ReportCategory::orderBy('order')->get();

        return view('master.categories.index', compact('categories'));
    }

    public function categoriesStore(Request $request)
    {
        $validated = $request->validate([
            'name'      => 'required|string|max:100',
            'code'      => 'required|string|max:50|unique:report_categories,code|alpha_dash',
            'order'     => 'nullable|integer|min:0',
            'is_active' => 'nullable|boolean',
        ], [
            'code.unique'     => 'Kode kategori sudah digunakan.',
            'code.alpha_dash' => 'Kode hanya boleh huruf, angka, strip, dan underscore.',
        ]);

        ReportCategory::create([
            'name'      => $validated['name'],
            'code'      => $validated['code'],
            'order'     => $validated['order'] ?? 0,
            'is_active' => $request->has('is_active'),
        ]);

        return back()->with('success', 'Kategori berhasil ditambahkan.');
    }

    public function categoriesUpdate(Request $request, ReportCategory $category)
    {
        $validated = $request->validate([
            'name'      => 'required|string|max:100',
            'code'      => 'required|string|max:50|alpha_dash|unique:report_categories,code,' . $category->id,
            'order'     => 'nullable|integer|min:0',
            'is_active' => 'nullable|boolean',
        ]);

        $category->update([
            'name'      => $validated['name'],
            'code'      => $validated['code'],
            'order'     => $validated['order'] ?? $category->order,
            'is_active' => $request->has('is_active'),
        ]);

        return back()->with('success', 'Kategori berhasil diperbarui.');
    }

    public function categoriesDestroy(ReportCategory $category)
    {
        if ($category->fields()->count() > 0) {
            return back()->with('error', 'Kategori tidak bisa dihapus karena masih memiliki field.');
        }

        $category->delete();

        return back()->with('success', 'Kategori berhasil dihapus.');
    }

    // =========================================================
    // FIELD LAPORAN
    // =========================================================

    // public function fieldsIndex()
    // {
    //     $fields = ReportField::with('category')->withCount('details')->orderBy('order')->get();
    //     $categories = ReportCategory::active()->ordered()->get();
    //     $inputTypes = config('daily_report_fo.input_types', []);
    //     // dd($fields);

    //     return view('master.fields.index', compact('fields', 'categories', 'inputTypes'));
    // }

    // public function fieldsStore(Request $request)
    // {
    //     // dd($request->all());
    //     $validated = $request->validate([
    //         'name'               => 'required|string|max:150',
    //         'code'               => 'required|string|max:50|unique:report_fields,code|alpha_dash',
    //         'category_id'        => 'required|exists:report_categories,id',
    //         'input_type'         => 'required|in:' . implode(',', array_keys(config('daily_report_fo.input_types', []))),
    //         'is_required'        => 'nullable|boolean',
    //         'is_active'          => 'nullable|boolean',
    //         'order'              => 'nullable|integer|min:0',
    //         'help_text'        => 'nullable|string|max:255',
    //         'level'          => 'nullable|in:user,branch',
    //         'collect_mode'   => 'nullable|in:sum,latest',
    //         'formula'        => 'nullable|in:' . implode(',', array_keys(config('daily_report_fo.formulas', []))),
    //         'direction'      => 'nullable|in:higher_better,lower_better',
    //         'score_division' => 'nullable|in:' . implode(',', array_keys(config('daily_report_fo.score_divisions', []))),
    //         'input_source'   => 'nullable|in:' . implode(',', array_keys(config('daily_report_fo.input_sources', []))),
    //         'file_kind'      => 'nullable|in:any,image,document',
    //     ], [
    //         'code.unique'     => 'Kode field sudah digunakan.',
    //         'code.alpha_dash' => 'Kode hanya boleh huruf, angka, strip, dan underscore.',
    //     ]);

    //     if (($validated['input_type'] ?? null) === 'file' && ($validated['input_source'] ?? 'form') !== 'daily') {
    //         return back()->withInput()->with('error', 'Tipe Lampiran hanya boleh dengan Sumber Nilai "Diisi di laporan harian".');
    //     }

    //     $created = ReportField::create([
    //         'name'        => $validated['name'],
    //         'code'        => $validated['code'],
    //         'category_id' => $validated['category_id'],
    //         'input_type'  => $validated['input_type'],
    //         'is_required' => $request->has('is_required'),
    //         'is_active'   => $request->has('is_active'),
    //         'order'       => $validated['order'] ?? 0,
    //         'help_text' => $validated['help_text'] ?? null,
    //         'level'          => $validated['level'] ?? 'user',
    //         'collect_mode'   => $validated['collect_mode'] ?? 'sum',
    //         'formula'        => $validated['formula'] ?? null,
    //         'direction'      => $validated['direction'] ?? 'higher_better',
    //         'score_division' => $validated['score_division'] ?? null,
    //         'input_source'   => $validated['input_source'] ?? 'form',
    //     ]);
    //     if ($created->input_type === 'file') {
    //         $created->update(['validation_rules' => ['kind' => $validated['file_kind'] ?? 'any']]);
    //     }

    //     return back()->with('success', 'Field berhasil ditambahkan.');
    // }

    // public function fieldsUpdate(Request $request, ReportField $field)
    // {
    //     $validated = $request->validate([
    //         'name'               => 'required|string|max:150',
    //         'code'               => 'required|string|max:50|alpha_dash|unique:report_fields,code,' . $field->id,
    //         'category_id'        => 'required|exists:report_categories,id',
    //         'input_type'         => 'required|in:' . implode(',', array_keys(config('daily_report_fo.input_types', []))),
    //         'is_required'        => 'nullable|boolean',
    //         'is_active'          => 'nullable|boolean',
    //         'order'              => 'nullable|integer|min:0',
    //         'help_text'        => 'nullable|string|max:255',
    //         'level'          => 'nullable|in:user,branch',
    //         'collect_mode'   => 'nullable|in:sum,latest',
    //         'formula'        => 'nullable|in:' . implode(',', array_keys(config('daily_report_fo.formulas', []))),
    //         'direction'      => 'nullable|in:higher_better,lower_better',
    //         'score_division' => 'nullable|in:' . implode(',', array_keys(config('daily_report_fo.score_divisions', []))),
    //         'input_source'   => 'nullable|in:' . implode(',', array_keys(config('daily_report_fo.input_sources', []))),
    //         'file_kind'      => 'nullable|in:any,image,document',
    //     ]);

    //     if (($validated['input_type'] ?? null) === 'file' && ($validated['input_source'] ?? 'form') !== 'daily') {
    //         return back()->withInput()->with('error', 'Tipe Lampiran hanya boleh dengan Sumber Nilai "Diisi di laporan harian".');
    //     }

    //     $hasData = $field->details()->exists()
    //         || \App\Models\ReportTarget::where('field_id', $field->id)->exists()
    //         || \App\Models\RoleDailyReportEntry::where('field_id', $field->id)->exists()
    //         || \App\Models\RoleDailyReportAttachment::where('field_id', $field->id)->exists();

    //     if (
    //         $hasData
    //         && ($validated['code'] !== $field->code
    //             || $validated['input_type'] !== $field->input_type
    //             || ($validated['level'] ?? $field->level) !== $field->level
    //             || ($validated['collect_mode'] ?? $field->collect_mode) !== $field->collect_mode
    //             || ($validated['input_source'] ?? $field->input_source) !== $field->input_source)
    //     ) {
    //         return back()->withInput()->with(
    //             'error',
    //             'Kode dan tipe input tidak bisa diubah karena field ini sudah punya data laporan. '
    //                 . 'Nonaktifkan field ini dan buat field baru.'
    //         );
    //     }

    //     $field->update([
    //         'name'        => $validated['name'],
    //         'code'        => $validated['code'],
    //         'category_id' => $validated['category_id'],
    //         'input_type'  => $validated['input_type'],
    //         'is_required' => $request->has('is_required'),
    //         'is_active'   => $request->has('is_active'),
    //         'order'       => $validated['order'] ?? $field->order,
    //         'help_text' => $validated['help_text'] ?? null,
    //         'level'          => $validated['level'] ?? $field->level,
    //         'collect_mode'   => $validated['collect_mode'] ?? $field->collect_mode,
    //         'formula'        => $validated['formula'] ?? null,
    //         'direction'      => $validated['direction'] ?? $field->direction,
    //         'score_division' => $validated['score_division'] ?? null,
    //         'input_source'   => $validated['input_source'] ?? $field->input_source,
    //     ]);

    //     if ($field->input_type === 'file') {
    //         $field->update(['validation_rules' => ['kind' => $validated['file_kind'] ?? 'any']]);
    //     }

    //     return back()->with('success', 'Field berhasil diperbarui.');
    // }

    // public function fieldsDestroy(ReportField $field)
    // {
    //     if ($field->details()->count() > 0) {
    //         return back()->with('error', 'Field tidak bisa dihapus karena sudah memiliki data laporan.');
    //     }

    //     if (\App\Models\ReportTemplateItem::where('field_id', $field->id)->exists()) {
    //         return back()->with('error', 'Field tidak bisa dihapus karena dipakai di template laporan. Nonaktifkan saja.');
    //     }

    //     if (\App\Models\ReportTarget::where('field_id', $field->id)->exists()) {
    //         return back()->with('error', 'Field tidak bisa dihapus karena sudah punya target. Nonaktifkan saja.');
    //     }

    //     if (
    //         \App\Models\RoleDailyReportEntry::where('field_id', $field->id)->exists()
    //         || \App\Models\RoleDailyReportAttachment::where('field_id', $field->id)->exists()
    //     ) {
    //         return back()->with('error', 'Field tidak bisa dihapus karena sudah dipakai di laporan harian. Nonaktifkan saja.');
    //     }

    //     $field->delete();

    //     return back()->with('success', 'Field berhasil dihapus.');
    // }

    // =========================================================
// FIELD LAPORAN
// =========================================================

    /** @return array{0:\App\Models\User,1:bool,2:?int} [user, superadmin?, id divisi Kadiv] */
    private function actor(): array
    {
        $user = Auth::user();
        $isSuper = $user->hasRole('superadmin');

        if (! $isSuper) {
            abort_unless($user->hasRole('kadiv') && $user->division_id, 403, 'Halaman ini untuk Kadiv yang sudah memiliki divisi.');
        }

        return [$user, $isSuper, $isSuper ? null : (int) $user->division_id];
    }

    private function canManageField(ReportField $field): bool
    {
        [, $isSuper, $divisionId] = $this->actor();

        return (new FieldOwnership([], [], [], []))->canManage(
            $isSuper,
            $divisionId,
            $field->owner_division_id ? (int) $field->owner_division_id : null
        );
    }

    private function ownerRules(bool $isSuper, bool $required): array
    {
        if (! $isSuper) {
            return ['nullable'];
        }

        return [$required ? 'required' : 'nullable', function ($attribute, $value, $fail) {
            if ($value !== 'umum' && ! Division::whereKey((int) $value)->exists()) {
                $fail('Divisi pemilik tidak valid.');
            }
        }];
    }

    private function resolveOwner(Request $request, bool $isSuper, ?int $divisionId, ?int $current): ?int
    {
        if (! $isSuper) {
            return $current ?? $divisionId;
        }

        $raw = $request->input('owner_division_id');

        if ($raw === 'umum') {
            return null;
        }

        return ($raw !== null && $raw !== '') ? (int) $raw : $current;
    }

    public function fieldsIndex(Request $request)
    {
        [, $isSuper, $divisionId] = $this->actor();

        $flt = [
            'q'           => trim((string) $request->input('q', '')),
            'category_id' => (int) $request->input('category_id') ?: null,
            'source'      => in_array($request->input('source'), ['form', 'upload', 'daily'], true) ? $request->input('source') : null,
            'status'      => in_array($request->input('status'), ['active', 'inactive'], true) ? $request->input('status') : null,
            'catalog'     => in_array($request->input('catalog'), ['available', 'archived', 'all'], true) ? $request->input('catalog') : 'available',
            'data'        => in_array($request->input('data'), ['ada', 'belum'], true) ? $request->input('data') : null,
            'division'    => $isSuper ? ($request->input('division') ?: null) : null,
            'sort'        => in_array($request->input('sort'), ['name', 'active', 'newest'], true) ? $request->input('sort') : 'default',
        ];

        $query = ReportField::with(['category', 'ownerDivision'])
            ->withCount(['details', 'targets', 'dailyEntries', 'dailyAttachments', 'templateItems']);

        if ($flt['catalog'] === 'available') {
            $query->whereNull('archived_at');
        } elseif ($flt['catalog'] === 'archived') {
            $query->whereNotNull('archived_at');
        }

        if (! $isSuper) {
            $query->where(fn($q) => $q->where('owner_division_id', $divisionId)->orWhereNull('owner_division_id'));
        } elseif ($flt['division'] === 'umum') {
            $query->whereNull('owner_division_id');
        } elseif ($flt['division']) {
            $query->where('owner_division_id', (int) $flt['division']);
        }

        if ($flt['q'] !== '') {
            $term = '%' . addcslashes($flt['q'], '%_\\') . '%';
            $query->where(fn($q) => $q->where('name', 'like', $term)->orWhere('code', 'like', $term));
        }

        if ($flt['category_id']) {
            $query->where('category_id', $flt['category_id']);
        }

        if ($flt['source']) {
            $query->where('input_source', $flt['source']);
        }

        if ($flt['status']) {
            $query->where('is_active', $flt['status'] === 'active');
        }

        if ($flt['data'] === 'ada') {
            $query->where(fn($q) => $q->has('details')->orHas('targets')->orHas('dailyEntries')->orHas('dailyAttachments'));
        } elseif ($flt['data'] === 'belum') {
            $query->doesntHave('details')->doesntHave('targets')->doesntHave('dailyEntries')->doesntHave('dailyAttachments');
        }

        match ($flt['sort']) {
            'name'   => $query->orderBy('name'),
            'active' => $query->orderByDesc('is_active')->orderBy('name'),
            'newest' => $query->orderByDesc('id'),
            default  => $query->orderBy('order')->orderBy('id'),
        };

        $ownership = new FieldOwnership([], [], [], []);

        $fields = $query->get()->each(function ($f) use ($ownership, $isSuper, $divisionId) {
            $hasData = ($f->details_count + $f->targets_count + $f->daily_entries_count + $f->daily_attachments_count) > 0;

            $f->setAttribute('locked', $hasData);
            $f->setAttribute('used_in_template', $f->template_items_count > 0);
            $f->setAttribute('deletable', ! $hasData && $f->template_items_count === 0);
            $f->setAttribute('can_manage', $ownership->canManage(
                $isSuper,
                $divisionId,
                $f->owner_division_id ? (int) $f->owner_division_id : null
            ));
        });

        return view('master.fields.index', [
            'fields'     => $fields,
            'categories' => ReportCategory::active()->ordered()->get(),
            'inputTypes' => config('daily_report_fo.input_types', []),
            'divisions'  => Division::orderBy('name')->get(),
            'myDivision' => $divisionId ? Division::find($divisionId) : null,
            'isSuper'    => $isSuper,
            'filters'    => $flt,
        ]);
    }

    public function fieldsStore(Request $request)
    {
        [, $isSuper, $divisionId] = $this->actor();

        $validated = $request->validate([
            'name'              => 'required|string|max:150',
            'code'              => 'required|string|max:50|unique:report_fields,code|alpha_dash',
            // 'category_id'       => 'required|exists:report_categories,id',
            'category_id'       => 'nullable|exists:report_categories,id',
            'input_type'        => 'required|in:' . implode(',', array_keys(config('daily_report_fo.input_types', []))),
            'is_required'       => 'nullable|boolean',
            'is_active'         => 'nullable|boolean',
            'order'             => 'nullable|integer|min:0',
            'help_text'         => 'nullable|string|max:255',
            'level'             => 'nullable|in:user,branch',
            'collect_mode'      => 'nullable|in:sum,latest',
            'formula'           => 'nullable|in:' . implode(',', array_keys(config('daily_report_fo.formulas', []))),
            'direction'         => 'nullable|in:higher_better,lower_better',
            'score_division'    => 'nullable|in:' . implode(',', array_keys(config('daily_report_fo.score_divisions', []))),
            'input_source'      => 'nullable|in:' . implode(',', array_keys(config('daily_report_fo.input_sources', []))),
            'file_kind'         => 'nullable|in:any,image,document',
            'owner_division_id' => $this->ownerRules($isSuper, true),
        ], [
            'code.unique'                => 'Kode field sudah digunakan.',
            'code.alpha_dash'            => 'Kode hanya boleh huruf, angka, strip, dan underscore.',
            'owner_division_id.required' => 'Pilih divisi pemilik field.',
        ]);

        if (($validated['input_type'] ?? null) === 'file' && ($validated['input_source'] ?? 'form') !== 'daily') {
            return back()->withInput()->with('error', 'Tipe Lampiran hanya boleh dengan Sumber Nilai "Diisi di laporan harian".');
        }
        $ownerId = $this->resolveOwner($request, $isSuper, $divisionId, null);
        $categoryId = $this->resolveCategoryId(
            $validated['category_id'] ?? null ? (int) $validated['category_id'] : null,
            $ownerId
        );

        if (! $categoryId) {
            return back()->withInput()->with('error', 'Pilih kategori untuk field Umum.');
        }

        $created = ReportField::create([
            'name'              => $validated['name'],
            'code'              => $validated['code'],
            // 'category_id'       => $validated['category_id'],
            'category_id'       => $categoryId,
            'input_type'        => $validated['input_type'],
            'is_required'       => $request->has('is_required'),
            'is_active'         => $request->has('is_active'),
            'order'             => $validated['order'] ?? 0,
            'help_text'         => $validated['help_text'] ?? null,
            'level'             => $validated['level'] ?? 'user',
            'collect_mode'      => $validated['collect_mode'] ?? 'sum',
            'formula'           => $validated['formula'] ?? null,
            'direction'         => $validated['direction'] ?? 'higher_better',
            'score_division'    => $isSuper ? ($validated['score_division'] ?? null) : null,
            'input_source'      => $validated['input_source'] ?? 'form',
            'owner_division_id' => $ownerId,
        ]);

        if ($created->input_type === 'file') {
            $created->update(['validation_rules' => ['kind' => $validated['file_kind'] ?? 'any']]);
        }

        return back()->with('success', 'Field berhasil ditambahkan.');
    }

    public function fieldsUpdate(Request $request, ReportField $field)
    {
        [, $isSuper, $divisionId] = $this->actor();

        abort_unless($this->canManageField($field), 403, 'Field ini bukan milik divisi Anda.');

        $validated = $request->validate([
            'name'              => 'required|string|max:150',
            'code'              => 'required|string|max:50|alpha_dash|unique:report_fields,code,' . $field->id,
            'category_id'       => 'required|exists:report_categories,id',
            'input_type'        => 'required|in:' . implode(',', array_keys(config('daily_report_fo.input_types', []))),
            'is_required'       => 'nullable|boolean',
            'is_active'         => 'nullable|boolean',
            'order'             => 'nullable|integer|min:0',
            'help_text'         => 'nullable|string|max:255',
            'level'             => 'nullable|in:user,branch',
            'collect_mode'      => 'nullable|in:sum,latest',
            'formula'           => 'nullable|in:' . implode(',', array_keys(config('daily_report_fo.formulas', []))),
            'direction'         => 'nullable|in:higher_better,lower_better',
            'score_division'    => 'nullable|in:' . implode(',', array_keys(config('daily_report_fo.score_divisions', []))),
            'input_source'      => 'nullable|in:' . implode(',', array_keys(config('daily_report_fo.input_sources', []))),
            'file_kind'         => 'nullable|in:any,image,document',
            'owner_division_id' => $this->ownerRules($isSuper, false),
        ]);

        if (($validated['input_type'] ?? null) === 'file' && ($validated['input_source'] ?? $field->input_source) !== 'daily') {
            return back()->withInput()->with('error', 'Tipe Lampiran hanya boleh dengan Sumber Nilai "Diisi di laporan harian".');
        }

        $hasData = $field->hasRelatedData();

        if ($field->is_active && ! $request->boolean('is_active') && ($hasData || $field->templateItems()->exists())) {
            return back()->withInput()->with('error', 'Indikator tidak bisa dinonaktifkan karena sudah dipakai di template atau memiliki data. Gunakan Arsipkan dari katalog agar template dan penilaian yang sudah ada tetap berjalan.');
        }

        if (
            $hasData
            && ($validated['code'] !== $field->code
                || $validated['input_type'] !== $field->input_type
                || ($validated['level'] ?? $field->level) !== $field->level
                || ($validated['collect_mode'] ?? $field->collect_mode) !== $field->collect_mode
                || ($validated['input_source'] ?? $field->input_source) !== $field->input_source)
        ) {
            return back()->withInput()->with(
                'error',
                'Kode, tipe input, level, cara kumpul, dan sumber nilai tidak bisa diubah karena field ini sudah punya data. '
                    . 'Arsipkan dari katalog dan buat indikator baru untuk kebutuhan berikutnya.'
            );
        }

        $field->update([
            'name'              => $validated['name'],
            'code'              => $validated['code'],
            'category_id'       => $validated['category_id'],
            'input_type'        => $validated['input_type'],
            'is_required'       => $request->has('is_required'),
            'is_active'         => $request->boolean('is_active'),
            'order'             => $validated['order'] ?? $field->order,
            'help_text'         => $validated['help_text'] ?? null,
            'level'             => $validated['level'] ?? $field->level,
            'collect_mode'      => $validated['collect_mode'] ?? $field->collect_mode,
            'formula'           => $validated['formula'] ?? null,
            'direction'         => $validated['direction'] ?? $field->direction,
            'score_division'    => $isSuper ? ($validated['score_division'] ?? null) : $field->score_division,
            'input_source'      => $validated['input_source'] ?? $field->input_source,
            'owner_division_id' => $this->resolveOwner(
                $request,
                $isSuper,
                $divisionId,
                $field->owner_division_id ? (int) $field->owner_division_id : null
            ),
        ]);

        if ($field->input_type === 'file') {
            $field->update(['validation_rules' => ['kind' => $validated['file_kind'] ?? 'any']]);
        }

        return back()->with('success', 'Field berhasil diperbarui.');
    }

    public function fieldsDestroy(ReportField $field)
    {
        abort_unless($this->canManageField($field), 403, 'Field ini bukan milik divisi Anda.');

        if ($field->details()->count() > 0) {
            return back()->with('error', 'Field tidak bisa dihapus karena sudah memiliki data laporan.');
        }

        if (ReportTemplateItem::where('field_id', $field->id)->exists()) {
            return back()->with('error', 'Field tidak bisa dihapus karena dipakai di template laporan. Gunakan Arsipkan dari katalog.');
        }

        if (ReportTarget::where('field_id', $field->id)->exists()) {
            return back()->with('error', 'Field tidak bisa dihapus karena sudah punya target. Gunakan Arsipkan dari katalog.');
        }

        if (
            RoleDailyReportEntry::where('field_id', $field->id)->exists()
            || RoleDailyReportAttachment::where('field_id', $field->id)->exists()
        ) {
            return back()->with('error', 'Field tidak bisa dihapus karena sudah dipakai di laporan harian. Gunakan Arsipkan dari katalog.');
        }

        $field->delete();

        return back()->with('success', 'Field berhasil dihapus.');
    }

    public function fieldsArchive(ReportField $field)
    {
        abort_unless($this->canManageField($field), 403, 'Field ini bukan milik divisi Anda.');
        if (! $field->archived_at) {
            $field->update(['archived_at' => now()]);
        }

        return back()->with('success', 'Indikator diarsipkan dari katalog. Template yang sudah memakai indikator ini, data, dan penilaiannya tetap berjalan.');
    }

    public function fieldsRestore(ReportField $field)
    {
        abort_unless($this->canManageField($field), 403, 'Field ini bukan milik divisi Anda.');
        $field->update(['archived_at' => null]);

        return back()->with('success', $field->is_active
            ? 'Indikator dipulihkan ke katalog. Tidak otomatis ditambahkan ke template.'
            : 'Arsip dibuka. Indikator masih nonaktif; aktifkan dahulu agar dapat dipilih pada template baru.');
    }

    // =========================================================
    // TINDAKAN VALIDASI
    // =========================================================

    public function validationActionsIndex()
    {
        $actions = ValidationAction::withCount('validations')->orderBy('order')->get();

        return view('master.validation-actions.index', compact('actions'));
    }

    public function validationActionsStore(Request $request)
    {
        $validated = $request->validate([
            'name'      => 'required|string|max:100',
            'code'      => 'required|string|max:50|unique:validation_actions,code|alpha_dash',
            'order'     => 'nullable|integer|min:0',
            'is_active' => 'nullable|boolean',
        ], [
            'code.unique'     => 'Kode tindakan sudah digunakan.',
            'code.alpha_dash' => 'Kode hanya boleh huruf, angka, strip, dan underscore.',
        ]);

        ValidationAction::create([
            'name'      => $validated['name'],
            'code'      => $validated['code'],
            'order'     => $validated['order'] ?? 0,
            'is_active' => $request->has('is_active'),
        ]);

        return back()->with('success', 'Tindakan validasi berhasil ditambahkan.');
    }

    public function validationActionsUpdate(Request $request, ValidationAction $action)
    {
        $validated = $request->validate([
            'name'      => 'required|string|max:100',
            'code'      => 'required|string|max:50|alpha_dash|unique:validation_actions,code,' . $action->id,
            'order'     => 'nullable|integer|min:0',
            'is_active' => 'nullable|boolean',
        ]);

        $action->update([
            'name'      => $validated['name'],
            'code'      => $validated['code'],
            'order'     => $validated['order'] ?? $action->order,
            'is_active' => $request->has('is_active'),
        ]);

        return back()->with('success', 'Tindakan validasi berhasil diperbarui.');
    }

    public function validationActionsDestroy(ValidationAction $action)
    {
        if ($action->validations()->count() > 0) {
            return back()->with('error', 'Tindakan tidak bisa dihapus karena sudah digunakan di laporan.');
        }

        $action->delete();

        return back()->with('success', 'Tindakan validasi berhasil dihapus.');
    }
    /** Kategori dari pilihan user, atau kategori "KPI {Divisi}" yang dibuat otomatis dari divisi pemilik. */
    private function resolveCategoryId(?int $categoryId, ?int $ownerId): ?int
    {
        return \App\Support\ReportFieldCategory::resolve($categoryId, $ownerId);
    }
}
