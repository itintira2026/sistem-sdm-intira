@if(!empty($modules))
    <section class="p-5 mb-5 bg-white border border-gray-200 rounded-xl" aria-labelledby="module-heading">
        <div class="flex flex-wrap items-center justify-between gap-3"><div class="flex items-center gap-3"><span class="kpi-section-icon"><x-kpi.icon name="task" /></span><div><h2 id="module-heading" class="font-semibold text-gray-900">Modul PDF</h2><p class="mt-1 text-sm text-gray-500">Unduh panduan untuk dibaca atau dibagikan kembali.</p></div></div>@role('superadmin')<a href="{{ route('guide-modules.admin.index') }}" class="text-sm font-medium text-teal-700 hover:underline">Kelola Modul Panduan &rarr;</a>@endrole</div>
        <div class="mt-4 space-y-3">
            @foreach($modules as $card)
                <div class="flex flex-wrap items-center justify-between gap-3 p-4 border border-gray-100 rounded-lg bg-gray-50">
                    <div><p class="text-sm font-medium text-gray-800">Modul {{ $card['label'] }}</p>
                        @if($card['available'])<p class="mt-1 text-xs text-gray-500">Versi {{ $card['module']->version }} &middot; Diperbarui {{ $card['module']->published_at?->format('d/m/Y') }}</p>@else<p class="mt-1 text-xs text-gray-500">Belum tersedia. Modul disiapkan bertahap sesuai peran.</p>@endif
                    </div>
                    @if($card['available'])<a href="{{ route('guide-modules.download', $card['role']) }}" class="kpi-button kpi-button--primary px-4 py-2 text-sm font-medium text-white bg-teal-600 rounded-lg hover:bg-teal-700">Unduh Modul {{ $card['label'] }}</a>@endif
                </div>
            @endforeach
        </div>
    </section>
@endif
