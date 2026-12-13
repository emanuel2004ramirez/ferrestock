// Interfaz del asistente: construye todo con textContent para no interpretar HTML de los datos.
const root = document.querySelector('[data-assistant]');

if (root) {
    const log = root.querySelector('[data-assistant-log]');
    const status = root.querySelector('[data-assistant-status]');
    const form = root.querySelector('[data-assistant-form]');
    const input = root.querySelector('[data-assistant-input]');
    const send = root.querySelector('[data-assistant-send]');
    let busy = false;

    const headers = { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': root.dataset.csrf, 'X-Requested-With': 'XMLHttpRequest' };

    function element(tag, className, text) {
        const node = document.createElement(tag);
        if (className) node.className = className;
        if (text !== undefined) node.textContent = text;
        return node;
    }

    function safeLink(url) {
        try {
            return new URL(url, window.location.origin).origin === window.location.origin;
        } catch {
            return false;
        }
    }

    function table(data) {
        const wrap = element('div', 'table-scroll');
        wrap.tabIndex = 0;
        const grid = element('table', 'data-table');
        grid.append(element('caption', '', data.title));
        const head = element('tr');
        data.columns.forEach(column => head.append(element('th', '', column)));
        const thead = element('thead');
        thead.append(head);
        grid.append(thead);
        const body = element('tbody');
        data.rows.forEach(row => {
            const line = element('tr');
            row.forEach(cell => line.append(element('td', '', String(cell))));
            body.append(line);
        });
        grid.append(body);
        wrap.append(grid);
        return wrap;
    }

    function add(role, message) {
        const bubble = element('article', 'assistant-message assistant-message--' + role + ' module-stack');
        bubble.append(element('p', 'assistant-text', message.text));
        (message.tables || []).forEach(data => bubble.append(table(data)));
        if ((message.links || []).length) {
            const links = element('p', 'flex flex-wrap gap-3');
            message.links.filter(link => safeLink(link.url)).forEach(link => {
                const anchor = element('a', '', link.label);
                anchor.href = link.url;
                links.append(anchor);
            });
            bubble.append(links);
        }
        (message.actions || []).forEach(action => bubble.append(confirmation(action)));
        log.append(bubble);
        log.scrollTop = log.scrollHeight;
        return bubble;
    }

    function confirmation(action) {
        const box = element('div', 'assistant-confirm');
        box.append(element('p', '', 'Nada se ha creado todavía. ' + action.summary));
        const button = element('button', 'button', action.label);
        button.type = 'button';
        button.addEventListener('click', async () => {
            button.disabled = true;
            try {
                const response = await fetch(root.dataset.confirmUrl, { method: 'POST', headers, body: JSON.stringify({ token: action.token }) });
                const payload = await response.json();
                box.replaceChildren(element('p', response.ok ? 'font-semibold' : 'text-red-600 dark:text-red-400', response.ok ? payload.data.message : payload.message || 'No se pudo crear el borrador.'));
            } catch {
                button.disabled = false;
                status.textContent = 'No se pudo conectar. Inténtalo de nuevo.';
            }
        });
        box.append(button);
        return box;
    }

    function busyState(value) {
        busy = value;
        send.disabled = value;
        input.disabled = value;
        root.setAttribute('aria-busy', value ? 'true' : 'false');
        status.textContent = value ? 'Consultando datos del sistema…' : '';
    }

    async function ask(text) {
        if (busy || !text.trim()) return;
        add('user', { text });
        input.value = '';
        busyState(true);
        try {
            const response = await fetch(root.dataset.messageUrl, { method: 'POST', headers, body: JSON.stringify({ message: text }) });
            if (response.status === 419) throw new Error('La sesión expiró. Recarga la página.');
            const payload = await response.json().catch(() => ({}));
            if (!response.ok) {
                const detail = payload.errors ? Object.values(payload.errors)[0][0] : payload.message;
                add('error', { text: detail || 'No se pudo completar la consulta.' });
            } else {
                add('model', { text: payload.data.reply, tables: payload.data.tables, links: payload.data.links, actions: payload.data.actions });
            }
        } catch (error) {
            add('error', { text: error.message && error.message !== 'Failed to fetch' ? error.message : 'No se pudo conectar con el servidor. Inténtalo de nuevo.' });
        } finally {
            busyState(false);
            input.focus();
        }
    }

    form.addEventListener('submit', event => {
        event.preventDefault();
        ask(input.value);
    });
    input.addEventListener('keydown', event => {
        if (event.key === 'Enter' && !event.shiftKey) {
            event.preventDefault();
            ask(input.value);
        }
    });
    root.querySelectorAll('[data-suggestion]').forEach(button => button.addEventListener('click', () => ask(button.textContent)));
    document.querySelector('[data-assistant-reset]')?.addEventListener('click', async () => {
        await fetch(root.dataset.resetUrl, { method: 'DELETE', headers }).catch(() => {});
        log.replaceChildren();
        status.textContent = 'Nueva conversación iniciada.';
    });

    try {
        JSON.parse(root.dataset.thread || '[]').forEach(entry => add(entry.role === 'user' ? 'user' : 'model', entry));
    } catch {
        // Historial dañado: se empieza vacío.
    }
}
