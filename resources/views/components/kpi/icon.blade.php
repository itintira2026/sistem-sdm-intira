@props(['name' => 'task'])
@php
    $paths = [
        'task' => 'M9 5H7a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V7a2 2 0 0 0-2-2h-2M9 5a2 2 0 0 0 2 2h2a2 2 0 0 0 2-2M9 5a2 2 0 0 1 2-2h2a2 2 0 0 1 2 2M9 14l2 2 4-4',
        'calendar' => 'M8 3v4m8-4v4M4 11h16M6 5h12a2 2 0 0 1 2 2v12a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V7a2 2 0 0 1 2-2',
        'history' => 'M3 11a9 9 0 1 1 2.7 7M3 4v7h7m2-4v5l3 2',
        'clock' => 'M12 8v4l3 2M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0',
        'check' => 'M5 12l4 4L19 6',
        'close' => 'M6 6l12 12M6 18L18 6',
        'chart' => 'M4 20h16M7 16v-5m5 5V5m5 11V8',
        'book' => 'M12 6v15m0-15C9 3 5 3 3 4v15c3-1 6-1 9 2m0-15c3-3 7-3 9-2v15c-3-1-6-1-9 2',
        'info' => 'M12 11v5m0-9v.01M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0',
    ];
@endphp
<svg {{ $attributes->class(['kpi-icon']) }} viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="{{ $paths[$name] ?? $paths['task'] }}" /></svg>
