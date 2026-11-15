@props(['title'])

{{-- Sidebar terbuka: judul section --}}
<div class="pt-3 pb-1 mt-2 border-t border-gray-200" x-show="desktopOpen || isMobile">
    <p class="px-3 mb-1 text-xs font-semibold tracking-wider text-gray-500 uppercase">{{ $title }}</p>
</div>
{{-- Sidebar collapse: hanya garis pemisah --}}
<div class="mt-2 border-t border-gray-200" x-show="!(desktopOpen || isMobile)"></div>
