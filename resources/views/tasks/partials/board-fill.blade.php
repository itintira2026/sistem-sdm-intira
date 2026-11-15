<x-modal-sheet title="{{ $label }} — {{ $row['task']->title }}">
    <x-slot:trigger><button type="button" @click="open = true" class="px-4 py-2 mt-3 text-xs font-semibold text-white bg-teal-600 rounded-lg hover:bg-teal-700">{{ $label }}</button></x-slot:trigger>
    <x-entry-fill-form :entry="$entry" />
</x-modal-sheet>
