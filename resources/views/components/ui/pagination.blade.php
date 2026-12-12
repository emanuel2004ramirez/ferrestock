@props(['items'])

@if ($items->hasPages())
    <nav class="list-pagination" aria-label="Paginación">
        @if ($items->previousPageUrl())
            <a data-page-link href="{{ $items->previousPageUrl() }}">Anterior</a>
        @endif
        <span>Página {{ $items->currentPage() }} de {{ $items->lastPage() }}</span>
        @if ($items->nextPageUrl())
            <a data-page-link href="{{ $items->nextPageUrl() }}">Siguiente</a>
        @endif
    </nav>
@endif
