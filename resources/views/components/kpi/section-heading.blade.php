@props(['title', 'description' => null, 'icon' => 'task', 'tone' => 'primary', 'count' => null])
<div class="kpi-section-heading">
    <span class="kpi-section-icon kpi-section-icon--{{ $tone }}"><x-kpi.icon :name="$icon" /></span>
    <div class="min-w-0 flex-1"><h3>{{ $title }}</h3>@if($description)<p>{{ $description }}</p>@endif</div>
    @if($count !== null)<span class="kpi-section-count">{{ $count }}</span>@endif
</div>
