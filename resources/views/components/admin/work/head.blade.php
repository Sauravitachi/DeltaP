@props(['icon', 'title', 'text'])

<div class="card work-head">
    <span class="work-tile" aria-hidden="true"><i class="ti {{ $icon }}"></i></span>
    <div class="work-head-text">
        <h1>{{ $title }}</h1>
        <p>{{ $text }}</p>
    </div>
    <div class="work-head-side">{{ $slot }}</div>
</div>
