const units = value => Math.round(Number(value) * 10000);
const cents = value => Math.round(Number(value) * 100);
const money = value => 'L ' + (value / 100).toFixed(2);

export function distribute(required, locations, store) {
    const priority = location => location.id === store ? 0 : location.remaining >= required ? 1 : 2;
    const sorted = [...locations].sort((a, b) =>
        priority(a) - priority(b) || Number(b.store) - Number(a.store) || b.remaining - a.remaining
    );
    let missing = required;
    for (const location of sorted) {
        const amount = Math.min(location.remaining, missing);
        location.remaining -= amount;
        missing -= amount;
        location.now = location.id === store ? amount : 0;
        location.later = amount - location.now;
    }
    return missing;
}

export function paymentBalance(total, cash, electronic) {
    const due = total - electronic;
    if (due < 0 || (due === 0 && cash > 0)) {
        return { valid: false, text: 'Revisá los importes del pago.' };
    }
    if (cash < due) {
        return { valid: false, text: 'Faltan ' + money(due - cash) };
    }
    return { valid: true, text: cash > due ? 'Cambio ' + money(cash - due) : 'Pago exacto' };
}

export function assignDestination(inputs, selected, required) {
    for (const input of inputs) {
        input.value = input === selected ? String(required / 10000) : '';
    }
}

export function deliveryLabel(amount, unit, name, immediate) {
    return {
        detail: amount / 10000 + ' × ' + unit + ' · ' + name,
        mode: immediate ? 'Entrega inmediata' : 'Retiro con ticket',
    };
}

function deliveryRow(amount, unit, name, immediate) {
    const { detail, mode } = deliveryLabel(amount, unit, name, immediate);
    const row = document.createElement('span');
    row.className = 'flex flex-wrap items-center gap-x-3 gap-y-1';
    const place = document.createElement('strong');
    place.className = 'font-medium wrap-anywhere';
    place.textContent = detail;
    const badge = document.createElement('span');
    badge.className = 'rounded px-2 py-1 text-xs font-medium ' + (immediate
        ? 'bg-emerald-100 text-emerald-900 dark:bg-emerald-950 dark:text-emerald-200'
        : 'bg-blue-100 text-blue-900 dark:bg-blue-950 dark:text-blue-200');
    badge.textContent = mode;
    row.append(place, badge);
    return row;
}

function setupCheckout(form) {
    const delivery = form.querySelector('#delivery-mode');
    const payment = form.querySelector('#payment-mode');
    const methods = ['cash', 'card', 'transfer', 'other'].map(name => form.elements.namedItem(name));
    const total = cents(form.dataset.total);
    const lines = [...form.querySelectorAll('article[data-product]')].map(row => ({
        required: units(row.dataset.required),
        unit: row.dataset.unit,
        destination: row.querySelector('[data-destination]'),
        split: row.querySelector('[data-split]'),
        summary: row.querySelector('[data-summary]'),
        locations: [...row.querySelectorAll('[data-location]')].map(place => ({
            ...place.dataset,
            id: place.dataset.location,
            key: row.dataset.product + '-' + place.dataset.location,
            immediate: place.querySelector('input[name^="immediate_allocations"]'),
            ticket: place.querySelector('input[name^="allocations"]'),
        })),
    }));

    for (const line of lines) {
        const inputs = [];
        for (const location of line.locations) {
            for (const input of [location.immediate, location.ticket]) {
                if (!input) {
                    continue;
                }
                inputs.push(input);
                if (units(location.stock) >= line.required) {
                    const mode = input === location.immediate ? 'Se lleva ahora' : 'Retiro con ticket';
                    line.destination.add(new Option(location.name + ' · ' + mode, input.name));
                }
            }
        }
        const split = new Option('Repartir entre varias entregas', 'split');
        line.destination.add(split);
        line.syncDestination = () => {
            const selected = inputs.find(input => units(input.value) === line.required);
            const single = selected && inputs.every(input => input === selected || !input.value)
                && [...line.destination.options].some(option => option.value === selected.name);
            split.hidden = line.required === 10000 && Boolean(single);
            line.destination.value = single ? selected.name : inputs.length ? 'split' : '';
            line.destination.disabled = !inputs.length;
            line.split.hidden = line.destination.value !== 'split';
        };
        line.destination.onchange = () => {
            const selected = inputs.find(input => input.name === line.destination.value);
            if (selected) {
                assignDestination(inputs, selected, line.required);
            }
            line.split.hidden = Boolean(selected);
            if (selected) {
                line.destination.closest('details').open = false;
            }
            refresh();
        };
    }

    function allocate(store = 'later') {
        const remaining = new Map();
        for (const line of lines) {
            for (const location of line.locations) {
                location.remaining = remaining.get(location.key) ?? units(location.stock);
                location.store = Boolean(location.immediate);
            }
            distribute(line.required, line.locations, store);
            for (const location of line.locations) {
                remaining.set(location.key, location.remaining);
                if (location.immediate) {
                    location.immediate.value = location.now / 10000 || '';
                }
                location.ticket.value = location.later / 10000 || '';
            }
            line.syncDestination();
        }
    }

    function refresh() {
        const used = new Map();
        const pickups = new Set();
        let immediate = false;
        let ready = lines.length > 0;
        for (const line of lines) {
            const parts = [];
            let missing = line.required;
            let exceeded = false;
            for (const location of line.locations) {
                const now = units(location.immediate?.value || 0);
                const later = units(location.ticket.value);
                const assigned = (used.get(location.key) ?? 0) + now + later;
                used.set(location.key, assigned);
                exceeded ||= assigned > units(location.stock);
                missing -= now + later;
                if (now) {
                    immediate = true;
                    parts.push(deliveryRow(now, line.unit, location.name, true));
                }
                if (later) {
                    pickups.add(location.id);
                    parts.push(deliveryRow(later, line.unit, location.name, false));
                }
            }
            if (exceeded || missing !== 0) {
                ready = false;
                parts.push(exceeded ? 'Stock excedido' : (missing > 0 ? 'Faltan ' : 'Sobran ') + Math.abs(missing) / 10000);
            }
            line.summary.replaceChildren(...parts);
            line.summary.classList.toggle('text-red-600', exceeded || missing !== 0);
        }
        const preview = form.querySelector('#pickup-preview');
        const tickets = pickups.size === 1 ? '1 ticket de retiro' : pickups.size + ' tickets de retiro';
        preview.textContent = immediate ? 'Entrega inmediata + ' + tickets : tickets;
        preview.hidden = !ready || !pickups.size || (pickups.size === 1 && !immediate);
        const [cash, ...electronic] = methods.map(input => cents(input.value));
        const balance = paymentBalance(total, cash, electronic.reduce((sum, amount) => sum + amount, 0));
        form.querySelector('#balance').textContent = ready ? balance.text : 'Revisá la distribución de productos.';
        form.querySelector('button').disabled = form.dataset.cashOpen === '0' || !ready || !balance.valid;
    }

    function showPayment(reset) {
        for (const input of methods) {
            const selected = payment.value === input.name;
            input.disabled = !selected && payment.value !== 'mixed';
            input.closest('.form-field').hidden = input.disabled;
            if (reset) {
                input.value = selected ? form.dataset.total : '';
            }
        }
        refresh();
    }

    if (delivery) {
        delivery.onchange = () => {
            allocate(delivery.value);
            delivery.value = '';
            refresh();
        };
    }
    payment.onchange = () => showPayment(true);
    form.addEventListener('input', event => {
        if (event.target.matches('input')) {
            refresh();
        }
    });
    form.addEventListener('invalid', event => {
        const details = event.target.closest('details');
        if (details) {
            details.open = true;
        }
    }, true);

    const retry = form.dataset.retry === '1';
    if (retry) {
        for (const line of lines) {
            line.syncDestination();
        }
        const paid = methods.filter(input => input.value !== '');
        payment.value = paid.length === 1 ? paid[0].name : 'mixed';
    } else {
        allocate();
    }
    showPayment(!retry);
}

if (typeof document !== 'undefined') {
    setupCheckout(document.querySelector('#checkout'));
}
