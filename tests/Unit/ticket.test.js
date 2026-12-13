import { test } from 'node:test';
import assert from 'node:assert/strict';
import { ticketMatrix } from '../../public/ticket.js';

test('El QR de retiro coincide con la matriz de referencia de ReportLab 1-Q, máscara 0', () => {
    const rows = ticketMatrix('0123456789ABCDEF').map(row => row.reduce((bits, dark) => bits * 2 + Number(dark), 0));
    assert.deepEqual(rows, [
        0x1fdf7f, 0x105b41, 0x17515d, 0x17555d, 0x175c5d, 0x104641, 0x1fd57f,
        0x1600, 0xd6c5f, 0x388d8, 0x19c3d5, 0x1d96ce, 0x1de19, 0x16de,
        0x1fde71, 0x1044ca, 0x175a00, 0x174e36, 0x175cc1, 0x105323, 0x1fc145,
    ]);
    assert.throws(() => ticketMatrix('RET-123'));
});
