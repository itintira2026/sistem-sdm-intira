<x-app-layout>
<x-slot name="visualTheme">kpi</x-slot>
    <x-slot name="header"><div class="kpi-page-heading"><span class="kpi-heading-icon"><x-kpi.icon name="book" /></span><div class="min-w-0 flex-1">
        <div class="flex items-center justify-between gap-3">
            <div><h1 class="text-lg font-semibold text-gray-900">Panduan Sistem</h1><p class="text-sm text-gray-500">Langkah kerja sesuai peran Anda</p></div>
            @if ($roleLabel)<span class="px-3 py-1 text-sm font-medium text-teal-800 rounded-full bg-teal-50">{{ $roleLabel }}</span>@endif
        </div>
    </div></div></x-slot>

    <div class="px-4 py-6 mx-auto max-w-7xl sm:px-6">
        @if ($noAccess)
            <div class="p-6 bg-white border border-gray-200 rounded-xl"><h2 class="font-semibold text-gray-900">Panduan KPI belum tersedia untuk peran Anda</h2><p class="mt-2 text-sm text-gray-600">Jika Anda memiliki tanggung jawab KPI, hubungi pengelola untuk memeriksa role Anda.</p></div>
        @else
            @include('guide-modules.cards', ['modules' => $modules ?? []])
            @php
                $searchHint = $profile === 'fo' ? 'Misalnya: isi tugas, nilai 0, laporan FO' : (in_array($profile, ['kadiv', 'direktur', 'superadmin'], true) ? 'Misalnya: tugas harian, bobot, batas pengeluaran' : 'Misalnya: tugas, laporan harian, nilai 0');
            @endphp
            <style>[data-system-guide] [x-cloak] { display:none !important; }</style>
            <div data-system-guide x-data="systemGuide(@js(['aliases' => $aliases, 'groups' => $groups]))" @hashchange.window="onHash()" @popstate.window="onHash()">
                <div id="guide-picker" tabindex="-1" x-show="!active" class="space-y-5 focus:outline-none">
                    <section class="p-5 bg-white border border-gray-200 rounded-xl sm:p-6">
                        <p class="text-xs font-semibold tracking-wide text-teal-700 uppercase">Panduan untuk {{ $roleLabel }}</p>
                        <h2 data-guide-heading tabindex="-1" class="mt-2 text-xl font-semibold text-gray-900 focus:outline-none">Apa yang ingin Anda lakukan?</h2>
                        <p class="mt-2 text-sm text-gray-600">{{ $roleSummary }}</p>
                        <div class="mt-5">
                            <label for="guide-search" class="block text-sm font-medium text-gray-700">Cari kebutuhan atau kendala</label>
                            <div class="flex gap-2 mt-2">
                                <input id="guide-search" x-ref="search" type="search" x-model.debounce.180ms="query" placeholder="{{ $searchHint }}" class="w-full text-sm border-gray-300 rounded-lg focus:ring-teal-500 focus:border-teal-500" aria-controls="guide-choices">
                                <button type="button" x-show="query" x-cloak @click="query = ''; $refs.search.focus()" class="px-3 text-sm text-gray-600 border border-gray-200 rounded-lg">Hapus</button>
                            </div>
                        </div>
                    </section>
                    <p x-show="notice" x-text="notice" x-cloak class="p-4 text-sm text-amber-900 border border-amber-100 rounded-xl bg-amber-50" role="status"></p>

                    <div x-show="!query.trim() && !activeGroup" class="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
                        @foreach ($groups as $group)
                            <button type="button" data-guide-group="{{ $group['id'] }}" @click="selectGroup('{{ $group['id'] }}')" class="p-5 text-left transition bg-white border border-gray-200 rounded-xl hover:border-teal-300 hover:shadow-sm focus-visible:ring-2 focus-visible:ring-teal-500 focus:outline-none">
                                <span class="text-xs font-medium text-teal-700">{{ $group['count'] }} pilihan alur</span>
                                <span class="block mt-2 text-base font-semibold text-gray-900">{{ $group['title'] }}</span>
                                <span class="block mt-2 text-sm leading-relaxed text-gray-500">{{ $group['summary'] }}</span>
                                <span class="block mt-4 text-sm font-medium text-teal-700">Pilih kebutuhan <span aria-hidden="true">→</span></span>
                            </button>
                        @endforeach
                    </div>

                    <section id="guide-choices" x-show="query.trim() || activeGroup" x-cloak>
                        <div class="flex flex-wrap items-center justify-between gap-3 mb-3">
                            <h2 class="font-semibold text-gray-900" x-text="query.trim() ? 'Hasil pencarian' : groupTitle"></h2>
                            <button type="button" x-show="groups.length > 1 || activeGroup === 'context' || query.trim()" @click="allGroups()" class="text-sm font-medium text-teal-700 hover:underline">Semua kebutuhan</button>
                        </div>
                        <p x-show="activeGroup === 'context' && !query.trim()" class="mb-4 text-sm text-gray-500">Bacaan tambahan untuk memahami pekerjaan tim. Tindakan tetap mengikuti kewenangan Anda.</p>
                        <p x-show="query.trim()" class="mb-3 text-xs text-gray-500" aria-live="polite"><span x-text="visibleTopics.length"></span> alur ditemukan.</p>
                        <div class="grid gap-3 sm:grid-cols-2">
                            @foreach ($sections as $flow)
                                <a data-guide-card data-slug="{{ $flow['slug'] }}" data-title="{{ $flow['title'] }}" data-mode="{{ $flow['mode'] }}" data-group="{{ $flow['group'] }}" data-search="{{ $flow['search'] }}"
                                    href="#{{ $flow['slug'] }}" @click.prevent="go('{{ $flow['slug'] }}')" x-show="cardVisible('{{ $flow['slug'] }}')"
                                    class="block p-5 bg-white border border-gray-200 rounded-xl hover:border-teal-300 focus-visible:ring-2 focus-visible:ring-teal-500 focus:outline-none">
                                    @if ($flow['mode'] === 'context')<span class="text-xs font-medium text-gray-500">Alur tim</span>@else<span class="text-xs font-medium text-teal-700">{{ count($flow['steps']) }} langkah</span>@endif
                                    <h3 class="mt-2 font-semibold text-gray-900">{{ $flow['title'] }}</h3>
                                    <p class="mt-2 text-sm leading-relaxed text-gray-500">{{ $flow['summary'] }}</p>
                                    <span class="block mt-4 text-sm font-medium text-teal-700">Lihat alur <span aria-hidden="true">→</span></span>
                                </a>
                            @endforeach
                        </div>
                        <p x-show="visibleTopics.length === 0" class="p-5 text-sm text-gray-600 bg-white border border-gray-200 rounded-xl" role="status">Belum ada alur yang cocok. Coba kata lebih singkat seperti “tugas”, “nilai”, atau “batas”.</p>
                    </section>
                    <button type="button" x-show="contextCount && activeGroup !== 'context' && !query.trim()" @click="selectGroup('context')" class="text-sm text-gray-500 hover:text-teal-700">Memahami Alur Tim <span aria-hidden="true">→</span></button>
                </div>

                @foreach ($sections as $flow)
                    <template x-if="active === '{{ $flow['slug'] }}'">
                        @include('panduan-sistem.partials.flow', ['flow' => $flow])
                    </template>
                @endforeach
            </div>
        @endif
    </div>
</x-app-layout>
