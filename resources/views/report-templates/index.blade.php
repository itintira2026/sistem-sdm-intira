<x-app-layout>
    <x-slot name="header">
        <h2 class="text-xl font-semibold text-gray-800">🧩 Template Laporan</h2>
        <p class="mt-1 text-sm text-gray-500">
            Susun field dan penanda KPI per role untuk bagian divisi
            <strong>{{ $divisions[$divisionKey] }}</strong>
        </p>
    </x-slot>

    @php
        $ctx = ['role' => $role, 'month' => $month->format('Y-m'), 'division' => $divisionKey];
        $sel = 'w-full px-2 py-1 text-xs border border-gray-300 rounded';
    @endphp

    <div class="py-8">
        <div class="mx-auto space-y-4 max-w-7xl sm:px-6 lg:px-8">

            @if (session('success'))
                <div class="p-4 text-green-700 bg-green-100 rounded-lg">{{ session('success') }}</div>
            @endif
            @if (session('error'))
                <div class="p-4 text-red-700 bg-red-100 rounded-lg">{{ session('error') }}</div>
            @endif
            @if ($errors->any())
                <div class="p-4 text-red-700 bg-red-100 rounded-lg">
                    <ul class="ml-4 list-disc">
                        @foreach ($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif
            <details class="p-4 bg-white rounded-lg shadow-sm">
                <summary class="text-sm font-semibold text-gray-700 cursor-pointer">ℹ️ Penjelasan rumus</summary>
                <div class="mt-3 space-y-3">
                    @foreach (config('daily_report_fo.formulas') as $key => $label)
                        @php $help = config("daily_report_fo.formula_help.{$key}"); @endphp
                        <div class="text-sm">
                            <p class="font-medium text-gray-800">{{ $label }}</p>
                            <p class="text-gray-600">{{ $help['desc'] }}</p>
                            <p class="text-xs text-gray-500">Contoh: {{ $help['example'] }}</p>
                            <p class="text-xs text-gray-400">Kolom upload: {{ $help['columns'] }}</p>
                        </div>
                    @endforeach
                </div>
            </details>

            {{-- Filter --}}
            <form method="GET" action="{{ route('report-templates.index') }}"
                class="flex flex-wrap items-end gap-3 p-4 bg-white rounded-lg shadow-sm">
                <div>
                    <label class="block mb-1 text-xs font-medium text-gray-500">Role</label>
                    <select name="role" onchange="this.form.submit()"
                        class="px-3 py-2 text-sm border border-gray-300 rounded-lg">
                        @foreach ($roles as $key => $label)
                            <option value="{{ $key }}" {{ $role === $key ? 'selected' : '' }}>
                                {{ $label }}
                            </option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="block mb-1 text-xs font-medium text-gray-500">Bulan</label>
                    <input type="month" name="month" value="{{ $month->format('Y-m') }}"
                        onchange="this.form.submit()" class="px-3 py-2 text-sm border border-gray-300 rounded-lg">
                </div>
                @if ($isSuperadmin)
                    <div>
                        <label class="block mb-1 text-xs font-medium text-gray-500">Divisi</label>
                        <select name="division" onchange="this.form.submit()"
                            class="px-3 py-2 text-sm border border-gray-300 rounded-lg">
                            @foreach ($divisions as $key => $label)
                                <option value="{{ $key }}" {{ $divisionKey === $key ? 'selected' : '' }}>
                                    {{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                @endif
            </form>

            {{-- Status + aksi --}}
            <div class="flex flex-wrap items-center justify-between gap-3 p-4 bg-white rounded-lg shadow-sm">
                <div class="text-sm text-gray-600">
                    Template <strong>{{ $roles[$role] }}</strong> ·
                    <strong>{{ $month->translatedFormat('F Y') }}</strong> ·
                    Draf: <strong>{{ $draftCount }}</strong> · Aktif: <strong>{{ $activeCount }}</strong>
                    @if (!$editable)
                        <span class="ml-2 text-xs font-semibold text-red-600">Bulan lewat, hanya bisa dilihat</span>
                    @endif
                </div>
                <div class="flex flex-wrap gap-2">
                    <form method="POST" action="{{ route('report-templates.copy') }}">
                        @csrf
                        @foreach ($ctx as $k => $v)
                            <input type="hidden" name="{{ $k }}" value="{{ $v }}">
                        @endforeach
                        <button type="submit" {{ $editable ? '' : 'disabled' }}
                            class="px-3 py-2 text-sm text-gray-700 border border-gray-300 rounded-lg hover:bg-gray-50 disabled:opacity-40">
                            📋 Salin dari bulan lalu
                        </button>
                    </form>
                    <form method="POST" action="{{ route('report-templates.activate') }}"
                        onsubmit="return confirm('Aktifkan dan kunci template bagian ini untuk bulan ini?')">
                        @csrf
                        @foreach ($ctx as $k => $v)
                            <input type="hidden" name="{{ $k }}" value="{{ $v }}">
                        @endforeach
                        <button type="submit" {{ $editable && $draftCount > 0 ? '' : 'disabled' }}
                            class="px-3 py-2 text-sm text-white bg-teal-600 rounded-lg hover:bg-teal-700 disabled:opacity-40">
                            ✅ Aktifkan
                        </button>
                    </form>
                    @if ($isSuperadmin)
                        <form method="POST" action="{{ route('report-templates.reopen') }}"
                            onsubmit="return confirm('Buka kunci semua item aktif bagian ini?')">
                            @csrf
                            @foreach ($ctx as $k => $v)
                                <input type="hidden" name="{{ $k }}" value="{{ $v }}">
                            @endforeach
                            <button type="submit" {{ $activeCount > 0 ? '' : 'disabled' }}
                                class="px-3 py-2 text-sm text-red-700 border border-red-300 rounded-lg hover:bg-red-50 disabled:opacity-40">
                                🔓 Buka kunci
                            </button>
                        </form>
                    @endif
                </div>
            </div>

            {{-- Tabel field --}}
            <form method="POST" action="{{ route('report-templates.save') }}">
                @csrf
                @foreach ($ctx as $k => $v)
                    <input type="hidden" name="{{ $k }}" value="{{ $v }}">
                @endforeach

                <div class="overflow-hidden bg-white rounded-lg shadow-sm">
                    @if ($fields->isEmpty())
                        <div class="p-10 text-center text-gray-400">
                            Tidak ada field aktif untuk divisi {{ $divisions[$divisionKey] }}.
                            Atur kolom Divisi Penilaian di master field.
                        </div>
                    @else
                        <div class="overflow-x-auto">
                            <table class="w-full text-sm">
                                <thead class="text-xs text-gray-500 uppercase bg-gray-50">
                                    <tr>
                                        <th class="px-3 py-3 text-left">Field</th>
                                        <th class="px-3 py-3 text-left">Aturan master</th>
                                        <th class="px-3 py-3 text-center">Pakai</th>
                                        <th class="px-3 py-3 text-center">KPI</th>
                                        <th class="px-3 py-3 text-left">Bobot %</th>
                                        <th class="px-3 py-3 text-left">Rumus</th>
                                        <th class="px-3 py-3 text-left">Level</th>
                                        <th class="px-3 py-3 text-left">Kumpul</th>
                                        <th class="px-3 py-3 text-left">Arah</th>
                                        <th class="px-3 py-3 text-left">Batas</th>
                                        <th class="px-3 py-3 text-left">Jenis batas</th>
                                        <th class="px-3 py-3 text-left">Pembanding</th>
                                        <th class="px-3 py-3 text-left">Cakupan</th>
                                        <th class="px-3 py-3 text-left">Sumber nilai</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-gray-100">
                                    @foreach ($fields as $field)
                                        @php
                                            $item = $items->get($field->id);
                                            $locked = $item && $item->isActivated();
                                            $dis = $locked || !$editable ? 'disabled' : '';
                                            $n = "items[{$field->id}]";
                                        @endphp
                                        <tr data-field-row class="{{ $locked ? 'bg-green-50/50' : '' }}">
                                            <td class="px-3 py-2">
                                                <p class="font-medium text-gray-800">{{ $field->name }}</p>
                                                <code class="text-xs text-gray-400">{{ $field->code }}</code>
                                                <span class="text-xs text-gray-400">·
                                                    {{ $field->category->name ?? '-' }}</span>
                                                @if ($locked)
                                                    <span
                                                        class="ml-1 text-[10px] font-semibold text-green-700">AKTIF</span>
                                                @endif
                                            </td>
                                            <td class="px-3 py-2 text-xs text-gray-500">
                                                {{ $field->level === 'branch' ? 'cabang' : 'orang' }} ·
                                                {{ $field->collect_mode === 'latest' ? 'terakhir' : 'jumlah' }} ·
                                                {{ config('daily_report_fo.formulas')[$field->formula] ?? 'tidak dinilai' }}
                                            </td>
                                            <td class="px-3 py-2 text-center">
                                                <input type="checkbox" name="{{ $n }}[use]" value="1"
                                                    {{ $item ? 'checked' : '' }} {{ $dis }}
                                                    class="w-4 h-4 text-teal-600 border-gray-300 rounded">
                                            </td>
                                            <td class="px-3 py-2 text-center">
                                                <input type="checkbox" name="{{ $n }}[kpi]"
                                                    value="1" {{ $item?->is_kpi ? 'checked' : '' }}
                                                    {{ $dis }} onchange="updateWeightTotal()"
                                                    class="w-4 h-4 text-teal-600 border-gray-300 rounded kpi-cb">
                                            </td>
                                            <td class="px-3 py-2">
                                                <input type="number" name="{{ $n }}[weight]"
                                                    min="0" max="100" step="0.01"
                                                    value="{{ $item?->weight }}" {{ $dis }}
                                                    oninput="updateWeightTotal()"
                                                    class="w-20 px-2 py-1 text-xs border border-gray-300 rounded weight-in">
                                            </td>
                                            <td class="px-3 py-2">
                                                <select name="{{ $n }}[formula]" {{ $dis }}
                                                    class="{{ $sel }}">
                                                    <option value="">Ikut master</option>
                                                    @foreach (config('daily_report_fo.formulas') as $key => $label)
                                                        <option value="{{ $key }}"
                                                            {{ $item?->formula === $key ? 'selected' : '' }}>
                                                            {{ $label }}</option>
                                                    @endforeach
                                                </select>
                                            </td>
                                            <td class="px-3 py-2">
                                                <select name="{{ $n }}[level]" {{ $dis }}
                                                    class="{{ $sel }}">
                                                    <option value="">Ikut master</option>
                                                    <option value="user"
                                                        {{ $item?->level === 'user' ? 'selected' : '' }}>Per orang
                                                    </option>
                                                    <option value="branch"
                                                        {{ $item?->level === 'branch' ? 'selected' : '' }}>Per cabang
                                                    </option>
                                                </select>
                                            </td>
                                            <td class="px-3 py-2">
                                                <select name="{{ $n }}[collect_mode]" {{ $dis }}
                                                    class="{{ $sel }}">
                                                    <option value="">Ikut master</option>
                                                    <option value="sum"
                                                        {{ $item?->collect_mode === 'sum' ? 'selected' : '' }}>Dijumlah
                                                    </option>
                                                    <option value="latest"
                                                        {{ $item?->collect_mode === 'latest' ? 'selected' : '' }}>Nilai
                                                        terakhir</option>
                                                </select>
                                            </td>
                                            <td class="px-3 py-2">
                                                <select name="{{ $n }}[direction]" {{ $dis }}
                                                    class="{{ $sel }}">
                                                    <option value="">Ikut master</option>
                                                    <option value="higher_better"
                                                        {{ $item?->direction === 'higher_better' ? 'selected' : '' }}>
                                                        Makin besar bagus</option>
                                                    <option value="lower_better"
                                                        {{ $item?->direction === 'lower_better' ? 'selected' : '' }}>
                                                        Makin kecil bagus</option>
                                                </select>
                                            </td>
                                            <td class="px-3 py-2">
                                                <input type="number" name="{{ $n }}[limit]"
                                                    min="0" step="0.0001"
                                                    value="{{ $item?->limit_value !== null ? (float) $item->limit_value : '' }}"
                                                    {{ $dis }}
                                                    class="w-24 px-2 py-1 text-xs border border-gray-300 rounded">
                                            </td>
                                            <td class="px-3 py-2">
                                                <select name="{{ $n }}[limit_mode]" {{ $dis }}
                                                    class="{{ $sel }}">
                                                    @foreach (config('daily_report_fo.limit_modes') as $key => $label)
                                                        <option value="{{ $key }}"
                                                            {{ ($item?->limit_mode ?? 'absolute') === $key ? 'selected' : '' }}>
                                                            {{ $label }}</option>
                                                    @endforeach
                                                </select>
                                            </td>
                                            <td class="px-3 py-2">
                                                <select name="{{ $n }}[limit_base]" {{ $dis }}
                                                    class="{{ $sel }}">
                                                    <option value="">-</option>
                                                    @foreach ($fields as $f)
                                                        @if ($f->id !== $field->id)
                                                            <option value="{{ $f->id }}"
                                                                {{ $item?->limit_base_field_id == $f->id ? 'selected' : '' }}>
                                                                {{ $f->name }}</option>
                                                        @endif
                                                    @endforeach
                                                </select>
                                            </td>
                                            <td class="px-3 py-2">
                                                <select name="{{ $n }}[rollup]" {{ $dis }}
                                                    class="{{ $sel }}">
                                                    @foreach (config('daily_report_fo.rollups') as $key => $label)
                                                        <option value="{{ $key }}"
                                                            {{ ($item?->rollup ?? 'self') === $key ? 'selected' : '' }}>
                                                            {{ $label }}</option>
                                                    @endforeach
                                                </select>
                                            </td>
                                            <td class="px-3 py-2">
                                                @if ($field->input_type === 'number')
                                                    <select name="{{ $n }}[auto_source]"
                                                        {{ $dis }} class="{{ $sel }}">
                                                        <option value="">Ikut master</option>
                                                        @foreach (config('daily_report_fo.auto_sources') as $key => $label)
                                                            <option value="{{ $key }}"
                                                                {{ $item?->auto_source === $key ? 'selected' : '' }}>
                                                                {{ $label }}</option>
                                                        @endforeach
                                                    </select>
                                                @else
                                                    <span class="text-xs text-gray-300">-</span>
                                                @endif
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                            <p class="px-4 py-2 text-xs text-gray-500">
                                Total bobot KPI: <strong id="weightTotal">0</strong>%
                                <span id="weightHint" class="ml-1"></span>
                            </p>
                        </div>

                        @if ($editable)
                            <div class="flex justify-end px-4 py-3 border-t border-gray-100">
                                <button type="submit"
                                    class="px-5 py-2 text-sm text-white bg-teal-600 rounded-lg hover:bg-teal-700">
                                    💾 Simpan draf
                                </button>
                            </div>
                        @endif
                    @endif
                </div>
            </form>

        </div>
    </div>

    <script>
        function updateWeightTotal() {
            let total = 0,
                filled = 0,
                kpi = 0;

            document.querySelectorAll('tr[data-field-row]').forEach(tr => {
                const cb = tr.querySelector('.kpi-cb');
                const w = tr.querySelector('.weight-in');
                if (!cb || !cb.checked) return;
                kpi++;
                if (w && w.value !== '') {
                    filled++;
                    total += parseFloat(w.value) || 0;
                }
            });

            total = Math.round(total * 100) / 100;
            document.getElementById('weightTotal').textContent = total;

            const hint = document.getElementById('weightHint');
            if (filled === 0) {
                hint.textContent = kpi ? '(tanpa bobot: semua field KPI sama rata)' : '';
                hint.className = 'ml-1 text-gray-400';
            } else if (filled !== kpi) {
                hint.textContent = '(ada field KPI yang belum berbobot)';
                hint.className = 'ml-1 text-red-600';
            } else if (Math.abs(total - 100) > 0.01) {
                hint.textContent = '(harus 100% agar bisa diaktifkan)';
                hint.className = 'ml-1 text-red-600';
            } else {
                hint.textContent = '(sudah 100%)';
                hint.className = 'ml-1 text-green-600';
            }
        }
        document.addEventListener('DOMContentLoaded', updateWeightTotal);
    </script>
</x-app-layout>
