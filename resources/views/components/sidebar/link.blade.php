@props(['href', 'icon', 'active' => false, 'sub' => false, 'muted' => false])
@php
    $label = trim(html_entity_decode(strip_tags((string) $slot)));

    if ($sub) {
        $base = 'flex items-center gap-2.5 px-3 py-2 text-sm rounded-lg transition';
        $state = $active
            ? 'bg-teal-50 text-teal-700 font-medium'
            : ($muted
                ? 'text-gray-500 hover:bg-gray-50 hover:text-gray-700'
                : 'text-gray-600 hover:bg-gray-50 hover:text-gray-800');
    } else {
        $base = 'flex items-center px-3 py-2 text-sm font-medium rounded-lg transition';
        $state = $active ? 'bg-teal-50 text-teal-700' : 'text-gray-700 hover:bg-gray-50';
    }
@endphp

<a href="{{ $href }}" title="{{ $label }}" {{ $attributes->merge(['class' => "$base $state"]) }}>
    @if ($sub)
        <x-sidebar.icon :name="$icon" size="sm" />
        <span>{{ $slot }}</span>
    @else
        <x-sidebar.icon :name="$icon" x-bind:class="{ 'mr-3': desktopOpen || isMobile }" />
        <span x-show="desktopOpen || isMobile" class="truncate">{{ $slot }}</span>
    @endif
</a>
