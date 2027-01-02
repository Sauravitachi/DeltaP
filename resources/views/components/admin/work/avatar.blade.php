@props(['user' => null, 'progress' => null])

@php
    $words = preg_split('/\s+/u', trim($user?->name ?? '?'));
    $initials = mb_strtoupper(mb_substr($words[0], 0, 1).(count($words) > 1 ? mb_substr(end($words), 0, 1) : ''));
@endphp
<span {{ $attributes->class(['work-avatar', 'c'.(($user?->id ?? 0) % 6), 'has-ring' => $progress !== null]) }}
    @if ($progress !== null) style="--done: {{ $progress }}%" @endif
    title="{{ $user?->name ?? 'Nobody assigned' }}">{{ $initials }}</span>
