// Jalankan: npm run test:js
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { FRAME_SAMPLES, FrameBuffer, downsample, formatDurasi, jedaSambungUlang, level, liveUrl, namaBerkas, pilihMime, toPcm16 } from './pcm.js';

test('jeda menyambung ulang transkrip live naik bertahap sampai 30 detik', () => {
    assert.deepEqual([0, 1, 2, 3, 4].map(jedaSambungUlang), [1000, 2000, 5000, 10000, 20000]);
    assert.equal(jedaSambungUlang(5), 30000);
    assert.equal(jedaSambungUlang(99), 30000);
    assert.equal(jedaSambungUlang(-1), 1000);
});

test('PCM16 little-endian dengan pemotongan nilai', () => {
    const view = new DataView(toPcm16(new Float32Array([0, 1, -1, 2, -2, 0.5])));
    assert.equal(view.byteLength, 12);
    assert.deepEqual([0, 2, 4, 6, 8, 10].map((o) => view.getInt16(o, true)), [0, 32767, -32768, 32767, -32768, 16383]);
});

test('frame tepat 250 ms (8000 byte), sisa disimpan untuk frame berikutnya', () => {
    const buffer = new FrameBuffer();
    assert.equal(buffer.push(new Float32Array(3000)).length, 0);
    const frames = buffer.push(new Float32Array(6000));
    assert.equal(frames.length, 2);
    assert.ok(frames.every((f) => f.byteLength === FRAME_SAMPLES * 2));
    assert.equal(buffer.pending.length, 1000);
    buffer.reset();
    assert.equal(buffer.pending.length, 0);
});

test('downsample 48 kHz → 16 kHz merata-ratakan per tiga sampel', () => {
    const out = downsample(new Float32Array([0.3, 0.3, 0.3, -0.6, 0, 0]), 48000);
    assert.equal(out.length, 2);
    assert.ok(Math.abs(out[0] - 0.3) < 1e-6 && Math.abs(out[1] + 0.2) < 1e-6);
    assert.equal(downsample(new Float32Array(5), 16000).length, 5);
    assert.throws(() => downsample(new Float32Array(5), 8000));
});

test('level, durasi, URL live, MIME, dan nama berkas', () => {
    assert.equal(level(new Float32Array(0)), 0);
    assert.equal(level(new Float32Array([1, -1])), 1);
    assert.equal(formatDurasi(247_000), '04:07');
    assert.equal(formatDurasi(3_723_000), '1:02:03');
    assert.equal(liveUrl('https://gpu.contoh.ts.net:8443/', 'a.b.c'), 'wss://gpu.contoh.ts.net:8443/v1/live?token=a.b.c');
    assert.equal(liveUrl('http://localhost:8100', 'x'), 'ws://localhost:8100/v1/live?token=x');
    assert.equal(pilihMime((m) => m === 'audio/webm'), 'audio/webm');
    assert.equal(pilihMime(() => false), null);
    assert.equal(namaBerkas(new Date(2026, 11, 4, 13, 5), 'audio/webm;codecs=opus'), 'rekaman-2026-12-04-1305.webm');
});
