// Jalankan: npm run test:js
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { pasangPenjagaNavigasi } from './penjaga-navigasi.js';

function navigasi(target) {
    const event = new Event('livewire:navigate', { cancelable: true });
    target.dispatchEvent(event);

    return event.defaultPrevented;
}

test('tidak bertanya dan tidak membatalkan bila tidak ada pekerjaan', () => {
    const target = new EventTarget();
    let ditanya = 0;
    pasangPenjagaNavigasi(() => null, { target, konfirmasi: () => ++ditanya && false });
    assert.equal(navigasi(target), false);
    assert.equal(ditanya, 0);
});

test('membatalkan navigasi bila pengguna tidak setuju', () => {
    const target = new EventTarget();
    const ditanya = [];
    pasangPenjagaNavigasi(() => 'Perekaman sedang berjalan.', { target, konfirmasi: (t) => ditanya.push(t) && false });
    assert.equal(navigasi(target), true);
    assert.deepEqual(ditanya, ['Perekaman sedang berjalan.']);
});

test('navigasi berlanjut bila pengguna setuju', () => {
    const target = new EventTarget();
    pasangPenjagaNavigasi(() => 'Perekaman sedang berjalan.', { target, konfirmasi: () => true });
    assert.equal(navigasi(target), false);
});

test('pelepas mencabut penjaga', () => {
    const target = new EventTarget();
    const lepas = pasangPenjagaNavigasi(() => 'x', { target, konfirmasi: () => false });
    lepas();
    assert.equal(navigasi(target), false);
});
