@props(['type' => 'button', 'tone' => 'primary'])
<button type="{{ $type }}" {{ $attributes->class(['kpi-button', $tone === 'primary' ? 'kpi-button--primary' : 'kpi-button--secondary']) }}>{{ $slot }}</button>
