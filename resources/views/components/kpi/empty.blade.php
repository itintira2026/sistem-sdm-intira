@props(['title', 'description' => null, 'icon' => 'task'])
<div {{ $attributes->class(['kpi-empty']) }}><span class="kpi-empty-icon"><x-kpi.icon :name="$icon" /></span><p class="kpi-empty-title">{{ $title }}</p>@if($description)<p>{{ $description }}</p>@endif</div>
