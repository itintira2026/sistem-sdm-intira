@switch($control)
@case('use')
<input type="checkbox" data-indicator-use name="{{ $n }}[use]" value="1"
{{ $item ? 'checked' : '' }} {{ $dis }}
class="w-4 h-4 text-teal-600 border-gray-300 rounded">
@break
@case('kpi')
<input type="checkbox" name="{{ $n }}[kpi]"
value="1" {{ $item?->is_kpi ? 'checked' : '' }}
{{ $dis }}
class="w-4 h-4 text-teal-600 border-gray-300 rounded kpi-cb">
@break
@case('weight')
<input type="number" data-indicator-weight name="{{ $n }}[weight]"
min="0" max="100" step="0.01"
value="{{ $item?->weight }}" {{ $dis }}
class="w-full px-3 py-2 text-sm border border-gray-300 rounded-lg disabled:bg-gray-50 disabled:text-gray-500">
@break
@case('formula')
@if($personMode)
<select name="{{ $n }}[formula]" x-model="formula" {{ $dis }}
class="{{ $sel }}">
<option value="">Ikuti pengaturan awal</option>
@foreach (config('daily_report_fo.user_template_formulas') as $key)
<option value="{{ $key }}"
{{ $item?->formula === $key ? 'selected' : '' }}>
{{ config("daily_report_fo.formulas.{$key}") }}</option>
@endforeach
</select>
@else
<select name="{{ $n }}[formula]" x-model="formula" {{ $dis }}
class="{{ $sel }}">
<option value="">Ikuti pengaturan awal</option>
@foreach (config('daily_report_fo.formulas') as $key => $label)
<option value="{{ $key }}"
{{ $item?->formula === $key ? 'selected' : '' }}>
{{ $label }}</option>
@endforeach
</select>
@endif
@break
@case('level')
<select name="{{ $n }}[level]" x-model="level" {{ $dis }}
class="{{ $sel }}">
<option value="">Ikuti pengaturan awal</option>
<option value="user"
{{ $item?->level === 'user' ? 'selected' : '' }}>Per orang
</option>
<option value="branch"
{{ $item?->level === 'branch' ? 'selected' : '' }}>Per cabang
</option>
</select>
@break
@case('collect_mode')
<select name="{{ $n }}[collect_mode]" x-model="collect" {{ $dis }}
class="{{ $sel }}">
<option value="">Ikuti pengaturan awal</option>
<option value="sum"
{{ $item?->collect_mode === 'sum' ? 'selected' : '' }}>Dijumlah
</option>
<option value="latest"
{{ $item?->collect_mode === 'latest' ? 'selected' : '' }}>Nilai
terakhir</option>
</select>
@break
@case('direction')
<select name="{{ $n }}[direction]" x-model="direction" {{ $dis }}
class="{{ $sel }}">
<option value="">Ikuti pengaturan awal</option>
<option value="higher_better"
{{ $item?->direction === 'higher_better' ? 'selected' : '' }}>
Makin besar bagus</option>
<option value="lower_better"
{{ $item?->direction === 'lower_better' ? 'selected' : '' }}>
Makin kecil bagus</option>
</select>
@break
@case('limit')
<input type="number" name="{{ $n }}[limit]"
min="0" step="0.0001"
value="{{ $item?->limit_value !== null ? (float) $item->limit_value : '' }}"
{{ $dis }}
class="w-full px-3 py-2 text-sm border border-gray-300 rounded-lg disabled:bg-gray-50 disabled:text-gray-500">
@break
@case('limit_mode')
<select name="{{ $n }}[limit_mode]" {{ $dis }}
class="{{ $sel }}">
@foreach (config('daily_report_fo.limit_modes') as $key => $label)
<option value="{{ $key }}"
{{ ($item?->limit_mode ?? 'absolute') === $key ? 'selected' : '' }}>
{{ $label }}</option>
@endforeach
</select>
@break
@case('limit_base')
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
@break
@case('rollup')
@if($personMode)
<select name="{{ $n }}[rollup]" x-model="rollup" {{ $dis }}
class="{{ $sel }}">
<option value="self"
{{ ($item?->rollup ?? 'self') === 'self' ? 'selected' : '' }}>
Data sendiri</option>
<option value="all"
{{ $item?->rollup === 'all' ? 'selected' : '' }}>Jumlah seluruh
FO</option>
</select>
@else
<select name="{{ $n }}[rollup]" x-model="rollup" {{ $dis }}
class="{{ $sel }}">
@foreach (config('daily_report_fo.rollups') as $key => $label)
<option value="{{ $key }}"
{{ ($item?->rollup ?? 'self') === $key ? 'selected' : '' }}>
{{ $label }}</option>
@endforeach
</select>
@endif
@break
@case('auto_source')
@if ($field->input_type === 'number')
<select name="{{ $n }}[auto_source]" x-model="autoSource"
{{ $dis }} class="{{ $sel }}">
<option value="">Gunakan nilai indikator</option>
@foreach (config('daily_report_fo.auto_sources') as $key => $label)
<option value="{{ $key }}"
{{ $item?->auto_source === $key ? 'selected' : '' }}>
{{ $label }}</option>
@endforeach
</select>
@else
<span class="text-xs text-gray-300">-</span>
@endif
@break
@endswitch
