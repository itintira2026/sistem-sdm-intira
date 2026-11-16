<x-app-layout>
<x-slot name="visualTheme">kpi</x-slot>
<x-slot name="header"><div class="kpi-page-heading"><span class="kpi-heading-icon"><x-kpi.icon name="task" /></span><div class="min-w-0 flex-1"><h2 class="text-xl font-semibold">{{ $entry->taskAssignee->task->title }}</h2></div></div></x-slot>
<div class="max-w-2xl mx-auto p-6"><div class="p-6 bg-white shadow-sm rounded-lg">
@if($errors->any())<p class="mb-4 p-3 bg-red-50 text-red-800">{{ $errors->first() }}</p>@endif
<x-entry-fill-form :entry="$entry" />
</div></div>
</x-app-layout>
