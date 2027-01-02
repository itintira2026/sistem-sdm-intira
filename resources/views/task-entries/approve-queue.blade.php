<x-app-layout>
<x-slot name="visualTheme">kpi</x-slot>
    <x-slot name="header"><div class="kpi-page-heading"><span class="kpi-heading-icon"><x-kpi.icon name="check" /></span><div class="min-w-0 flex-1">
        <h2 class="text-2xl font-bold leading-tight tracking-tight text-gray-900">
             Penilaian Tugas
        </h2>
        <p class="mt-2 text-sm leading-relaxed text-gray-500">Tugas yang menunggu keputusan Anda. Keputusan langsung final.</p>
    </div></div></x-slot>

    <div class="py-6 sm:py-10">
        <div class="max-w-5xl px-4 mx-auto sm:px-6 lg:px-8">
            <div class="p-4 overflow-hidden bg-white border border-gray-200 shadow-sm rounded-2xl sm:p-6 lg:p-8" x-data="{
                selected: [],
                result: 'approved',
                reason: '',
                toggleAll(ids, checked) {
                    this.selected = checked ? [...ids] : [];
                }
            }">

                @if($errors->any())<p class="p-3 mb-4 bg-red-50 text-red-700">{{ $errors->first() }}</p>@endif
                @if (session('success'))
                    <div class="p-4 mb-6 text-sm leading-relaxed text-green-800 border border-green-200 bg-green-50 rounded-xl">{{ session('success') }}</div>
                @endif
                @if (session('error'))
                    <div class="p-4 mb-6 text-sm leading-relaxed text-red-800 border border-red-200 bg-red-50 rounded-xl">{{ session('error') }}</div>
                @endif

                <div class="grid grid-cols-3 gap-3 mb-5 text-xs" aria-label="Ringkasan antrean penilaian">
                    <div class="p-3 border border-gray-200 rounded-xl bg-gray-50"><span class="block text-gray-500">Total antrean</span><strong class="text-lg text-gray-900">{{ $queueCounts['pending'] + $queueCounts['checked'] }}</strong></div>
                    <div class="p-3 border border-amber-100 rounded-xl bg-amber-50"><span class="block text-amber-800">Menunggu keputusan</span><strong class="text-lg text-amber-900">{{ $queueCounts['pending'] }}</strong></div>
                    <div class="p-3 border border-blue-100 rounded-xl bg-blue-50"><span class="block text-blue-800">Sudah dicek</span><strong class="text-lg text-blue-900">{{ $queueCounts['checked'] }}</strong></div>
                </div>

                <form method="GET" action="{{ route('task-approve-queue.index') }}" class="grid gap-3 p-4 mb-5 border border-gray-200 rounded-xl bg-gray-50 sm:grid-cols-2 lg:grid-cols-3">
                    <label class="text-xs font-semibold text-gray-600">Cari tugas atau nama FO<input name="search" value="{{ request('search') }}" maxlength="120" class="block w-full mt-1 text-sm border-gray-300 rounded-lg" placeholder="Nama atau judul tugas"></label>
                    <label class="text-xs font-semibold text-gray-600">Divisi tugas<select name="division_id" class="block w-full mt-1 text-sm border-gray-300 rounded-lg"><option value="">Semua divisi</option>@foreach($divisions as $division)<option value="{{ $division->id }}" @selected((string)request('division_id') === (string)$division->id)>{{ $division->name }}</option>@endforeach</select></label>
                    <label class="text-xs font-semibold text-gray-600">Cabang<select name="branch_id" class="block w-full mt-1 text-sm border-gray-300 rounded-lg"><option value="">Semua cabang</option>@foreach($branches as $branch)<option value="{{ $branch->id }}" @selected((string)request('branch_id') === (string)$branch->id)>{{ $branch->name }}</option>@endforeach</select></label>
                    <label class="text-xs font-semibold text-gray-600">Bulan KPI<input type="month" name="month" value="{{ request('month') }}" class="block w-full mt-1 text-sm border-gray-300 rounded-lg"></label>
                    <label class="text-xs font-semibold text-gray-600">Status<select name="status" class="block w-full mt-1 text-sm border-gray-300 rounded-lg"><option value="all">Semua status menunggu</option><option value="pending" @selected(request('status') === 'pending')>Menunggu keputusan</option><option value="checked" @selected(request('status') === 'checked')>Sudah dicek</option></select></label>
                    <label class="text-xs font-semibold text-gray-600">Kelompokkan<select name="group_by" class="block w-full mt-1 text-sm border-gray-300 rounded-lg"><option value="person" @selected(($groupBy ?? 'person') === 'person')>Per bawahan</option><option value="task" @selected(($groupBy ?? 'person') === 'task')>Per tugas</option></select></label>
                    <div class="flex items-end gap-2"><button class="min-h-11 px-4 text-sm font-semibold text-white bg-teal-700 rounded-lg">Terapkan</button><a href="{{ route('task-approve-queue.index') }}" class="inline-flex items-center min-h-11 px-3 text-sm text-gray-600">Reset</a></div>
                </form>

                @if ($entries->isEmpty())
                    <p class="px-4 py-16 text-sm font-medium leading-relaxed text-center text-gray-500 border border-dashed border-gray-200 bg-gray-50 rounded-xl">Tidak ada entry yang perlu dinilai saat ini. 🎉
                    </p>
                @else
                    <form action="{{ route('task-approve-queue.bulk-approve') }}" method="POST">
                        @csrf

                        <div
                            class="flex items-center gap-3 px-4 py-3 mb-4 border border-gray-200 rounded-xl bg-gray-50">
                            <input type="checkbox"
                                @change="toggleAll(@js($entries->pluck('id')->map(fn($i) => (string) $i)->values()), $event.target.checked)"
                                class="w-4 h-4 shrink-0 text-teal-600 border-gray-300 rounded focus:ring-teal-500 focus:ring-offset-2">
                            <label class="text-sm font-semibold text-gray-700">Pilih Semua</label>
                            <span class="ml-auto shrink-0 px-3 py-1 text-xs font-semibold text-teal-700 bg-teal-100 rounded-full"
                                x-text="selected.length + ' dipilih'"></span>
                        </div>

                        <div
                            class="mb-6 overflow-y-auto border border-gray-200 divide-y divide-gray-100 rounded-xl max-h-[32rem]">
                            @php $lastGroupId = null; @endphp
                            @foreach ($entries as $entry)
                                @php
                                    $task = $entry->taskAssignee->task;
                                    $worker = $entry->taskAssignee->user;
                                    $roles = implode(', ', $worker->getRoleNames()->toArray());
                                @endphp
                                @php $currentGroupId = ($groupBy ?? 'person') === 'person' ? $worker->id : $task->id; @endphp
                                @if ($lastGroupId !== $currentGroupId)
                                    <div class="sticky top-0 z-10 px-4 py-2 text-xs font-bold text-gray-700 border-b border-gray-200 bg-gray-100">
                                        @if(($groupBy ?? 'person') === 'person')
                                            {{ $worker->name }} <span class="font-normal text-gray-500">· Kelompok laporan bawahan</span>
                                        @else
                                            {{ $task->title }} <span class="font-normal text-gray-500">· {{ $task->division?->name ?? 'Tanpa divisi' }}</span>
                                        @endif
                                    </div>
                                    @php $lastGroupId = $currentGroupId; @endphp
                                @endif
                                <div class="grid grid-cols-[2.75rem_minmax(0,1fr)] items-start gap-3 p-4 transition-colors sm:flex sm:gap-4 sm:p-5 hover:bg-teal-50/40">
                                    <label class="flex items-center justify-center w-11 min-h-11 shrink-0"><span class="sr-only">Pilih laporan {{ $worker->name }}: {{ $task->title }}</span><input type="checkbox" name="entry_ids[]" value="{{ $entry->id }}"
                                        x-model="selected"
                                        class="w-4 h-4 shrink-0 text-teal-600 border-gray-300 rounded focus:ring-teal-500 focus:ring-offset-2"></label>
                                    <div class="flex-1 min-w-0">
                                        <p class="text-sm font-semibold leading-6 text-gray-900 break-words sm:text-base">{{ $task->title }}</p>
                                        <p class="mt-1 text-xs leading-6 text-gray-500 break-words sm:text-sm">
                                            {{ $worker->name }} ({{ $roles }})
                                            @if ($entry->entry_date)
                                                · {{ $entry->entry_date->format('d M Y') }}
                                            @endif
                                            @if ($task->tracking_mode === 'text')
                                                · Laporan teks
                                            @else
                                                · Nilai:
                                                {{ match ($task->tracking_mode) {
                                                    'checklist' => $entry->value_checklist ? 'Selesai' : 'Belum',
                                                    default => $task->formatValue($entry->value_number),
                                                } }}
                                                @if ($entry->taskAssignee->individual_target)
                                                    <span class="text-gray-500">(target:
                                                        {{ $task->formatValue($entry->taskAssignee->individual_target) }})</span>
                                                @endif
                                            @endif
                                            <span class="text-yellow-600">Menunggu penilaian</span>
                                        </p>
                                        @if ($task->tracking_mode === 'text')
                                            @php
                                                $textValue = trim((string) ($entry->value_text ?? ''));
                                                $isLongText = $textValue !== '' && (mb_strlen($textValue) > 140 || str_contains($textValue, "\n"));
                                            @endphp
                                            <div class="mt-2.5 p-3.5 rounded-xl border border-slate-200 bg-slate-50/80" @click.stop
                                                @if ($isLongText) x-data="{ expanded: false }" @endif>
                                                @if ($isLongText)
                                                    <div class="relative overflow-hidden transition-[max-height] duration-300 ease-out"
                                                        style="max-height: 6.25rem;"
                                                        :style="expanded ? 'max-height: ' + $refs.textBody.scrollHeight + 'px' : 'max-height: 6.25rem;'">
                                                        <div x-ref="textBody" class="text-sm leading-relaxed whitespace-pre-line break-words text-slate-800">{{ $textValue }}</div>
                                                        <div x-show="!expanded" x-transition.opacity.duration-200
                                                            class="absolute inset-x-0 bottom-0 h-10 pointer-events-none bg-gradient-to-t from-slate-50 via-slate-50/80 to-transparent"
                                                            aria-hidden="true"></div>
                                                    </div>
                                                    <button type="button"
                                                        @click.stop="expanded = !expanded"
                                                        :aria-expanded="expanded.toString()"
                                                        class="inline-flex items-center gap-1 mt-2 text-xs font-semibold text-teal-700 transition-colors hover:text-teal-800 focus:outline-none focus:ring-2 focus:ring-teal-500 rounded">
                                                        <span x-text="expanded ? 'Ringkas' : 'Baca selengkapnya'">Baca selengkapnya</span>
                                                        <svg class="w-3.5 h-3.5 transition-transform duration-300 ease-out" :class="expanded ? 'rotate-180' : ''" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                                            <path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7" />
                                                        </svg>
                                                    </button>
                                                @else
                                                    <div class="text-sm leading-relaxed whitespace-pre-line break-words text-slate-800">{{ $textValue !== '' ? $textValue : '—' }}</div>
                                                @endif
                                            </div>
                                        @endif
                                        <p class="mt-2 text-xs text-teal-800">{{ $task->scoringLabel() }}</p>
                                        @if($task->tracking_mode === 'numeric')
                                            <div class="mt-3 p-3 border border-gray-200 rounded-lg bg-white" data-number-correction="{{ $entry->id }}" x-data="taskNumberCorrection(@js(['original'=>$entry->value_number, 'target'=>$entry->taskAssignee->individual_target, 'unitType'=>$task->unit_type, 'unit'=>$task->unit]))" @click.stop>
                                                <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="corrections[{{ $entry->id }}][enabled]" value="1" x-model="correcting">Koreksi angka (opsional)</label>
                                                <div x-show="correcting" x-cloak class="mt-3 grid gap-3 sm:grid-cols-2">
                                                    <label class="text-xs">Angka yang disahkan<input type="number" min="0" step="0.01" name="corrections[{{ $entry->id }}][value_number]" value="{{ $entry->value_number }}" x-model="correctionValue" @input="validCorrection = $event.target.validity.valid" :disabled="!correcting" :required="correcting" class="mt-1 w-full border-gray-300 rounded-lg"></label>
                                                    <label class="text-xs order-3 sm:order-none">Alasan koreksi<input type="text" maxlength="500" name="corrections[{{ $entry->id }}][reason]" :disabled="!correcting" :required="correcting" class="mt-1 w-full border-gray-300 rounded-lg"></label>
                                                    <div class="p-3 space-y-2 text-xs border border-teal-100 rounded-lg bg-teal-50 sm:col-span-2" aria-live="polite" aria-atomic="true" data-correction-preview>
                                                        <p class="font-semibold text-teal-900">Preview koreksi</p>
                                                        <div class="flex flex-col gap-2 sm:flex-row sm:items-center sm:flex-wrap">
                                                            <p class="min-w-0 break-words text-gray-700">Angka awal: <strong x-text="format(original)" data-correction-original></strong></p>
                                                            <span class="hidden text-teal-700 sm:inline" aria-hidden="true">→</span>
                                                            <p class="min-w-0 break-words text-teal-900">Setelah koreksi: <strong x-text="correctionPreview()" data-correction-value></strong></p>
                                                        </div>
                                                        <p x-show="target !== null" class="text-gray-600">Target: <span x-text="format(target)"></span> (tetap)</p>
                                                        <p class="text-gray-600">Koreksi tersimpan setelah keputusan diproses.</p>
                                                    </div>
                                                    <p class="text-xs text-gray-500 order-4 sm:order-none sm:col-span-2">Angka awal tetap tercatat. Centang laporan ini juga sebelum memproses keputusan. Target tidak berubah.</p>
                                                </div>
                                            </div>
                                        @endif

                                        @if ($entry->comparison)
                                            @php
                                                $cmp = $entry->comparison;
                                                $color = match ($cmp['status']) {
                                                    'kurang' => 'text-yellow-600',
                                                    'janggal' => 'text-red-600',
                                                    default => 'text-green-600',
                                                };
                                                $icon = match ($cmp['status']) {
                                                    'kurang' => '⬇️',
                                                    'lebih' => '⬆️',
                                                    'janggal' => '⚠️',
                                                    default => '✅',
                                                };
                                            @endphp
                                            <p class="mt-3 text-xs font-semibold leading-relaxed {{ $color }}">
                                                {{ $icon }} Data dari {{ $worker->name }}
                                                ({{ $roles }})
                                                {{ $cmp['label'] }}
                                            </p>
                                        @endif

                                        <div class="flex flex-wrap items-center gap-2 mt-3" @click.stop>
                                            @forelse ($entry->attachments as $att)
                                                <a href="{{ route('task-attachments.show', $att) }}" target="_blank"
                                                    class="max-w-full px-3 py-1.5 text-xs font-medium leading-5 text-teal-700 break-all transition-colors border border-teal-100 rounded-lg bg-teal-50 hover:bg-teal-100 focus:outline-none focus:ring-2 focus:ring-teal-500">
                                                    📎 {{ $att->file_name }}
                                                </a>
                                            @empty
                                                <span class="text-xs text-gray-400">Tanpa lampiran</span>
                                            @endforelse
                                        </div>
                                    </div>
                                    <a href="{{ route('tasks.show', $entry->taskAssignee->task_id) }}" target="_blank"
                                        class="col-start-2 justify-self-start px-3 py-1.5 text-xs font-semibold text-teal-700 transition-colors bg-white border border-gray-200 rounded-lg shrink-0 hover:bg-teal-50 hover:border-teal-200 focus:outline-none focus:ring-2 focus:ring-teal-500" @click.stop>
                                        Detail
                                    </a>
                                </div>
                            @endforeach
                        </div>

                        <div class="flex flex-col items-stretch gap-5 p-4 border border-gray-200 rounded-xl bg-gray-50 sm:flex-row sm:flex-wrap sm:items-end sm:p-5">
                            <div>
                                <label class="block mb-2 text-xs font-semibold tracking-wide text-gray-600">Hasil</label>
                                <div class="flex flex-wrap gap-2">
                                    <label class="flex items-center justify-center gap-2 px-4 py-2.5 text-gray-700 transition-colors border-2 rounded-xl cursor-pointer"
                                        :class="result === 'approved' ? 'border-green-500 bg-green-50' : 'border-gray-200'">
                                        <input type="radio" name="result" value="approved" x-model="result"
                                            class="text-green-600">
                                        <span class="text-sm">✅ Terima</span>
                                    </label>
                                    <label class="flex items-center justify-center gap-2 px-4 py-2.5 text-gray-700 transition-colors border-2 rounded-xl cursor-pointer"
                                        :class="result === 'rejected' ? 'border-red-500 bg-red-50' : 'border-gray-200'">
                                        <input type="radio" name="result" value="rejected" x-model="result"
                                            class="text-red-600">
                                        <span class="text-sm">❌ Tidak terima</span>
                                    </label>
                                </div>
                            </div>
                            <div class="flex-1 min-w-0 sm:min-w-[200px]">
                                <label class="block mb-2 text-xs font-semibold tracking-wide text-gray-600">
                                    Alasan <span x-show="result === 'rejected'" class="text-red-500">*</span>
                                </label>
                                <input type="text" name="reason" x-model="reason" :required="result === 'rejected'"
                                    class="w-full px-4 py-2.5 text-sm bg-white border border-gray-300 rounded-xl focus:border-teal-500 focus:outline-none focus:ring-2 focus:ring-teal-500">
                            </div>
                            <button type="submit" :disabled="selected.length === 0"
                                :class="selected.length === 0 ? 'opacity-50 cursor-not-allowed' : ''"
                                class="w-full px-6 py-3 text-sm font-semibold text-white transition bg-teal-600 shadow-sm rounded-xl sm:w-auto hover:bg-teal-700 focus:outline-none focus:ring-2 focus:ring-teal-500 focus:ring-offset-2">
                                Proses (<span x-text="selected.length"></span>)
                            </button>
                        </div>
                    </form>
                    <div class="mt-4">{{ $entries->links() }}</div>
                @endif
            </div>
        </div>
    </div>
</x-app-layout>
