const search = document.querySelector('#search-product');
const choices = document.querySelector('#choices');
const cart = document.querySelector('#cart');
const add = document.querySelector('#add-product');
const save = document.querySelector('#save-sale');
const catalog = products.flatMap(product => [
    { id: null, name: product.unit.name, factor: 1 }, ...product.presentations,
].map(pack => ({
    product_id: product.id, presentation_id: pack.id,
    label: product.sku + ' · ' + product.name + ' / ' + pack.name + ' × ' + Number(pack.factor),
})));

function filterProducts() {
    const query = search.value.trim().toLowerCase();
    choices.replaceChildren();
    catalog.forEach((entry, index) => {
        if (entry.label.toLowerCase().includes(query)) {
            choices.add(new Option(entry.label, index));
        }
    });
    add.disabled = !choices.length;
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
        add.click();
    }
};
add.onclick = () => appendItem(catalog[choices.value]);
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
