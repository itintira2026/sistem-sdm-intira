<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <h2 class="text-xl font-semibold text-gray-800">📝 Laporan Harian</h2>
                <p class="mt-1 text-sm text-gray-500">
                    {{ auth()->user()->name }} · {{ $today->translatedFormat('l, d F Y') }} · {{ $tz }}
                </p>
            </div>
            <a href="{{ route('role-daily.overview') }}"
                class="px-4 py-2 text-sm text-gray-700 bg-white border border-gray-300 rounded-lg hover:bg-gray-50">
                👀 Lihat laporan
            </a>
        </div>
    </x-slot>

    <div class="py-8">
        <div class="max-w-3xl mx-auto space-y-4 sm:px-6 lg:px-8">

            @if (session('success'))
                <div class="p-4 text-green-700 bg-green-100 rounded-lg">{{ session('success') }}</div>
            @endif
            @if (session('error'))
                <div class="p-4 text-red-700 bg-red-100 rounded-lg">{{ session('error') }}</div>
            @endif
            @if ($errors->any())
                <div class="p-4 text-red-700 bg-red-100 rounded-lg">
                    <p class="font-semibold">Laporan belum tersimpan:</p>
                    <ul class="mt-1 ml-4 list-disc">
                        @foreach ($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                    @if (old('keterangan') !== null || $errors->has('keterangan'))
                        <p class="mt-2 text-xs">File yang dipilih sebelumnya perlu dipilih ulang.</p>
                    @endif
                </div>
            @endif

            {{-- Status --}}
            <div class="grid grid-cols-1 gap-3 md:grid-cols-3">
                <div class="p-4 bg-white border border-gray-200 rounded-xl">
                    <p class="text-[10px] font-semibold tracking-wider text-gray-500 uppercase">Status hari ini</p>
                    @if ($report)
                        <p class="text-lg font-medium text-green-700">✅ Sudah tersimpan</p>
                        <p class="text-[11px] text-gray-400">{{ $report->saved_at?->setTimezone($tz)->format('H:i') }}
                            {{ $tz }}</p>
                    @else
                        <p class="text-lg font-medium text-yellow-700">⏳ Belum diisi</p>
                    @endif
                </div>
                <div class="p-4 bg-white border border-gray-200 rounded-xl">
                    <p class="text-[10px] font-semibold tracking-wider text-gray-500 uppercase">Edit ditutup dalam</p>
                    <p class="text-lg font-medium text-gray-800" id="countdown" data-seconds="{{ $secondsLeft }}">
                        --:--:--</p>
                    <p class="text-[11px] text-gray-400">pukul 00:00 {{ $tz }}</p>
                </div>
                <div class="p-4 bg-white border border-gray-200 rounded-xl">
                    <p class="text-[10px] font-semibold tracking-wider text-gray-500 uppercase">Kepatuhan bulan ini</p>
                    @if ($attendance['total'] > 0)
                        <p class="text-lg font-medium text-gray-800">{{ $attendance['done'] }} /
                            {{ $attendance['total'] }} hari kerja</p>
                        <p class="text-[11px] text-gray-400">{{ round($attendance['ratio'] * 100, 1) }}%</p>
                    @else
                        <p class="text-lg font-medium text-gray-400">-</p>
                        <p class="text-[11px] text-gray-400">hari kerja belum diatur</p>
                    @endif
                </div>
            </div>

            @if ($items->isEmpty())
                <div class="p-4 text-sm text-blue-700 rounded-lg bg-blue-50">
                    ℹ️ Belum ada isian khusus untuk Anda bulan ini. Cukup simpan laporan, kehadiran tetap tercatat.
                    Kadiv dapat menambahkan isian lewat template.
                </div>
            @endif

            <form method="POST" action="{{ route('role-daily.save') }}" enctype="multipart/form-data"
                class="space-y-4">
                @csrf

                @foreach ($items->groupBy(fn($i) => $i->field->category->name ?? 'Lainnya') as $categoryName => $group)
                    <div class="bg-white rounded-lg shadow-sm">
                        <div class="px-5 py-3 border-b border-gray-100">
                            <h3 class="text-sm font-semibold text-gray-700">{{ $categoryName }}</h3>
                        </div>
                        <div class="p-5 space-y-5">
                            @foreach ($group as $item)
                                @php
                                    $f = $item->field;
                                    $name = "field_{$f->id}";
                                    $entry = $entries->get($f->id);
                                @endphp

                                @if ($f->input_type === 'number')
                                    <div>
                                        <label class="block mb-1 text-sm font-medium text-gray-700">
                                            {{ $f->name }} @if ($f->is_required)
                                                <span class="text-red-500">*</span>
                                            @endif
                                        </label>
                                        <input type="number" name="{{ $name }}" min="0" step="any"
                                            value="{{ old($name, $entry?->value_number) }}"
                                            placeholder="{{ $f->placeholder }}"
                                            class="w-full px-4 py-2 text-sm border border-gray-300 rounded-lg focus:ring-2 focus:ring-teal-500">
                                        @if ($f->help_text)
                                            <p class="mt-1 text-xs text-gray-400">{{ $f->help_text }}</p>
                                        @endif
                                    </div>
                                @elseif ($f->input_type === 'checkbox')
                                    <label class="flex items-start gap-3">
                                        <input type="hidden" name="{{ $name }}" value="0">
                                        <input type="checkbox" name="{{ $name }}" value="1"
                                            {{ old($name, $entry?->value_boolean) ? 'checked' : '' }}
                                            class="w-5 h-5 mt-0.5 text-teal-600 border-gray-300 rounded">
                                        <span>
                                            <span class="text-sm font-medium text-gray-700">{{ $f->name }}</span>
                                            @if ($f->help_text)
                                                <span class="block text-xs text-gray-400">{{ $f->help_text }}</span>
                                            @endif
                                        </span>
                                    </label>
                                @elseif ($f->input_type === 'text')
                                    <div>
                                        <label class="block mb-1 text-sm font-medium text-gray-700">
                                            {{ $f->name }} @if ($f->is_required)
                                                <span class="text-red-500">*</span>
                                            @endif
                                        </label>
                                        <textarea name="{{ $name }}" rows="2" maxlength="1000" placeholder="{{ $f->placeholder }}"
                                            class="w-full px-4 py-2 text-sm border border-gray-300 rounded-lg focus:ring-2 focus:ring-teal-500">{{ old($name, $entry?->value_text) }}</textarea>
                                        @if ($f->help_text)
                                            <p class="mt-1 text-xs text-gray-400">{{ $f->help_text }}</p>
                                        @endif
                                    </div>
                                @elseif ($f->input_type === 'file')
                                    @php
                                        $kind = $fileKind($f);
                                        $accept = [
                                            'image' => '.jpg,.jpeg,.png',
                                            'document' => '.pdf,.xlsx,.docx',
                                            'any' => '.jpg,.jpeg,.png,.pdf,.xlsx,.docx',
                                        ][$kind];
                                        $hint = [
                                            'image' => 'jpg atau png, maks 5 MB per file',
                                            'document' => 'pdf, xlsx, atau docx, maks 10 MB per file',
                                            'any' =>
                                                'gambar (jpg, png) maks 5 MB; dokumen (pdf, xlsx, docx) maks 10 MB',
                                        ][$kind];
                                        $current = $report
                                            ? $report->attachments->where('field_id', $f->id)
                                            : collect();
                                    @endphp
                                    <div>
                                        <label class="block mb-1 text-sm font-medium text-gray-700">
                                            {{ $f->name }} @if ($f->is_required)
                                                <span class="text-red-500">*</span>
                                            @endif
                                        </label>
                                        <input type="file" name="file_{{ $f->id }}[]" multiple
                                            accept="{{ $accept }}"
                                            class="w-full text-sm text-gray-500 file:mr-3 file:py-2 file:px-4 file:rounded-lg file:border-0 file:text-sm file:font-semibold file:bg-teal-50 file:text-teal-700">
                                        <p class="mt-1 text-xs text-gray-400">
                                            {{ ucfirst($hint) }}. Maksimal
                                            {{ config('daily_report_fo.daily_report.attachments.max_per_field') }} file
                                            per isian.
                                        </p>
                                        @if ($f->help_text)
                                            <p class="text-xs text-gray-400">{{ $f->help_text }}</p>
                                        @endif

                                        @if ($current->isNotEmpty())
                                            <div class="grid grid-cols-2 gap-3 mt-3 sm:grid-cols-3">
                                                @foreach ($current as $a)
                                                    <div class="p-2 border border-gray-200 rounded-lg">
                                                        @if ($a->isImage())
                                                            <a href="{{ route('role-daily.attachment', $a) }}"
                                                                target="_blank">
                                                                <img src="{{ route('role-daily.attachment', $a) }}"
                                                                    alt=""
                                                                    class="object-cover w-full h-24 rounded">
                                                            </a>
                                                        @else
                                                            <a href="{{ route('role-daily.attachment', $a) }}"
                                                                class="block py-6 text-xs text-center text-teal-700 rounded bg-teal-50">
                                                                📄 Unduh
                                                            </a>
                                                        @endif
                                                        <p class="mt-1 text-xs text-gray-600 truncate">
                                                            {{ $a->original_name }}</p>
                                                        <p class="text-[10px] text-gray-400">{{ $a->formattedSize() }}
                                                        </p>
                                                        <button type="submit" form="del-{{ $a->id }}"
                                                            class="mt-1 text-[11px] text-red-600 hover:underline">Hapus</button>
                                                    </div>
                                                @endforeach
                                            </div>
                                        @endif
                                    </div>
                                @endif
                            @endforeach
                        </div>
                    </div>
                @endforeach

                <div class="p-5 bg-white rounded-lg shadow-sm">
                    <label class="block mb-1 text-sm font-medium text-gray-700">Keterangan (opsional)</label>
                    <textarea name="keterangan" rows="3" maxlength="1000"
                        class="w-full px-4 py-2 text-sm border border-gray-300 rounded-lg focus:ring-2 focus:ring-teal-500">{{ old('keterangan', $report?->keterangan) }}</textarea>
                </div>

                <div class="flex justify-end">
                    <button type="submit" class="px-6 py-2 text-white bg-teal-600 rounded-lg hover:bg-teal-700">
                        💾 {{ $report ? 'Perbarui laporan' : 'Simpan laporan' }}
                    </button>
                </div>
            </form>

            {{-- Form hapus lampiran (di luar form utama supaya tidak bersarang) --}}
            @if ($report)
                @foreach ($report->attachments as $a)
                    <form id="del-{{ $a->id }}" method="POST"
                        action="{{ route('role-daily.attachment.destroy', $a) }}"
                        onsubmit="return confirm('Hapus lampiran ini?')">
                        @csrf @method('DELETE')
                    </form>
                @endforeach
            @endif

        </div>
    </div>

    <script>
        (function() {
            const el = document.getElementById('countdown');
            let s = parseInt(el.dataset.seconds, 10);

            function tick() {
                if (s <= 0) {
                    el.textContent = '00:00:00';
                    setTimeout(() => location.reload(), 1500);
                    return;
                }
                const h = Math.floor(s / 3600),
                    m = Math.floor((s % 3600) / 60),
                    x = s % 60;
                el.textContent = [h, m, x].map(n => String(n).padStart(2, '0')).join(':');
                s--;
                setTimeout(tick, 1000);
            }
            tick();
        })();
    </script>
</x-app-layout>
