const lines = document.querySelector('[data-purchase-lines]');
if (lines) {
    const form = lines.closest('form');
    function renumber() {
        Array.from(lines.children).forEach((row, index) => {
            for (const input of row.querySelectorAll('[name]')) {
                input.name = input.name.replace(/^items\[[^\]]+\]/, 'items[' + index + ']');
            }
            row.querySelector('[data-remove]').disabled = lines.children.length === 1;
        });
    }
    form.querySelector('[data-add]').addEventListener('click', () => {
        const row = lines.firstElementChild.cloneNode(true);
        for (const input of row.querySelectorAll('[name]')) input.value = '';
        lines.append(row);
        renumber();
        row.querySelector('select').focus();
    });
    lines.addEventListener('click', event => {
        if (event.target.matches('[data-remove]') && lines.children.length > 1) {
            event.target.closest('[data-line]').remove();
            renumber();
        }
    });
    renumber();
}
