<fieldset class="theme-picker" data-theme-picker hidden>
    <legend>Tema</legend>
    <div class="theme-segments">
        @foreach (['light' => ['☀', 'Claro'], 'dark' => ['☾', 'Oscuro'], 'system' => ['▣', 'Sistema']] as $theme => [$icon, $label])
            <label>
                <input type="radio" name="appearance" value="{{ $theme }}" data-theme-select @checked($theme === 'dark')>
                <span><span aria-hidden="true">{{ $icon }}</span> {{ $label }}</span>
            </label>
        @endforeach
    </div>
</fieldset>
