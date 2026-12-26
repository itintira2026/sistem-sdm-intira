<form method="GET" action="{{ route('user-templates.index') }}"
                class="flex flex-wrap items-end gap-3 p-5 bg-white border border-gray-200 rounded-xl">
                @if (count($kinds) > 1)
                    <div>
                        <label class="block mb-1 text-xs font-medium text-gray-500">Jabatan</label>
                        <select name="kind" onchange="this.form.submit()"
                            class="px-3 py-2 text-sm border border-gray-300 rounded-lg">
                            @foreach ($kinds as $key => $label)
                                <option value="{{ $key }}" {{ $kind === $key ? 'selected' : '' }}>
                                    {{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                @else
                    <input type="hidden" name="kind" value="{{ $kind }}">
                @endif
                <div class="min-w-0 w-full sm:w-auto sm:flex-1">
                    <label class="block mb-1 text-xs font-medium text-gray-500">Orang yang dinilai</label>
                    <select name="user_id" onchange="this.form.submit()"
                        class="w-full min-w-0 max-w-full px-3 py-2 text-sm border border-gray-300 rounded-lg">
                        @foreach ($subjects as $s)
                            <option value="{{ $s->id }}" {{ $subject->id === $s->id ? 'selected' : '' }}>
                                {{ $s->name }} ({{ $s->division?->name ?? 'tanpa divisi' }}) — {{ $templateStatuses[$s->id]['label'] ?? 'Belum disusun' }}
                            </option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="block mb-1 text-xs font-medium text-gray-500">Bulan</label>
                    <input type="month" name="month" value="{{ $month->format('Y-m') }}"
                        onchange="this.form.submit()" class="px-3 py-2 text-sm border border-gray-300 rounded-lg">
                </div>
            </form>
