<x-app-layout>
<x-slot name="visualTheme">kpi</x-slot>
<x-slot name="header"><x-kpi.page-heading title="Edit Keterangan Tugas" description="Delegasi Korwil: pengaturan inti, target, dan penerima dikelola Kadiv." /></x-slot>
<div class="max-w-3xl p-4 mx-auto space-y-4 sm:p-6">
    @if($errors->any())<p role="alert" class="text-sm text-red-700">{{ $errors->first() }}</p>@endif
    <form method="POST" action="{{ route('tasks.update',$task) }}" class="p-5 space-y-4 bg-white border rounded-xl">
        @csrf @method('PUT')
        <label class="block text-sm">Judul<input name="title" value="{{ old('title',$task->title) }}" maxlength="255" required class="block w-full mt-1 border-gray-300 rounded-lg"></label>
        <label class="block text-sm">Deskripsi<textarea name="description" rows="4" class="block w-full mt-1 border-gray-300 rounded-lg">{{ old('description',$task->description) }}</textarea></label>
        <p class="text-xs text-gray-600">Bobot personal diubah melalui Tugas &amp; Bobot Personal, sesuai divisi dan bulan yang diizinkan.</p>
        <div class="flex flex-wrap gap-3"><button class="px-4 py-3 text-white bg-teal-700 rounded-lg">Simpan keterangan</button><a href="{{ route('tasks.show',$task) }}" class="px-4 py-3 text-teal-800">Kembali</a></div>
    </form>
</div>
</x-app-layout>
