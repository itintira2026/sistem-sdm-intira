<x-app-layout>
<x-slot name="visualTheme">kpi</x-slot>
    <x-slot name="header"><div class="kpi-page-heading"><span class="kpi-heading-icon"><x-kpi.icon name="book" /></span><div class="min-w-0 flex-1"><h1 class="text-lg font-semibold text-gray-900">Kelola Modul Panduan</h1><p class="mt-1 text-sm text-gray-500">Terbitkan atau ganti PDF untuk masing-masing peran.</p></div></div></x-slot>
    <div class="max-w-6xl px-4 py-6 mx-auto space-y-5 sm:px-6">
        @if(session('success'))<p class="p-4 text-sm text-green-800 border border-green-100 rounded-xl bg-green-50" role="status">{{ session('success') }}</p>@endif
        @if($errors->any())<div class="p-4 text-sm text-red-800 border border-red-100 rounded-xl bg-red-50" role="alert"><ul class="pl-5 space-y-1 list-disc">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
        @unless($installed)<p class="p-4 text-sm text-amber-900 rounded-xl bg-amber-50">Penyimpanan modul belum dipasang. Jalankan migrasi modul panduan sebelum mengunggah.</p>@endunless
        <div class="p-5 bg-white border border-gray-200 rounded-xl"><h2 class="text-sm font-semibold text-gray-900">Cara memperbarui modul</h2><p class="mt-2 text-sm leading-relaxed text-gray-600">Pilih kartu peran, unggah PDF maksimal 20 MB, isi versi, lalu terbitkan. File terbaru menggantikan modul aktif setelah berhasil disimpan. Pengguna tetap mengunduh melalui Panduan Sistem.</p><a class="inline-block mt-3 text-sm font-medium text-teal-700 hover:underline" href="{{ route('panduan-sistem.index') }}">Buka Panduan Sistem &rarr;</a></div>
        <div class="grid gap-4 md:grid-cols-2">
            @foreach($modules as $card)
                <section id="module-{{ $card['role'] }}" class="p-5 bg-white border border-gray-200 rounded-xl">
                    <div class="flex flex-wrap items-center justify-between gap-2"><h2 class="font-semibold text-gray-900">Modul {{ $card['label'] }}</h2><span class="px-2 py-1 text-xs rounded-full {{ $card['available'] ? 'bg-teal-50 text-teal-800' : 'bg-gray-100 text-gray-500' }}">{{ $card['available'] ? 'Tersedia' : 'Belum tersedia' }}</span></div>
                    @if($card['available'])
                        <dl class="grid grid-cols-2 gap-2 mt-4 text-xs"><div><dt class="text-gray-500">Versi aktif</dt><dd class="mt-1 font-medium text-gray-800">{{ $card['module']->version }}</dd></div><div><dt class="text-gray-500">Diperbarui</dt><dd class="mt-1 text-gray-800">{{ $card['module']->published_at?->format('d/m/Y H:i') }}</dd></div><div><dt class="text-gray-500">Ukuran file</dt><dd class="mt-1 text-gray-800">{{ number_format($card['module']->file_size / 1048576, 2, ',', '.') }} MB</dd></div><div><dt class="text-gray-500">Pengunggah</dt><dd class="mt-1 text-gray-800">{{ $card['module']->uploader?->name ?? 'Sistem' }}</dd></div></dl>
                        <a class="inline-block mt-3 text-sm font-medium text-teal-700 hover:underline" href="{{ route('guide-modules.download', $card['role']) }}">Unduh versi aktif &rarr;</a>
                    @else<p class="mt-3 text-sm text-gray-500">Unggah PDF pertama untuk peran ini.</p>@endif
                    @if($installed)
                        <form action="{{ route('guide-modules.admin.store', $card['role']) }}" method="POST" enctype="multipart/form-data" class="pt-4 mt-4 space-y-3 border-t border-gray-100">
                            @csrf
                            <label class="block text-sm font-medium text-gray-700">Versi<input name="version" type="text" maxlength="24" required value="{{ $card['module']->version ?? '1.0' }}" placeholder="1.0 atau 1.1" class="block w-full mt-1 text-sm border-gray-300 rounded-lg"></label>
                            <label class="block text-sm font-medium text-gray-700">File PDF<input name="file" type="file" accept=".pdf,application/pdf" required class="block w-full mt-2 text-sm text-gray-600"></label>
                            <button class="px-4 py-2 text-sm font-medium text-white bg-teal-600 rounded-lg hover:bg-teal-700">{{ $card['available'] ? 'Ganti modul '.$card['label'] : 'Terbitkan modul '.$card['label'] }}</button>
                        </form>
                    @endif
                </section>
            @endforeach
        </div>
    </div>
</x-app-layout>
