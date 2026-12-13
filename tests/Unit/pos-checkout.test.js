import { test } from 'node:test';
import assert from 'node:assert/strict';
import { assignDestination, deliveryLabel, distribute, paymentBalance } from '../../public/pos-checkout.js';

test('Prioriza una tienda con existencias y espera la confirmación de entrega', () => {
    const store = { id: '1', store: true, remaining: 1200000 };
    const warehouse = { id: '2', store: false, remaining: 3500000 };
    assert.equal(distribute(10000, [warehouse, store], 'later'), 0);
    assert.equal(store.later, 10000);
    assert.equal(store.now, 0);
    assert.equal(warehouse.later, 0);
});

test('Solo entrega ahora desde la tienda elegida y reserva el resto sin duplicar existencias', () => {
    const store = { id: '1', store: true, remaining: 12500 };
    const warehouse = { id: '2', store: false, remaining: 20000 };
    assert.equal(distribute(20000, [warehouse, store], '1'), 0);
    assert.equal(store.now, 12500);
    assert.equal(warehouse.later, 7500);
    assert.equal(distribute(15000, [warehouse, store], '1'), 2500);
    assert.equal(warehouse.now, 0);
    assert.equal(distribute(10000, [], 'later'), 10000);
});

test('Calcula el cambio de un pago combinado y rechaza faltantes o sobrepagos electrónicos', () => {
    assert.equal(paymentBalance(21400, 21400, 0).valid, true);
    assert.equal(paymentBalance(21400, 20000, 5000).text, 'Cambio L 36.00');
    assert.equal(paymentBalance(21400, 20000, 0).valid, false);
    assert.equal(paymentBalance(21400, 0, 21500).valid, false);
    assert.equal(paymentBalance(21400, 100, 21400).valid, false);
});

test('Cambiar la entrega de una unidad elimina toda asignación previa y conserva el pedido', () => {
    const inputs = [{ value: '1' }, { value: '' }, { value: '' }];
    assignDestination(inputs, inputs[2], 10000);
    assert.deepEqual(inputs.map(input => input.value), ['', '', '1']);
    assignDestination(inputs, inputs[0], 10000);
    assert.deepEqual(inputs.map(input => input.value), ['1', '', '']);
});

test('La entrega muestra la ubicación asignada aunque se haya preferido otra tienda sin stock', () => {
    const central = { id: '2', name: 'Tienda central', store: true, remaining: 30000 };
    distribute(10000, [central], '1');
    assert.deepEqual(deliveryLabel(central.later, 'Bolsa', central.name, false), {
        detail: '1 × Bolsa · Tienda central',
        mode: 'Retiro con ticket',
    });
    assert.equal(deliveryLabel(10000, 'Bolsa', central.name, true).mode, 'Entrega inmediata');
});
