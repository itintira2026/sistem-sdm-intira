<details class="p-5 bg-white border border-teal-200 rounded-xl" @if($errors->has('new_indicator.*')) open @endif data-create-indicator>
    <summary class="font-semibold text-teal-800 cursor-pointer">Tambah Indikator untuk {{ $subject->division->name }}</summary>
    <p class="mt-3 text-sm text-gray-600">Untuk template {{ $subject->name }}. Divisi pemilik dan kategori mengikuti divisi Kadiv. Indikator baru belum masuk penilaian sampai dipilih dan diaktifkan.</p>
    <form method="POST" action="{{ route('user-templates.fields.store') }}" class="mt-4 space-y-4">
        @csrf @foreach($ctx as $key=>$value)<input type="hidden" name="{{ $key }}" value="{{ $value }}">@endforeach
        <label class="block text-sm font-medium">Nama indikator<input type="text" name="new_indicator[name]" required maxlength="150" value="{{ old('new_indicator.name') }}" class="block w-full mt-1 border-gray-300 rounded-lg"></label>
        <div class="grid gap-4 sm:grid-cols-2">
            <label class="block text-sm font-medium">Tipe isian<select name="new_indicator[input_type]" class="block w-full mt-1 border-gray-300 rounded-lg">@foreach(config('daily_report_fo.input_types',[]) as $value=>$label)<option value="{{ $value }}" @selected(old('new_indicator.input_type','number')===$value)>{{ $label }}</option>@endforeach</select></label>
            <label class="block text-sm font-medium">Sumber nilai<select name="new_indicator[input_source]" class="block w-full mt-1 border-gray-300 rounded-lg"><option value="upload" @selected(old('new_indicator.input_source','upload')==='upload')>Unggahan target dan nilai</option><option value="daily" @selected(old('new_indicator.input_source')==='daily')>Isian laporan harian</option></select></label>
        </div>
        <label class="block text-sm font-medium">Petunjuk pengisian (opsional)<textarea name="new_indicator[help_text]" maxlength="255" class="block w-full mt-1 border-gray-300 rounded-lg">{{ old('new_indicator.help_text') }}</textarea></label>
        <p class="text-xs text-gray-500">Kode dibuat otomatis. Metode penilaian dan bobot dipilih setelah indikator tampil di daftar. Tipe Lampiran hanya untuk sumber laporan harian.</p>
        <button type="submit" class="px-4 py-2 text-sm font-semibold text-white bg-teal-700 rounded-lg">Buat Indikator</button>
    </form>
</details>
