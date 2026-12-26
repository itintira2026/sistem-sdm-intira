<x-app-layout>
    <x-slot name="header">
        <h2 class="text-xl font-semibold text-gray-800">👀 Laporan Harian {{ $roles[$role] }}</h2>
        <p class="mt-1 text-sm text-gray-500">Yang tampil hanya yang menjadi tanggung jawab Anda.</p>
    </x-slot>

    @php
        $num = fn($v) => rtrim(rtrim(number_format((float) $v, 2, ',', '.'), '0'), ',');
    @endphp

    <div class="py-8">
        <div class="max-w-5xl mx-auto space-y-4 sm:px-6 lg:px-8">

            <form method="GET" action="{{ route('role-daily.overview') }}"
                class="flex flex-wrap items-end gap-3 p-4 bg-white rounded-lg shadow-sm">
                <div>
                    <label class="block mb-1 text-xs font-medium text-gray-500">Jabatan</label>
                    <select name="role" onchange="this.form.submit()"
                        class="px-3 py-2 text-sm border border-gray-300 rounded-lg">
                        @foreach ($roles as $key => $label)
                            <option value="{{ $key }}" {{ $role === $key ? 'selected' : '' }}>
                                {{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="block mb-1 text-xs font-medium text-gray-500">Tanggal</label>
                    <input type="date" name="date" value="{{ $date }}" onchange="this.form.submit()"
                        class="px-3 py-2 text-sm border border-gray-300 rounded-lg">
                </div>
                <p class="ml-auto text-sm text-gray-600">
                    Sudah lapor: <strong>{{ $reported }}</strong> dari <strong>{{ $owners->count() }}</strong>
                </p>
            </form>

            @forelse ($owners as $owner)
                @php $r = $reports->get($owner->id); @endphp
                <div class="p-5 bg-white rounded-lg shadow-sm">
                    <div class="flex flex-wrap items-start justify-between gap-2">
                        <div>
                            <p class="font-semibold text-gray-800">{{ $owner->name }}</p>
                            <p class="text-xs text-gray-400">{{ $owner->username }} ·
                                {{ $branches->get($owner->id, '-') ?: '-' }}</p>
                        </div>
                        @if ($r)
                            <span class="px-2 py-1 text-xs font-semibold text-green-700 bg-green-100 rounded-full">
                                ✅ Sudah lapor {{ $r->saved_at?->format('H:i') }}
                            </span>
                        @else
                            <span class="px-2 py-1 text-xs font-semibold text-yellow-700 bg-yellow-100 rounded-full">⏳
                                Belum lapor</span>
                        @endif
                    </div>

                    @if ($r)
                        @if ($r->entries->isNotEmpty())
                            <dl class="mt-3 space-y-1 text-sm">
                                @foreach ($r->entries as $e)
                                    <div class="flex gap-3">
                                        <dt class="w-48 text-gray-500 shrink-0">{{ $e->field->name }}</dt>
                                        <dd class="text-gray-800">
                                            @if ($e->field->input_type === 'checkbox')
                                                {{ $e->value_boolean ? 'Ya' : 'Tidak' }}
                                            @elseif ($e->field->input_type === 'number')
                                                {{ $num($e->value_number) }}
                                            @else
                                                {{ $e->value_text }}
                                            @endif
                                        </dd>
                                    </div>
                                @endforeach
                            </dl>
                        @endif

                        @if ($r->keterangan)
                            <p class="mt-3 text-sm text-gray-600"><span class="text-gray-400">Keterangan:</span>
                                {{ $r->keterangan }}</p>
                        @endif

                        @if ($r->attachments->isNotEmpty())
                            <div class="grid grid-cols-3 gap-3 mt-3 sm:grid-cols-5">
                                @foreach ($r->attachments as $a)
                                    <div class="p-1 border border-gray-200 rounded">
                                        @if ($a->isImage())
                                            <a href="{{ route('role-daily.attachment', $a) }}" target="_blank">
                                                <img src="{{ route('role-daily.attachment', $a) }}" alt=""
                                                    class="object-cover w-full h-20 rounded">
                                            </a>
                                        @else
                                            <a href="{{ route('role-daily.attachment', $a) }}"
                                                class="block py-5 text-xs text-center text-teal-700 rounded bg-teal-50">📄
                                                Unduh</a>
                                        @endif
                                        <p class="mt-1 text-[10px] text-gray-500 truncate">{{ $a->original_name }}</p>
                                    </div>
                                @endforeach
                            </div>
                        @endif
                    @endif
                </div>
            @empty
                <div class="p-10 text-center text-gray-400 bg-white rounded-lg shadow-sm">
                    Tidak ada {{ $roles[$role] }} yang menjadi tanggung jawab Anda.
                </div>
            @endforelse

        </div>
    </div>
</x-app-layout>
