@props(['title'])

<div {{ $attributes->class('empty-state') }}>
    <p class="empty-title">{{ $title }}</p>
    {{ $slot }}
</div>
