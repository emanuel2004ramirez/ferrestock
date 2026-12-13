const choices = new WeakMap();

function normalize(value) {
    return value.toLocaleLowerCase('es').normalize('NFD').replace(/\p{M}/gu, '');
}

function searchable(select) {
    const picker = document.createElement('details');
    picker.className = 'relative';
    const trigger = document.createElement('summary');
    trigger.className = 'form-input cursor-pointer';
    const menu = document.createElement('div');
    menu.className = 'absolute z-20 mt-1 grid w-full min-w-48 gap-2 rounded-lg border border-zinc-300 bg-white p-2 shadow-lg dark:border-zinc-700 dark:bg-zinc-900';
    const search = document.createElement('input');
    search.type = 'search';
    search.className = 'form-input';
    search.placeholder = select.dataset.searchLabel;
    search.setAttribute('aria-label', select.dataset.searchLabel);
    const results = document.createElement('div');
    results.className = 'grid max-h-52 overflow-auto text-left text-sm';
    menu.append(search, results);
    picker.append(trigger, menu);
    select.after(picker);
    select.hidden = true;
    select.style.display = 'none';

    function filter() {
        const term = normalize(search.value.trim());
        const options = Array.from(select.options).filter(option =>
            !option.disabled && normalize(option.textContent).includes(term)
        );
        results.replaceChildren();
        for (const option of options) {
            const button = document.createElement('button');
            button.type = 'button';
            button.className = 'rounded px-2 py-1.5 text-left hover:bg-zinc-100 dark:hover:bg-zinc-800';
            button.textContent = option.textContent;
            button.addEventListener('click', () => {
                select.value = option.value;
                picker.open = false;
                trigger.focus();
                select.dispatchEvent(new Event('change', { bubbles: true }));
            });
            results.append(button);
        }
        if (!options.length) {
            results.textContent = 'Sin coincidencias';
        }
    }

    function refreshLabel() {
        trigger.textContent = select.selectedOptions[0]?.textContent ?? 'Seleccionar';
    }

    picker.addEventListener('toggle', () => {
        if (picker.open) {
            document.querySelectorAll('details[data-purchase-picker][open]').forEach(other => {
                if (other !== picker) {
                    other.open = false;
                }
            });
            search.value = '';
            filter();
            search.focus();
        }
    });
    picker.dataset.purchasePicker = '';
    picker.addEventListener('keydown', event => {
        if (event.key === 'Escape' && picker.open) {
            event.preventDefault();
            picker.open = false;
            trigger.focus();
        } else if (event.key === 'Enter' && event.target === search) {
            event.preventDefault();
            results.querySelector('button')?.click();
        }
    });
    document.addEventListener('pointerdown', event => {
        if (picker.open && !picker.contains(event.target)) {
            picker.open = false;
        }
    });
    select.addEventListener('invalid', event => {
        event.preventDefault();
        picker.open = true;
        trigger.focus();
    });
    search.addEventListener('input', filter);
    select.addEventListener('change', refreshLabel);
    choices.set(select, {
        setOptions(next, value) {
            select.replaceChildren(...next);
            select.value = next.some(option => option.value === value) ? value : '';
            picker.open = false;
            refreshLabel();
        },
    });
    refreshLabel();
}

const lines = document.querySelector('[data-purchase-lines]');
const firstRow = lines?.firstElementChild?.cloneNode(true);
document.querySelectorAll('[data-search-label]').forEach(searchable);
if (lines) {
    const form = lines.closest('form');
    const template = document.querySelector('#purchase-presentations');
    const presentations = Array.from(template.content.querySelectorAll('option'));

    function updatePresentations(row, preserveSelection = false) {
        const product = row.querySelector('[data-product]');
        const presentation = row.querySelector('[data-presentation]');
        const options = presentations.filter(option => option.dataset.productId === product.value);
        choices.get(presentation).setOptions([
            new Option('Unidad base', ''),
            ...options.map(option => option.cloneNode(true)),
        ], preserveSelection ? presentation.value : '');
    }

    function renumber() {
        Array.from(lines.children).forEach((row, index) => {
            for (const input of row.querySelectorAll('[name]')) {
                input.name = input.name.replace(/^items\[[^\]]+\]/, 'items[' + index + ']');
            }
            row.querySelector('[data-remove]').disabled = lines.children.length === 1;
        });
    }

    form.querySelector('[data-add]').addEventListener('click', () => {
        const row = firstRow.cloneNode(true);
        for (const input of row.querySelectorAll('[name]')) {
            input.value = '';
        }
        row.querySelectorAll('[data-search-label]').forEach(searchable);
        updatePresentations(row);
        lines.append(row);
        renumber();
        row.querySelector('summary').focus();
    });

    lines.addEventListener('change', event => {
        if (event.target.matches('[data-product]')) {
            updatePresentations(event.target.closest('[data-line]'));
        }
    });

    lines.addEventListener('click', event => {
        if (event.target.matches('[data-remove]') && lines.children.length > 1) {
            event.target.closest('[data-line]').remove();
            renumber();
        }
    });

    Array.from(lines.children).forEach(row => updatePresentations(row, true));
    renumber();
}
