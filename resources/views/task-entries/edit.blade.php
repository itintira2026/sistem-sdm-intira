<x-app-layout>
<x-slot name="header"><h2 class="text-xl font-semibold">{{ $entry->taskAssignee->task->title }}</h2></x-slot>
<div class="max-w-2xl mx-auto p-6"><div class="p-6 bg-white shadow-sm rounded-lg">
@if($errors->any())<p class="mb-4 p-3 bg-red-50 text-red-800">{{ $errors->first() }}</p>@endif
<x-entry-fill-form :entry="$entry" />
</div></div>
</x-app-layout>
