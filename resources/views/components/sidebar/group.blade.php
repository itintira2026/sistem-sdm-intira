@props(['icon', 'label', 'active' => false, 'muted' => false])
@php
    $state = $active
        ? 'bg-teal-50 text-teal-700'
        : ($muted
            ? 'text-gray-500 hover:bg-gray-50'
            : 'text-gray-700 hover:bg-gray-50');
@endphp

<div x-data="{ open: {{ $active ? 'true' : 'false' }} }">
    {{-- Saat sidebar di-collapse, klik grup akan membuka sidebar lebih dulu --}}
    <button type="button" title="{{ $label }}"
        @click="if (!(desktopOpen || isMobile)) { desktopOpen = true; open = true } else { open = !open }"
        class="flex items-center w-full px-3 py-2 text-sm font-medium rounded-lg transition {{ $state }}">
        <x-sidebar.icon :name="$icon" x-bind:class="{ 'mr-3': desktopOpen || isMobile }" />
        <span x-show="desktopOpen || isMobile" class="flex-1 text-left truncate">{{ $label }}</span>
        <x-sidebar.icon name="chevron-down" size="sm" x-show="desktopOpen || isMobile"
            x-bind:class="open ? 'rotate-180' : ''" class="transition-transform duration-200" />
    </button>

    <div x-show="open && (desktopOpen || isMobile)" x-cloak x-transition:enter="transition ease-out duration-150"
        x-transition:enter-start="opacity-0 -translate-y-1" x-transition:enter-end="opacity-100 translate-y-0"
        x-transition:leave="transition ease-in duration-100" x-transition:leave-start="opacity-100 translate-y-0"
        x-transition:leave-end="opacity-0 -translate-y-1" class="mt-1 ml-4 pl-3 border-l-2 border-gray-100 space-y-0.5">
        {{ $slot }}
    </div>
</div>
