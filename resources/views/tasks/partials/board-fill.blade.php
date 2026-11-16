<x-modal-sheet title="{{ $label }} — {{ $row['task']->title }}">
    <x-slot:trigger><x-kpi.button @click="open = true" class="mt-3">{{ $label }}</x-kpi.button></x-slot:trigger>
    <x-entry-fill-form :entry="$entry" :return-context="$returnContext ?? 'tasks'" />
</x-modal-sheet>
