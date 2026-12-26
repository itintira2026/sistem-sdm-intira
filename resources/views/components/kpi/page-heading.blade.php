@props(['title', 'description' => null, 'icon' => 'task'])
<div class="kpi-page-heading">
    <span class="kpi-heading-icon"><x-kpi.icon :name="$icon" /></span>
    <div class="min-w-0"><h2>{{ $title }}</h2>@if($description)<p>{{ $description }}</p>@endif</div>
    @if(isset($actions))<div class="kpi-heading-actions">{{ $actions }}</div>@endif
</div>
