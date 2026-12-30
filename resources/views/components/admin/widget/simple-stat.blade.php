<div class="card stat-card h-100">
    <div class="card-body">
        <div class="row no-gutters align-items-center">
            <div class="col mr-2">
                <div class="stat-label mb-1">
                    {{ $title }}
                </div>
                <div class="stat-value">
                    {!! $value !!}
                </div>
            </div>
            @isset($icon)
                <div class="col-auto">
                    <span class="avatar stat-icon text-white bg-{{ $variant ?? 'primary' }}">
                        <i class="{{ $icon }}"></i>
                    </span>
                </div>
            @endisset
        </div>
    </div>
</div>
