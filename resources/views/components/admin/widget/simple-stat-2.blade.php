<div class="card card-sm stat-card h-100">
    <div class="card-body">
        <div class="row align-items-center">
            @isset($icon)
                <div class="col-auto">
                    <span class="{{ $colorClass ?? 'bg-primary' }} text-white avatar stat-icon">
                        <i class="{{ $icon }}"></i>
                    </span>
                </div>
            @endisset
            <div class="col">
                @isset($value)
                    <div class="stat-value">{{ $value }}</div>
                @endisset
                @isset($label)
                    <div class="stat-label">{{ $label }}</div>
                @endisset
            </div>
        </div>
    </div>
</div>
