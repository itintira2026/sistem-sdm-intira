<details class="mb-2 border border-gray-200 rounded-lg">
    <summary class="px-4 py-3 text-sm font-medium text-gray-700 cursor-pointer">{{ $block['title'] }}</summary>
    <div class="px-4 pb-4 space-y-3 text-sm leading-relaxed text-gray-600">
        @foreach ($block['paragraphs'] as $text)<p>{{ $text }}</p>@endforeach
        @if ($block['steps'])<ol class="pl-5 space-y-2 list-decimal">@foreach ($block['steps'] as $text)<li>{{ $text }}</li>@endforeach</ol>@endif
        @if (isset($block['table']))
            <div class="overflow-x-auto border border-gray-200 rounded-lg" role="region" aria-label="{{ $block['title'] }}" tabindex="0"><table class="w-full text-sm text-left"><caption class="sr-only">{{ $block['title'] }}</caption><thead class="text-xs bg-gray-50"><tr>@foreach ($block['table']['headers'] as $header)<th scope="col" class="px-3 py-2">{{ $header }}</th>@endforeach</tr></thead><tbody class="divide-y divide-gray-100">@foreach ($block['table']['rows'] as $row)<tr>@foreach ($row as $cell)<td class="px-3 py-2 align-top">{{ $cell }}</td>@endforeach</tr>@endforeach</tbody></table></div>
        @endif
        @if (isset($block['note']))<p class="p-3 text-xs text-amber-900 rounded-lg bg-amber-50">{{ $block['note'] }}</p>@endif
    </div>
</details>
