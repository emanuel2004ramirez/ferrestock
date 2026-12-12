const dialog = document.querySelector('#user-dialog');
let pending;

document.addEventListener('click', async event => {
    const link = event.target.closest('a[data-user-dialog]');
    if (!dialog?.showModal || !link || event.defaultPrevented || event.button !== 0
        || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;

    event.preventDefault();
    pending?.abort();
    const request = new AbortController();
    pending = request;
    try {
        const response = await fetch(link.href, { signal: request.signal });
        if (response.redirected || !response.ok) throw new Error('Formulario no disponible');
        const page = new DOMParser().parseFromString(await response.text(), 'text/html');
        const editor = page.querySelector('[data-user-editor]');
        const title = page.querySelector('main h1');
        if (!editor || !title) throw new Error('Formulario no disponible');
        if (pending !== request) return;
        dialog.querySelector('[data-dialog-title]').textContent = title.textContent;
        dialog.querySelector('[data-dialog-content]').replaceChildren(editor);
        dialog.showModal();
    } catch (error) {
        if (error.name !== 'AbortError' && pending === request) window.location.assign(link.href);
    }
});
