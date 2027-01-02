@props(['label', 'value', 'icon', 'hint' => null])

<div class="card work-stat">
    <div>
        <div class="stat-label">{{ $label }}</div>
        <div class="stat-value">{{ $value }}</div>
        <div class="work-hint">{{ $hint }}</div>
    </div>
    <span class="work-stat-icon" aria-hidden="true"><i class="ti {{ $icon }}"></i></span>
</div>
