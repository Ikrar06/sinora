// Jalankan: npm run test:js
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { UploadError, adalahSementara, galatPanggilanWeb, putPart } from './uploader.js';

const tokens = { get: async () => ({ token: 't', ai_url: 'http://ai.test' }), refresh: async () => {} };
const tanpaJeda = async () => {};

function respons(status, body) {
    return { ok: status >= 200 && status < 300, status, json: async () => body };
}

test('galat jaringan dan layanan sibuk dianggap sementara', () => {
    assert.equal(adalahSementara(new UploadError('jaringan')), true);
    assert.equal(adalahSementara(new UploadError('http_503', undefined, 503)), true);
    assert.equal(adalahSementara(new UploadError('http_408', undefined, 408)), true);
    assert.equal(adalahSementara(new UploadError('http_429', undefined, 429)), true);
});

test('galat permanen tidak dianggap sementara', () => {
    assert.equal(adalahSementara(new UploadError('upload_deleted', undefined, 404)), false);
    assert.equal(adalahSementara(new UploadError('token_invalid', undefined, 401)), false);
    assert.equal(adalahSementara(new UploadError('konfigurasi', 'AI belum dikonfigurasi')), false);
    assert.equal(adalahSementara(new Error('lain')), false);
    assert.equal(adalahSementara({ status: null }), false);
});

test('penolakan aksi Livewire tanpa status menjadi galat jaringan', () => {
    const galat = galatPanggilanWeb({ status: null, body: null, json: null, errors: null });
    assert.ok(galat instanceof UploadError);
    assert.equal(galat.code, 'jaringan');
    assert.equal(adalahSementara(galat), true);
});

test('penolakan aksi Livewire 5xx sementara, 419 permanen', () => {
    assert.equal(adalahSementara(galatPanggilanWeb({ status: 502 })), true);
    const sesi = galatPanggilanWeb({ status: 419 });
    assert.equal(sesi.code, 'sesi_habis');
    assert.equal(adalahSementara(sesi), false);
});

test('UploadError diteruskan apa adanya', () => {
    const asli = new UploadError('konfigurasi', 'x');
    assert.equal(galatPanggilanWeb(asli), asli);
});

test('status HTTP terbawa di galat respons layanan AI', async () => {
    let panggilan = 0;
    const fetchImpl = async () => {
        panggilan++;
        return respons(503, { error: { code: 'busy', message: 'sibuk' } });
    };
    await assert.rejects(
        putPart({ uploadId: 'upl_a', partNo: 1, body: 'x', tokens, fetchImpl, sleep: tanpaJeda }),
        (galat) => galat instanceof UploadError && galat.status === 503 && adalahSementara(galat),
    );
    assert.equal(panggilan, 4, 'tiga kali coba ulang sebelum menyerah');
});

test('unggahan dihapus tidak dicoba ulang dan permanen', async () => {
    const fetchImpl = async () => respons(410, { error: { code: 'upload_deleted', message: 'dihapus' } });
    await assert.rejects(
        putPart({ uploadId: 'upl_a', partNo: 1, body: 'x', tokens, fetchImpl, sleep: tanpaJeda }),
        (galat) => galat.code === 'upload_deleted' && galat.status === 410 && !adalahSementara(galat),
    );
});
