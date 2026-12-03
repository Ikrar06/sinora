// Jalankan: npm run test:js (node --test, tanpa dependensi).
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { areaPotong, batasCoretan } from './crop.js';

function gambarPutih(width, height) {
    return { width, height, data: new Uint8ClampedArray(width * height * 4).fill(255) };
}

function titik(gambar, x, y) {
    const i = (y * gambar.width + x) * 4;
    gambar.data[i] = 17;
    gambar.data[i + 1] = 24;
    gambar.data[i + 2] = 39;
}

test('kanvas putih tidak punya coretan', () => {
    assert.equal(batasCoretan(gambarPutih(40, 20)), null);
});

test('batas mencakup semua piksel gelap', () => {
    const g = gambarPutih(400, 120);
    titik(g, 150, 50);
    titik(g, 260, 70);
    titik(g, 200, 40);
    assert.deepEqual(batasCoretan(g), { x: 150, y: 40, lebar: 111, tinggi: 31 });
});

test('piksel abu sangat terang (antialias latar) diabaikan', () => {
    const g = gambarPutih(10, 10);
    const i = (5 * 10 + 5) * 4;
    g.data[i] = g.data[i + 1] = g.data[i + 2] = 250;
    assert.equal(batasCoretan(g), null);
});

test('area potong diberi bingkai dan tetap di dalam kanvas', () => {
    const area = areaPotong({ x: 150, y: 40, lebar: 111, tinggi: 31 }, 400, 120);
    assert.deepEqual(area, { x: 137, y: 27, lebar: 137, tinggi: 57 });
});

test('coretan di tepi tidak keluar dari kanvas', () => {
    const area = areaPotong({ x: 0, y: 0, lebar: 30, tinggi: 5 }, 400, 120);
    assert.ok(area.x >= 0 && area.y >= 0);
    assert.ok(area.x + area.lebar <= 400 && area.y + area.tinggi <= 120);
});

test('titik tunggal dilebarkan ke ukuran minimum server 50 x 20', () => {
    const area = areaPotong({ x: 200, y: 60, lebar: 1, tinggi: 1 }, 400, 120);
    assert.ok(area.lebar >= 50 && area.tinggi >= 20);
});
