@props(['caption'])

<div {{ $attributes->class('table-scroll')->merge(['role' => 'region', 'aria-label' => $caption, 'tabindex' => '0']) }}>
    <table class="data-table">
        <caption>{{ $caption }}</caption>
        <thead>{{ $head }}</thead>
        <tbody>{{ $slot }}</tbody>
    </table>
</div>
