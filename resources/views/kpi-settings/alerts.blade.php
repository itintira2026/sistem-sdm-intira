@if(session('success'))<div role="status" class="p-4 text-sm text-green-800 bg-green-50 border border-green-200 rounded-xl">{{ session('success') }}</div>@endif
@if(session('warning'))<div role="status" class="p-4 text-sm text-amber-800 bg-amber-50 border border-amber-200 rounded-xl">{{ session('warning') }}</div>@endif
@if(session('error'))<div role="alert" class="p-4 text-sm text-red-800 bg-red-50 border border-red-200 rounded-xl">{{ session('error') }}</div>@endif
@if($errors->any())<div role="alert" class="p-4 text-sm text-red-800 bg-red-50 border border-red-200 rounded-xl"><p class="font-semibold mb-1">Periksa kembali isian berikut</p><ul class="list-disc ml-5">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
