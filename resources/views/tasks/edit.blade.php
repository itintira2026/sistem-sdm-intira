<x-app-layout>
<x-slot name="visualTheme">kpi</x-slot>
    <x-slot name="header"><div class="kpi-page-heading"><span class="kpi-heading-icon"><x-kpi.icon name="task" /></span><div class="min-w-0 flex-1">
        <div class="flex items-center justify-between">
            <h2 class="text-xl font-semibold leading-tight text-gray-800">
                 Edit Tugas — {{ $task->title }}
            </h2>
            <a href="{{ route('tasks.show', $task->id) }}"
                class="px-4 py-2 text-white transition bg-gray-500 rounded-lg hover:bg-gray-600">
                Batal
            </a>
        </div>
    </div></div></x-slot>

    <div class="py-12">
        <div class="max-w-4xl px-4 mx-auto sm:px-6 lg:px-8">
            <div class="p-6 overflow-hidden bg-white shadow-sm sm:rounded-lg">

                @if ($errors->any())
                    <div class="p-4 mb-6 text-red-700 bg-red-100 rounded-lg">
                        <ul class="ml-4 list-disc">
                            @foreach ($errors->all() as $error)
                                <li>{{ $error }}</li>
                            @endforeach
                        </ul>
                    </div>
                @endif

                @if ($coreLockReason)
                    <div role="status" class="p-4 mb-6 text-sm leading-relaxed text-amber-800 border border-amber-200 rounded-xl bg-amber-50">
                        <p class="mb-1 font-semibold">Pengaturan inti terkunci</p>
                        <p>{{ $coreLockReason }}</p>
                    </div>
                @else
                    <div class="p-4 mb-6 text-sm leading-relaxed text-teal-800 border border-teal-200 rounded-xl bg-teal-50">
                        Belum ada laporan atau penilaian dari seluruh penerima sepanjang periode tugas. Pengaturan inti masih dapat diubah.
                        Entry harian yang masih kosong tidak mengunci edit. Perubahan mode atau periode akan menyesuaikan jadwal entry kosong.
                    </div>
                @endif

                <form action="{{ route('tasks.update', $task->id) }}" method="POST">
                    @csrf
                    @method('PUT')

                    <div class="mb-4">
                        <label class="block mb-2 text-sm font-medium text-gray-700">
                            Judul Tugas <span class="text-red-500">*</span>
                        </label>
                        <input type="text" name="title" value="{{ old('title', $task->title) }}"
                            class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-teal-500">
                    </div>

                    <div class="mb-4">
                        <label class="block mb-2 text-sm font-medium text-gray-700">Deskripsi</label>
                        <textarea name="description" rows="3"
                            class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-teal-500">{{ old('description', $task->description) }}</textarea>
                    </div>

                    <div class="grid grid-cols-1 gap-4 mb-4 sm:grid-cols-2">
                        <div>
                            <label class="block mb-2 text-sm font-medium text-gray-700">Satuan</label>
                            <input type="text" name="unit" @disabled($coreLockReason) value="{{ old('unit', $task->unit) }}"
                                class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-teal-500">
                        </div>
                        <div>
                            <label class="block mb-2 text-sm font-medium text-gray-700">Divisi</label>
                            <select name="division_scope"
                                class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-teal-500">
                                <option value="">— Tidak spesifik —</option>
                                @foreach (($task->division_scope ? $divisions->where('id', $task->division_scope) : $divisions) as $division)
                                    <option value="{{ $division->id }}"
                                        {{ old('division_scope', $task->division_scope) == $division->id ? 'selected' : '' }}>
                                        {{ $division->name }}
                                    </option>
                                @endforeach
                            </select>
                        </div>
                    </div>

                    <div class="mb-6">
                        <label class="block mb-2 text-sm font-medium text-gray-700">Tugas Referensi</label>
                        <select name="reference_task_id"
                            class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-teal-500">
                            <option value="">— Tidak ada —</option>
                            @foreach ($previousTasks as $prev)
                                <option value="{{ $prev->id }}"
                                    {{ old('reference_task_id', $task->reference_task_id) == $prev->id ? 'selected' : '' }}>
                                    {{ $prev->title }}
                                </option>
                            @endforeach
                        </select>
                    </div>

                    <fieldset @disabled($coreLockReason) x-data="{ trackingMode: @js(old('tracking_mode',$task->tracking_mode)), repeatMode: @js(old('repeat_mode',$task->repeat_mode)), proportional: @js(old('numeric_scoring',$task->numeric_scoring ?? 'threshold') === 'proportional') }" class="p-4 mb-6 border border-gray-200 rounded-xl disabled:opacity-60">
                        <legend class="px-2 text-sm font-semibold text-gray-800">Pengaturan inti tugas</legend>
                        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                            <label class="block text-sm font-medium text-gray-700">Jenis Penilaian
                                <select name="tracking_mode" x-model="trackingMode" class="block w-full mt-2 border-gray-300 rounded-lg">
                                    <option value="numeric" @selected(($coreLockReason ? $task->tracking_mode : old('tracking_mode', $task->tracking_mode)) === 'numeric')>Numerik - hasil berupa angka</option>
                                    <option value="checklist" @selected(($coreLockReason ? $task->tracking_mode : old('tracking_mode', $task->tracking_mode)) === 'checklist')>Checklist - diterima / tidak diterima</option>
                                    <option value="text" @selected(($coreLockReason ? $task->tracking_mode : old('tracking_mode', $task->tracking_mode)) === 'text')>Teks - laporan tertulis (diterima / tidak diterima)</option>
                                </select>
                            </label>
                            <label class="block text-sm font-medium text-gray-700">Mode Tugas
                                <select name="repeat_mode" x-model="repeatMode" class="block w-full mt-2 border-gray-300 rounded-lg">
                                    <option value="once" @selected(($coreLockReason ? $task->repeat_mode : old('repeat_mode', $task->repeat_mode)) === 'once')>Sekali selesai</option>
                                    <option value="daily_split" @selected(($coreLockReason ? $task->repeat_mode : old('repeat_mode', $task->repeat_mode)) === 'daily_split')>Harian</option>
                                    <option value="cumulative" @selected(($coreLockReason ? $task->repeat_mode : old('repeat_mode', $task->repeat_mode)) === 'cumulative')>Kumulatif</option>
                                </select>
                            </label>
                            <label class="block text-sm font-medium text-gray-700">Jenis Satuan
                                <select name="unit_type" class="block w-full mt-2 border-gray-300 rounded-lg">
                                    <option value="number" @selected(($coreLockReason ? $task->unit_type : old('unit_type', $task->unit_type)) === 'number')>Angka</option>
                                    <option value="currency" @selected(($coreLockReason ? $task->unit_type : old('unit_type', $task->unit_type)) === 'currency')>Rupiah</option>
                                    <option value="percent" @selected(($coreLockReason ? $task->unit_type : old('unit_type', $task->unit_type)) === 'percent')>Persen</option>
                                </select>
                            </label>
                            <label class="block text-sm font-medium text-gray-700">Diisi Oleh
                                <select name="input_by" class="block w-full mt-2 border-gray-300 rounded-lg">
                                    <option value="self" @selected(($coreLockReason ? $task->input_by : old('input_by', $task->input_by)) === 'self')>Penerima tugas (FO / pengisi)</option>
                                    <option value="supervisor" @selected(($coreLockReason ? $task->input_by : old('input_by', $task->input_by)) === 'supervisor')>Atasan / penilai</option>
                                </select>
                            </label>
                            <label class="block text-sm font-medium text-gray-700">Lampiran
                                <select name="attachment_policy" class="block w-full mt-2 border-gray-300 rounded-lg">
                                    <option value="none" @selected(($coreLockReason ? $task->attachment_policy : old('attachment_policy', $task->attachment_policy)) === 'none')>Tidak menggunakan lampiran</option>
                                    <option value="optional" @selected(($coreLockReason ? $task->attachment_policy : old('attachment_policy', $task->attachment_policy)) === 'optional')>Opsional</option>
                                    <option value="required" @selected(($coreLockReason ? $task->attachment_policy : old('attachment_policy', $task->attachment_policy)) === 'required')>Wajib</option>
                                </select>
                            </label>
                            <label class="block text-sm font-medium text-gray-700">Tanggal Mulai
                                <input type="date" name="period_start" value="{{ old('period_start', $task->period_start?->format('Y-m-d')) }}" required class="block w-full mt-2 border-gray-300 rounded-lg">
                            </label>
                            <label class="block text-sm font-medium text-gray-700">Tanggal Selesai
                                <input type="date" name="period_end" value="{{ old('period_end', $task->period_end?->format('Y-m-d')) }}" required class="block w-full mt-2 border-gray-300 rounded-lg">
                            </label>
                        </div>
                        <div class="mt-4">@include('tasks.partials.numeric-scoring')</div>
                        <p class="mt-4 text-xs leading-relaxed text-gray-500">Target personal diatur melalui Bobot Personal. Metode terkunci setelah tugas memiliki isian atau keputusan.</p>
                    </fieldset>

                    <label class="block mb-4 text-sm">Bobot asli tugas dalam divisi (%)<input type="number" name="default_weight" min="0.01" max="100" step="0.01" value="{{ old('default_weight',$task->default_weight) }}" class="block w-full border-gray-300 rounded-lg"></label><p class="mb-4 text-xs text-gray-500">Perubahan default berlaku bagi penerima aktif yang masih memakai default lama. Bobot personal yang berbeda tetap dipertahankan. Divisi tugas tidak dapat dipindahkan setelah penugasan.</p>
                    <div class="flex justify-end gap-3">
                        <a href="{{ route('tasks.show', $task->id) }}"
                            class="px-6 py-2 text-gray-700 transition bg-gray-200 rounded-lg hover:bg-gray-300">
                            Batal
                        </a>
                        <button type="submit"
                            class="px-6 py-2 text-white transition bg-teal-500 rounded-lg hover:bg-teal-600">
                            💾 Simpan Perubahan
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</x-app-layout>
