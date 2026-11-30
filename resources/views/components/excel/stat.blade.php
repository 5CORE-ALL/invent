@props(['label', 'id'])

<span {{ $attributes->merge(['class' => 'excel-stat-badge']) }}>
    <span class="excel-stat-label">{{ $label }}</span>
    <span id="{{ $id }}" class="excel-stat-value">—</span>
</span>
