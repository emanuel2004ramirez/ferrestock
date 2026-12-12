@props(['id', 'title'])

<dialog id="{{ $id }}" class="ui-dialog" aria-labelledby="{{ $id }}-title">
    <header>
        <h2 id="{{ $id }}-title" data-dialog-title>{{ $title }}</h2>
        <form method="dialog">
            <button class="button button--secondary" type="submit">Cerrar</button>
        </form>
    </header>
    <div data-dialog-content>{{ $slot }}</div>
</dialog>
