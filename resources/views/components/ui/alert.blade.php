@props(['variant' => 'info'])

<div {{ $attributes->class([
    'notice',
    'notice--error' => $variant === 'error',
    'notice--success' => $variant === 'success',
    'notice--warning' => $variant === 'warning',
])->merge(['role' => $variant === 'error' ? 'alert' : 'status']) }}>
    {{ $slot }}
</div>
