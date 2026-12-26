@props(['tone' => 'neutral', 'icon' => null])
@php
    $tone = in_array($tone, ['neutral', 'info', 'warning', 'success', 'danger', 'primary']) ? $tone : 'neutral';
@endphp
<span {{ $attributes->class(['kpi-badge', 'kpi-badge--'.$tone]) }}>@if($icon)<x-kpi.icon :name="$icon" />@endif{{ $slot }}</span>
