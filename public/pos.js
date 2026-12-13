const customerDialog = document.querySelector('#customer-dialog');
const customerSearch = document.querySelector('#customer-search');
const customerResults = document.querySelector('#customer-results');
const customerId = document.querySelector('#customer_id');
const registration = document.querySelector('#register-customer');

function filterCustomers() {
    const term = customerSearch.value.trim().toLocaleLowerCase('es');
    let found = false;
    for (const option of customerResults.children) {
        option.hidden = !option.textContent.toLocaleLowerCase('es').includes(term);
        found ||= !option.hidden;
    }
    document.querySelector('#customer-empty').hidden = found;
}

function identifyCustomer() {
    customerSearch.value = '';
    filterCustomers();
    customerDialog.showModal();
    customerSearch.focus();
}

function chooseCustomer(option) {
    customerId.value = option.dataset.clientId;
    document.querySelector('#customer-label').textContent = option.dataset.clientName ?? 'Consumidor final';
    customerDialog.close();
}

document.querySelector('#identify-customer').onclick = identifyCustomer;
customerSearch.oninput = filterCustomers;
customerDialog.addEventListener('click', event => {
    const option = event.target.closest('[data-client-id]');
    if (option) {
        chooseCustomer(option);
    }
});
customerId.form.addEventListener('submit', event => {
    if (!customerId.value) {
        event.preventDefault();
        identifyCustomer();
    }
});

registration.onsubmit = async event => {
    event.preventDefault();
    const submit = registration.querySelector('button');
    const error = registration.querySelector('[role="alert"]');
    if (submit.disabled) {
        return;
    }
    submit.disabled = true;
    error.textContent = '';
    try {
        const fields = new FormData(registration);
        fields.set('code', 'CLI-' + crypto.getRandomValues(new Uint32Array(2)).join(''));
        const response = await fetch(registration.action, {
            method: 'POST',
            headers: { Accept: 'application/json' },
            body: fields,
        });
        if (response.status === 422) {
            const { errors } = await response.json();
            error.textContent = Object.values(errors).flat().join(' ');
            return;
        }
        if (response.status !== 201) {
            throw new Error('Registration failed');
        }
        const { data } = await response.json();
        const option = element('button', 'rounded-md p-2 text-left hover:bg-zinc-100 dark:hover:bg-zinc-800',
            data.name + ' · ' + data.code);
        option.type = 'button';
        option.dataset.clientId = data.id;
        option.dataset.clientName = data.name;
        customerResults.prepend(option);
        registration.reset();
        registration.closest('details').open = false;
        chooseCustomer(option);
    } catch {
        error.textContent = 'No se pudo confirmar el registro. Revisá la conexión y buscá al cliente antes de reintentar.';
    } finally {
        submit.disabled = false;
    }
};

const search = document.querySelector('#search-product');
const grid = document.querySelector('#product-grid');
const status = document.querySelector('#product-status');
const pages = document.querySelector('#product-pages');
const previous = document.querySelector('#previous-page');
const next = document.querySelector('#next-page');
const pageLabel = document.querySelector('#page-label');
const cart = document.querySelector('#cart');
const save = document.querySelector('#save-sale');
const catalog = products.flatMap(product => [
    { id: null, name: product.unit.name, factor: 1 }, ...product.presentations,
].map(pack => ({
    product_id: product.id, presentation_id: pack.id,
    pack: pack.name + ' × ' + Number(pack.factor),
    label: product.sku + ' · ' + product.name + ' / ' + pack.name + ' × ' + Number(pack.factor),
})));

const pageSize = 12;
let page = 1;
let matches = [];

function element(tag, className, text) {
    const node = document.createElement(tag);
    node.className = className;
    node.textContent = text ?? '';
    return node;
}

function productCard(product) {
    const card = element('li', 'product-card');
    let image;
    if (product.image_url) {
        image = element('img', 'product-card-image');
        image.src = product.image_url;
        image.alt = product.name;
        image.loading = 'lazy';
    } else {
        image = element('span', 'product-card-image product-thumb--empty', 'Sin foto');
    }
    const packs = element('select', 'form-input');
    packs.setAttribute('aria-label', 'Presentación de ' + product.name);
    catalog.forEach((entry, position) => {
        if (entry.product_id === product.id) {
            packs.add(new Option(entry.pack, position));
        }
    });
    const button = element('button', 'button', 'Agregar');
    button.type = 'button';
    button.setAttribute('aria-label', 'Agregar ' + product.name);
    button.onclick = () => appendItem(catalog[packs.value]);
    card.append(
        image,
        element('span', 'product-card-code', product.sku),
        element('strong', 'product-card-name', product.name),
        element('span', 'product-card-price', 'L ' + product.price + ' / ' + product.unit.name),
        packs,
        button,
    );
    return card;
}

function showPage() {
    const last = Math.max(1, Math.ceil(matches.length / pageSize));
    page = Math.min(Math.max(page, 1), last);
    grid.replaceChildren(...matches.slice((page - 1) * pageSize, page * pageSize).map(productCard));
    status.textContent = matches.length ? matches.length + ' productos' : 'Sin productos para esta búsqueda.';
    pageLabel.textContent = 'Página ' + page + ' de ' + last;
    previous.disabled = page === 1;
    next.disabled = page === last;
    pages.hidden = last === 1;
}

function filterProducts() {
    const query = search.value.trim().toLowerCase();
    matches = products.filter(product => (product.sku + ' · ' + product.name).toLowerCase().includes(query));
    page = 1;
    showPage();
}

let index = 0;
function appendItem(item) {
    const entry = catalog.find(row => row.product_id == item.product_id && row.presentation_id == (item.presentation_id || null));
    const row = document.createElement('div');
    row.className = 'filter-form';
    const prefix = 'items[' + index++ + ']';
    const title = document.createElement('strong');
    title.textContent = entry?.label ?? 'Producto inactivo. Quita esta línea.';
    row.append(title);
    for (const field of ['product_id', 'presentation_id']) {
        const input = document.createElement('input');
        input.type = 'hidden';
        input.name = prefix + '[' + field + ']';
        input.value = item[field] ?? '';
        row.append(input);
    }
    const quantity = document.createElement('input');
    quantity.type = 'number';
    quantity.required = true;
    quantity.className = 'form-input';
    quantity.setAttribute('aria-label', 'Cantidad de ' + title.textContent);
    quantity.min = quantity.step = '0.0001';
    quantity.name = prefix + '[quantity]';
    quantity.value = item.quantity ?? 1;
    const remove = document.createElement('button');
    remove.type = 'button';
    remove.textContent = 'Quitar';
    remove.onclick = () => {
        row.remove();
        save.disabled = !cart.childElementCount;
    };
    row.append(quantity, remove);
    cart.append(row);
    save.disabled = false;
}

search.oninput = filterProducts;
search.onkeydown = event => {
    if (event.key === 'Enter') {
        event.preventDefault();
        grid.querySelector('button')?.click();
    }
};
previous.onclick = () => {
    page--;
    showPage();
};
next.onclick = () => {
    page++;
    showPage();
};
save.disabled = true;
filterProducts();
items.forEach(appendItem);
const editor = document.querySelector('#editor');
const checkout = document.querySelector('#checkout');
if (checkout) {
    const syncCheckout = () => {
        checkout.style.display = editor.open ? 'none' : '';
    };
    editor.ontoggle = syncCheckout;
    syncCheckout();
}
