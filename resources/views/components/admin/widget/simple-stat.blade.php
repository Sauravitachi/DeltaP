@props(['title', 'value', 'icon' => null, 'lead' => false])

<div @class(['card stat-card h-100', 'is-lead' => $lead])>
    <div class="card-body">
        <div class="stat-top">
            <div class="stat-label">{{ $title }}</div>
            @if ($icon)
                <i class="{{ $icon }} stat-icon" aria-hidden="true"></i>
            @endif
        </div>
        <div class="stat-value">{{ $value }}</div>
    </div>
</div>
