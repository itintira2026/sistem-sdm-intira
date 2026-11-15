<article id="flow-{{ $flow['slug'] }}" data-guide-flow="{{ $flow['slug'] }}" class="min-w-0">
    <button type="button" @click="backToList()" class="mb-4 text-sm font-medium text-teal-700 hover:underline"><span aria-hidden="true">←</span> Kembali ke pilihan</button>
    <div class="p-5 mb-5 bg-white border border-gray-200 rounded-xl sm:p-6">
        <p class="text-xs font-medium {{ $flow['mode'] === 'context' ? 'text-gray-500' : 'text-teal-700' }}">{{ $flow['mode'] === 'context' ? 'Memahami Alur Tim' : 'Panduan untuk '.$roleLabel }}</p>
        <h2 data-guide-heading tabindex="-1" class="mt-2 text-xl font-semibold text-gray-900 focus:outline-none">{{ $flow['title'] }}</h2>
        <p class="mt-2 text-sm leading-relaxed text-gray-600">{{ $flow['summary'] }}</p>
        @if ($flow['before'])
            <div class="pt-4 mt-4 border-t border-gray-100"><h3 class="text-sm font-semibold text-gray-800">Sebelum mulai</h3><ul class="pl-5 mt-2 space-y-1 text-sm text-gray-600 list-disc">@foreach ($flow['before'] as $item)<li>{{ $item }}</li>@endforeach</ul></div>
        @endif
    </div>
    <div class="grid items-start gap-5 lg:grid-cols-[14rem_minmax(0,1fr)]">
        <aside class="hidden p-4 bg-white border border-gray-200 lg:block lg:sticky lg:top-4 rounded-xl" aria-label="Langkah dalam alur">
            <h3 class="mb-3 text-xs font-semibold tracking-wide text-gray-500 uppercase">Urutan langkah</h3>
            <ol class="space-y-1">
                @foreach ($flow['steps'] as $step)
                    <li><button type="button" @click="goStep({{ $loop->index }})" :aria-current="activeStep === {{ $loop->index }} ? 'step' : null" :class="activeStep === {{ $loop->index }} ? 'bg-teal-50 text-teal-800' : 'text-gray-600 hover:bg-gray-50'" class="flex w-full gap-2 px-2 py-2 text-sm text-left rounded-lg"><span>{{ $loop->iteration }}.</span><span>{{ $step['title'] }}</span></button></li>
                @endforeach
            </ol>
        </aside>
        <div class="min-w-0 space-y-4">
            @foreach ($flow['steps'] as $step)
                <section id="flow-{{ $flow['slug'] }}-step-{{ $loop->index }}" data-guide-step="{{ $loop->index }}" class="p-5 bg-white border border-gray-200 rounded-xl">
                    <div class="flex items-start gap-3">
                        <span class="flex items-center justify-center w-7 h-7 text-xs font-semibold text-teal-800 rounded-full shrink-0 bg-teal-50">{{ $loop->iteration }}</span>
                        <div class="min-w-0 flex-1"><h3 data-guide-heading tabindex="-1" class="font-semibold text-gray-900 focus:outline-none">{{ $step['title'] }}</h3><p class="mt-2 text-sm leading-relaxed text-gray-600">{{ $step['action'] }}</p></div>
                    </div>
                    @if ($step['branches'])
                        <ul class="pl-5 mt-4 space-y-2 text-sm leading-relaxed text-gray-700 list-disc">@foreach ($step['branches'] as $branch)<li>{{ $branch }}</li>@endforeach</ul>
                    @endif
                    @if ($step['settings'])
                        <div class="mt-4 overflow-x-auto border border-gray-200 rounded-lg" role="region" aria-label="Pilihan untuk {{ $step['title'] }}" tabindex="0">
                            <table class="w-full text-sm text-left"><caption class="sr-only">Pilihan untuk {{ $step['title'] }}</caption><thead class="text-xs text-gray-600 bg-gray-50"><tr><th scope="col" class="px-3 py-2">Pengaturan / data</th><th scope="col" class="px-3 py-2">Isi contoh</th></tr></thead><tbody class="divide-y divide-gray-100">@foreach ($step['settings'] as [$name, $value])<tr><th scope="row" class="px-3 py-2 font-medium text-gray-700 align-top">{{ $name }}</th><td class="px-3 py-2 text-gray-600 align-top">{{ $value }}</td></tr>@endforeach</tbody></table>
                        </div>
                    @endif
                    @if ($step['table'])
                        <div class="mt-4 overflow-x-auto border border-gray-200 rounded-lg" role="region" aria-label="Contoh isi file unggahan" tabindex="0"><table class="w-full text-sm text-left"><caption class="sr-only">Contoh isi file unggahan</caption><thead class="text-xs text-gray-600 bg-gray-50"><tr>@foreach ($step['table']['headers'] as $header)<th scope="col" class="px-3 py-2">{{ $header }}</th>@endforeach</tr></thead><tbody class="text-gray-600 divide-y divide-gray-100">@foreach ($step['table']['rows'] as $row)<tr>@foreach ($row as $cell)<td class="px-3 py-2 align-top">{{ $cell }}</td>@endforeach</tr>@endforeach</tbody></table></div>
                    @endif
                    @if ($step['conditions'])
                        <details class="mt-4"><summary class="text-sm font-medium text-teal-700 cursor-pointer">Jika kondisinya berbeda / perlu diperhatikan</summary><ul class="pl-5 mt-3 space-y-2 text-sm leading-relaxed text-gray-600 list-disc">@foreach ($step['conditions'] as $condition)<li>{{ $condition }}</li>@endforeach</ul></details>
                    @endif
                    @if ($step['links'])
                        <div class="flex flex-wrap gap-2 mt-4">@foreach ($step['links'] as $link)<a href="{{ route($link['route'], $link['params']) }}" class="px-3 py-2 text-xs font-medium text-teal-800 border border-teal-100 rounded-lg hover:bg-teal-50">{{ $link['label'] }} <span aria-hidden="true">↗</span></a>@endforeach</div>
                    @endif
                </section>
            @endforeach
            <section class="p-5 border border-teal-100 rounded-xl bg-teal-50"><h3 class="text-sm font-semibold text-teal-900">Setelah selesai</h3><ul class="pl-5 mt-2 space-y-2 text-sm leading-relaxed text-teal-900 list-disc">@foreach ($flow['outcomes'] as $item)<li>{{ $item }}</li>@endforeach</ul></section>
            @if ($flow['problems'])
                <section class="p-5 bg-white border border-gray-200 rounded-xl"><h3 class="text-sm font-semibold text-gray-900">Jika ada masalah</h3><div class="mt-3 space-y-2">@foreach ($flow['problems'] as $problem)<details class="border border-gray-200 rounded-lg"><summary class="px-4 py-3 text-sm font-medium text-gray-800 cursor-pointer">{{ $problem['condition'] }}</summary><p class="px-4 pb-4 text-sm leading-relaxed text-gray-600">{{ $problem['action'] }}</p></details>@endforeach</div></section>
            @endif
            @if ($flow['references'])
                <details class="p-5 bg-white border border-gray-200 rounded-xl" data-guide-reference><summary class="text-sm font-medium text-gray-700 cursor-pointer">Lihat penjelasan dan contoh tambahan</summary><div class="mt-4 space-y-4">@foreach ($flow['references'] as $reference)<div><h3 class="mb-3 text-sm font-semibold text-gray-900">{{ $reference['title'] }}</h3>@foreach ($reference['blocks'] as $block)@include('panduan-sistem.partials.reference', ['block' => $block])@endforeach</div>@endforeach</div></details>
            @endif
            <div class="flex flex-wrap gap-2 pt-2">
                @foreach ($sections as $related)
                    @if (in_array($related['slug'], $flow['next'], true))<a href="#{{ $related['slug'] }}" @click.prevent="go('{{ $related['slug'] }}')" class="px-3 py-2 text-xs font-medium text-teal-800 bg-white border border-teal-100 rounded-lg hover:bg-teal-50">Lanjut: {{ $related['title'] }} <span aria-hidden="true">→</span></a>@endif
                @endforeach
            </div>
            <button type="button" @click="backToList()" class="text-sm font-medium text-teal-700 hover:underline">Kembali ke pilihan</button>
        </div>
    </div>
</article>
