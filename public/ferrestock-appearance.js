(() => {
    const key = 'ferrestock.appearance';
    const root = document.documentElement;
    const system = window.matchMedia('(prefers-color-scheme: dark)');
    const themes = ['light', 'dark', 'system'];
    let theme = 'dark';

    try {
        const saved = localStorage.getItem(key);
        if (themes.includes(saved)) theme = saved;
    } catch {
        // The current page can still change themes when storage is unavailable.
    }

    function applyTheme(value) {
        theme = value;
        root.classList.toggle('dark', theme === 'dark' || (theme === 'system' && system.matches));
        document.querySelectorAll('[data-theme-select]').forEach(option => {
            option.checked = option.value === theme;
        });
    }

    applyTheme(theme);
    system.addEventListener('change', () => {
        if (theme === 'system') applyTheme(theme);
    });

    document.addEventListener('DOMContentLoaded', () => {
        document.querySelectorAll('[data-theme-picker]').forEach(picker => {
            picker.hidden = false;
        });
        applyTheme(theme);
    });

    document.addEventListener('change', event => {
        if (!event.target.matches('[data-theme-select]')) return;
        if (!themes.includes(event.target.value)) return;
        applyTheme(event.target.value);

        try {
            localStorage.setItem(key, theme);
        } catch {
            // Keep the selected theme for this page.
        }
    });
})();
