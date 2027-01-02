<x-app-layout>
    <x-slot name="visualTheme">kpi</x-slot>
    <x-slot name="header">
        <div class="kpi-page-heading"><span class="kpi-heading-icon"><x-kpi.icon name="task" /></span>
            <div class="min-w-0 flex-1">
                <h2 class="text-xl font-semibold">Isi Penilaian Tim</h2>
                <p class="text-sm text-gray-500">Nilai langsung dari daftar, lalu submit sekaligus. Tugas pribadi Anda
                    tetap dikirim terpisah.</p>
            </div>
        </div>
    </x-slot>
    @php
        $rowData = $entries->mapWithKeys(
            fn($e) => [
                (string) $e->id => [
                    'result' => old('entries.' . $e->id . '.result', ''),
                ],
            ],
        );
    @endphp
    <div class="max-w-6xl mx-auto p-4 sm:p-6 space-y-4" x-data="{
        rows: @js($rowData),
        get selectedCount() { return Object.values(this.rows).filter(r => r.result).length; },
        acceptVisible() { Object.values(this.rows).forEach(r => r.result = 'approved'); },
        clearAll() { Object.values(this.rows).forEach(r => r.result = ''); }
    }">
        @if (session('success'))
            <p class="p-4 bg-green-50 text-green-800 rounded-lg">{{ session('success') }}</p>
        @endif
        @if ($errors->any())
            <div class="p-4 bg-red-50 text-red-800 rounded-lg">
                <p>Belum ada penilaian yang disimpan. Periksa isian berikut:</p>
                <ul class="list-disc ml-5">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif
        <form method="GET" action="{{ route('tasks.supervisor') }}" class="p-4 bg-white border rounded-lg grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                <label class="text-xs font-semibold text-gray-600">Cari bawahan atau tugas
                    <input name="search" value="{{ $filters['search'] ?? '' }}" maxlength="120" type="search" placeholder="Nama atau judul tugas" class="block w-full mt-1 text-sm border-gray-300 rounded-lg">
                </label>
                <label class="text-xs font-semibold text-gray-600">Divisi
                    <select name="division_id" class="block w-full mt-1 text-sm border-gray-300 rounded-lg">
                        <option value="">Semua divisi</option>
                        @foreach ($divisions as $division)
                            <option value="{{ $division->id }}" @selected((string)($filters['division_id'] ?? '') === (string)$division->id)>{{ $division->name }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="text-xs font-semibold text-gray-600">Cabang
                    <select name="branch_id" class="block w-full mt-1 text-sm border-gray-300 rounded-lg">
                        <option value="">Semua cabang</option>
                        @foreach ($branches as $b)
                            <option value="{{ $b->id }}" @selected((string)($filters['branch_id'] ?? '') === (string)$b->id)>{{ $b->name }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="text-xs font-semibold text-gray-600">Kelompokkan
                    <select name="group_by" class="block w-full mt-1 text-sm border-gray-300 rounded-lg">
                        <option value="person" @selected($groupBy === 'person')>Per orang</option>
                        <option value="task" @selected($groupBy === 'task')>Per tugas</option>
                    </select>
                </label>
                <div class="flex items-center gap-2 sm:col-span-2 lg:col-span-4">
                    <button class="min-h-10 px-4 text-sm font-semibold text-white bg-teal-700 rounded-lg">Terapkan</button>
                    <a href="{{ route('tasks.supervisor') }}" class="inline-flex items-center min-h-10 px-3 text-sm text-gray-600">Reset</a>
                </div>
        </form>
        @if ($entries->isEmpty())
            <p class="p-6 bg-white rounded-lg">{{ ($filters['search'] ?? '') || ($filters['division_id'] ?? '') || ($filters['branch_id'] ?? '') ? 'Tidak ada penilaian yang cocok dengan filter ini.' : 'Tidak ada tugas bawahan yang perlu diisi hari ini.' }}</p>
        @else
            <div class="p-4 bg-white border rounded-lg flex flex-wrap items-center gap-3">
                <button type="button" @click="acceptVisible()"
                    class="px-3 py-2 bg-green-50 text-green-800 border rounded-lg text-sm">Terima yang tampil (hasil filter)</button>
                <button type="button" @click="clearAll()" class="text-sm text-gray-600">Kosongkan pilihan</button>
                <span class="text-xs text-gray-500">Maksimal 100 penilaian per submit.</span>
            </div>
            <form method="POST" action="{{ route('tasks.supervisor.store') }}" enctype="multipart/form-data"
                class="space-y-4">
                @csrf
                @foreach (['search', 'division_id', 'branch_id', 'group_by'] as $filterKey)
                    @if (!empty($filters[$filterKey]))<input type="hidden" name="{{ $filterKey }}" value="{{ $filters[$filterKey] }}">@endif
                @endforeach
                <input type="hidden" name="selected_count" :value="selectedCount">
                <div class="bg-white border rounded-lg divide-y divide-gray-200">
                    @foreach ($groups as $group)
                        <div class="sticky top-0 z-10 px-4 py-2 text-xs font-bold text-gray-700 border-b border-gray-200 bg-gray-100">
                            {{ $group['label'] }} <span class="font-normal text-gray-500">· {{ $group['subtitle'] }} · {{ $group['entries']->count() }} laporan</span>
                        </div>
                        @foreach ($group['entries'] as $entry)
                            @php
                                $task = $entry->taskAssignee->task;
                                $n = 'entries[' . $entry->id . ']';
                                $r = "rows['" . $entry->id . "']";
                            @endphp
                        <div class="p-4 grid gap-3 md:grid-cols-3">
                            <div>
                                <p class="font-semibold">{{ $entry->taskAssignee->user->name }}</p>
                                <p class="text-sm">{{ $task->title }}</p>
                                <p class="text-xs text-gray-500">
                                    {{ $entry->entry_date?->format('d/m/Y') ?? 'Tugas periode berjalan' }} /
                                    {{ $entry->taskAssignee->user->branches->pluck('name')->implode(', ') }}</p>
                                @foreach ($entry->attachments as $file)
                                    <a class="block text-xs text-teal-700"
                                        href="{{ route('task-attachments.show', $file) }}">{{ $file->file_name }}</a>
                                @endforeach
                            </div>
                            <div class="space-y-2">
                                <fieldset>
                                    <legend class="text-sm mb-1">Keputusan</legend>
                                    <div class="flex flex-wrap gap-2">
                                        @foreach (['approved' => 'Terima', 'rejected' => 'Tidak terima', '' => 'Lewati'] as $key => $label)
                                            <label
                                                class="flex items-center gap-1 px-2 py-2 border rounded-lg text-sm cursor-pointer"
                                                :class="{{ $r }}.result === @js($key) ?
                                                    'border-teal-500 bg-teal-50' : 'border-gray-200'">
                                                <input type="radio" name="{{ $n }}[result]"
                                                    value="{{ $key }}" x-model="{{ $r }}.result"
                                                    class="text-teal-600"><span>{{ $label }}</span>
                                            </label>
                                        @endforeach
                                    </div>
                                </fieldset>
                                @if ($task->tracking_mode === 'numeric')
                                    <label class="block text-sm">Capaian (target
                                        {{ $task->formatValue($entry->taskAssignee->individual_target) }})<input
                                            name="{{ $n }}[value_number]"
                                            value="{{ old('entries.' . $entry->id . '.value_number', $entry->value_number) }}"
                                            type="number" min="0" step="0.01"
                                            :required="!!{{ $r }}.result"
                                            :disabled="!{{ $r }}.result"
                                            class="block w-full border-gray-300 rounded-lg"></label>
                                @elseif ($task->tracking_mode === 'text')
                                    <label class="block text-sm">Laporan Teks<textarea
                                            name="{{ $n }}[value_text]"
                                            rows="3" maxlength="2000"
                                            :required="!!{{ $r }}.result"
                                            :disabled="!{{ $r }}.result"
                                            placeholder="Tulis laporan atau catatan penilaian..."
                                            class="block w-full border-gray-300 rounded-lg">{{ old('entries.' . $entry->id . '.value_text', $entry->value_text) }}</textarea></label>
                                @endif
                                <label x-show="{{ $r }}.result==='rejected'" x-cloak
                                    class="block text-sm">Alasan tidak diterima<input
                                        name="{{ $n }}[reason]"
                                        value="{{ old('entries.' . $entry->id . '.reason') }}" maxlength="500"
                                        :required="{{ $r }}.result === 'rejected'"
                                        :disabled="!{{ $r }}.result"
                                        class="block w-full border-gray-300 rounded-lg"></label>
                                @error('entries.' . $entry->id . '.reason')
                                    <p class="text-xs text-red-700">{{ $message }}</p>
                                @enderror
                            </div>
                            <div>
                                @if (($task->attachment_policy ?? 'optional') !== 'none')
                                    <label class="block text-sm">Lampiran
                                        {{ $task->attachment_policy === 'required' ? '(wajib)' : '(opsional)' }}<input
                                            type="file" name="{{ $n }}[attachment]"
                                            :disabled="!{{ $r }}.result"
                                            @if ($task->attachment_policy === 'required' && $entry->attachments->isEmpty()) :required="!!{{ $r }}.result" @endif
                                            class="block w-full mt-2 text-xs"></label>
                                    <p class="text-xs text-gray-500">Semua jenis file, maksimal 100 MB per file.</p>
                                    @error('entries.' . $entry->id . '.attachment')
                                        <p class="text-xs text-red-700">{{ $message }}</p>
                                    @enderror
                                @endif
                            </div>
                        </div>
                        @endforeach
                    @endforeach
                </div>
                <div
                    class="kpi-mobile-flow kpi-form-actions sticky bottom-0 p-4 bg-white border rounded-lg flex flex-wrap justify-between items-center gap-3">
                    <p class="text-sm"><strong x-text="selectedCount"></strong> dipilih (maksimal 100). Setelah submit,
                        keputusan final.</p>
                    <button :disabled="selectedCount === 0 || selectedCount > 100"
                        class="px-4 py-2 bg-teal-600 text-white rounded-lg disabled:opacity-40">Submit <span
                            x-text="selectedCount"></span> Penilaian</button>
                </div>
            </form>
        @endif
    </div>
</x-app-layout>
