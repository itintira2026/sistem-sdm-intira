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
                    'name' => strtolower($e->taskAssignee->user->name . ' ' . $e->taskAssignee->task->title),
                    'branches' => $e->taskAssignee->user->branches->pluck('id')->map(fn($id) => (string) $id)->all(),
                    'result' => old('entries.' . $e->id . '.result', ''),
                ],
            ],
        );
    @endphp
    <div class="max-w-6xl mx-auto p-4 sm:p-6 space-y-4" x-data="{
        rows: @js($rowData),
        search: '',
        branch: '',
        visible(row) { return row.name.includes(this.search.toLowerCase()) &amp;&amp;
            (!this.branch || row.branches.includes(this.branch)); },
        get selectedCount() { return Object.values(this.rows).filter(r => r.result).length; },
        acceptVisible() { Object.values(this.rows).filter(r => this.visible(r)).forEach(r => r.result = 'approved'); },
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
        @if ($entries->isEmpty())
            <p class="p-6 bg-white rounded-lg">Tidak ada tugas bawahan yang perlu diisi hari ini.</p>
        @else
            <div class="p-4 bg-white border rounded-lg flex flex-wrap items-center gap-3">
                <input x-model="search" type="search" placeholder="Cari FO atau tugas..."
                    class="border-gray-300 rounded-lg text-sm">
                <select x-model="branch" class="border-gray-300 rounded-lg text-sm">
                    <option value="">Semua cabang</option>
                    @foreach ($branches as $b)
                        <option value="{{ $b->id }}">{{ $b->name }}</option>
                    @endforeach
                </select>
                <button type="button" @click="acceptVisible()"
                    class="px-3 py-2 bg-green-50 text-green-800 border rounded-lg text-sm">Terima yang tampil</button>
                <button type="button" @click="clearAll()" class="text-sm text-gray-600">Kosongkan pilihan</button>
            </div>
            <form method="POST" action="{{ route('tasks.supervisor.store') }}" enctype="multipart/form-data"
                class="space-y-4">
                @csrf<input type="hidden" name="selected_count" :value="selectedCount">
                <div class="bg-white border rounded-lg divide-y divide-gray-200">
                    @foreach ($entries as $entry)
                        @php
                            $task = $entry->taskAssignee->task;
                            $n = 'entries[' . $entry->id . ']';
                            $r = "rows['" . $entry->id . "']";
                        @endphp
                        <div x-show="visible({{ $r }})" class="p-4 grid gap-3 md:grid-cols-3">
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
