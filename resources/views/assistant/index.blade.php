@extends('layouts.privado')

@section('title', 'Asistente')
@section('content')
<div class="module-heading">
    <h1>Asistente de FerreStock</h1>
    <button type="button" class="button button--secondary" data-assistant-reset>Nueva conversación</button>
</div>

@unless ($enabled)
    <x-ui.alert variant="warning">El asistente está deshabilitado. Puedes seguir usando todos los módulos de FerreStock.</x-ui.alert>
@endunless

<section class="content-card module-stack" aria-labelledby="assistant-title"
    data-assistant
    data-message-url="{{ route('assistant.message') }}"
    data-confirm-url="{{ route('assistant.confirm') }}"
    data-reset-url="{{ route('assistant.reset') }}"
    data-csrf="{{ csrf_token() }}"
    data-thread="{{ json_encode($thread, JSON_UNESCAPED_UNICODE) }}">
    <h2 id="assistant-title" class="sr-only">Conversación</h2>
    <p class="text-sm text-zinc-500 dark:text-zinc-400">
        Pregunta en lenguaje natural por existencias, despachos, ventas o productos. Las cifras salen del sistema; el asistente no confirma ventas, pagos, traslados ni compras.
    </p>

    <div class="assistant-log module-stack" data-assistant-log role="log" aria-live="polite" aria-relevant="additions" tabindex="0"></div>
    <p class="list-status" data-assistant-status aria-live="polite"></p>

    <div class="flex flex-wrap gap-2" data-assistant-suggestions aria-label="Preguntas sugeridas">
        @foreach ($suggestions as $suggestion)
            <button type="button" class="button button--secondary text-sm" data-suggestion @disabled(! $enabled)>{{ $suggestion }}</button>
        @endforeach
    </div>

    <form class="flex flex-col gap-2 sm:flex-row sm:items-end" data-assistant-form>
        <div class="form-field flex-1">
            <label for="assistant-message">Tu consulta</label>
            <textarea id="assistant-message" class="form-input" rows="2" maxlength="{{ config('assistant.limits.message_length') }}" required data-assistant-input @disabled(! $enabled)
                placeholder="Ej.: ¿Cuántos focos quedan en la bodega?"></textarea>
        </div>
        <button class="button" type="submit" data-assistant-send @disabled(! $enabled)>Enviar</button>
    </form>
</section>
@endsection

@push('scripts')
    <script type="module" src="{{ asset('asistente.js') }}"></script>
@endpush
