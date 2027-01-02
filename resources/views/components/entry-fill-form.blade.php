@props(['entry', 'returnContext' => null])
@php
    $task = $entry->taskAssignee->task;
    $supervisor = ($task->input_by ?? 'self') === 'supervisor';
@endphp
<form action="{{ route('task-entries.update', $entry) }}" method="POST" enctype="multipart/form-data" class="space-y-5" x-data="{
    result: @js(old('result','approved')),
    numericValue: @js(old('value_number', $entry->value_number) ?? ''),
    unitType: @js($task->unit_type ?? 'number'),
    unitLabel: @js($task->unit ?? ''),
    get formattedValue() {
        if (this.numericValue === '' || this.numericValue === null || this.numericValue === undefined) return '';
        const value = Number(this.numericValue);
        if (!Number.isFinite(value)) return '';
        const formatted = value.toLocaleString('id-ID', { maximumFractionDigits: 2 });
        if (this.unitType === 'currency') return 'Rp ' + formatted;
        if (this.unitType === 'percent') return formatted + '%';
        return formatted + (this.unitLabel ? ' ' + this.unitLabel : '');
    }
}">
    @csrf @method('PUT')
    @if(in_array($returnContext, ['tasks','history'], true))<input type="hidden" name="return_context" value="{{ $returnContext }}">@endif
    <p class="text-sm text-gray-600">Pemilik capaian: <strong>{{ $entry->taskAssignee->user->name }}</strong> {{ $entry->entry_date?->format('d/m/Y') }}</p>
    @if($task->tracking_mode === 'numeric')
        <label class="block text-sm">Capaian {{ $task->unit }}<input class="block w-full border-gray-300 rounded-lg" type="number" name="value_number" x-model="numericValue" min="0" step="0.01" value="{{ old('value_number',$entry->value_number) }}" required></label>
        <p x-show="formattedValue !== ''" x-cloak aria-live="polite" class="px-3 py-2 text-sm font-semibold text-teal-800 border border-teal-100 rounded-lg bg-teal-50">
            Preview: <span x-text="formattedValue"></span>
        </p>
        <p class="text-xs text-gray-500">Target: {{ $task->formatValue($entry->taskAssignee->individual_target) }}</p>
    @elseif($task->tracking_mode === 'text')
        <label class="block text-sm">Laporan Teks
            <textarea class="block w-full mt-1 border-gray-300 rounded-lg" name="value_text" rows="4" maxlength="2000" required placeholder="Tulis laporan atau keterangan tugas...">{{ old('value_text', $entry->value_text) }}</textarea>
        </label>
        <p class="text-xs text-gray-500">Maksimal 2.000 karakter. Capaian ditentukan melalui keputusan atasan.</p>
    @elseif(!$supervisor)
        <p class="p-3 bg-teal-50 text-sm rounded-lg">Kirim laporan atau bukti pengerjaan. Capaian ditentukan melalui keputusan atasan, bukan centang selesai sendiri.</p>
    @endif
    @if($supervisor)
        <fieldset class="space-y-2"><legend class="font-medium">Penilaian</legend>
            <label class="mr-4"><input type="radio" name="result" value="approved" x-model="result"> Ya / Diterima</label>
            <label><input type="radio" name="result" value="rejected" x-model="result"> Tidak / Tidak diterima</label>
        </fieldset>
        <label class="block text-sm">Alasan (wajib jika tidak diterima)<textarea name="reason" maxlength="500" :required="result === 'rejected'" class="block w-full border-gray-300 rounded-lg">{{ old('reason') }}</textarea></label>
    @endif
    @if(($task->attachment_policy ?? 'optional') !== 'none')
        <label class="block text-sm">Lampiran {{ ($task->attachment_policy ?? 'optional') === 'required' ? '(wajib)' : '(opsional)' }}
            <input type="file" name="attachment" class="block w-full mt-2" @required(($task->attachment_policy ?? 'optional') === 'required' && $entry->attachments->isEmpty())>
        </label><p class="text-xs text-gray-500">Semua jenis file, maksimal 100 MB per file.</p>
    @endif
    @foreach($entry->attachments as $attachment)
        <a href="{{ route('task-attachments.show',$attachment) }}" class="block text-sm text-teal-700">{{ $attachment->file_name }}</a>
    @endforeach
    <p class="text-xs text-gray-500">{{ $supervisor ? 'Periksa sebelum submit. Penilaian langsung final dan menjadi nilai bawahan.' : 'Koreksi hanya pada hari yang sama, selama belum ada keputusan atasan.' }}</p>
    <button class="px-5 py-2 bg-teal-600 text-white rounded-lg">{{ $supervisor ? 'Submit Penilaian' : 'Kirim Isian' }}</button>
</form>
