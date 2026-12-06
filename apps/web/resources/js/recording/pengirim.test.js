// Jalankan: npm run test:js
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { UploadError, galatPanggilanWeb } from '../ai-upload/uploader.js';
import { AntreanMemori, PengirimBagian, ulangiSelamaSementara } from './pengirim.js';

function pengirim({ gagal = new Set() } = {}) {
    const antrean = new AntreanMemori();
    const dikirim = [];
    const p = new PengirimBagian({
        antrean,
        uploadId: 'upl_a',
        put: async (id, partNo, blob) => {
            if (gagal.has(partNo)) {
                throw new Error('jaringan');
            }
            dikirim.push([partNo, blob]);
        },
    });

    return { p, antrean, dikirim };
}

test('bagian dikirim berurutan lalu dihapus dari antrean', async () => {
    const { p, antrean, dikirim } = pengirim();
    await antrean.simpan({ uploadId: 'upl_a', partNo: 2, blob: 'b' });
    await p.tambah(1, 'a');
    assert.deepEqual(dikirim, [[1, 'a'], [2, 'b']]);
    assert.equal((await antrean.daftar('upl_a')).length, 0);
    assert.equal(p.terkirim, 2);
});

test('jaringan putus: bagian tetap di antrean dan terkirim saat dicoba lagi (KNF-16)', async () => {
    const gagal = new Set([2]);
    const { p, antrean, dikirim } = pengirim({ gagal });
    await p.tambah(1, 'a');
    assert.equal(await p.tambah(2, 'b'), 1);
    assert.equal(await p.tambah(3, 'c'), 2); // urutan dijaga: 3 menunggu 2
    assert.deepEqual(dikirim.map(([n]) => n), [1]);
    assert.equal(p.galat?.message, 'jaringan');

    gagal.clear();
    assert.equal(await p.kirim(), 0);
    assert.deepEqual(dikirim.map(([n]) => n), [1, 2, 3]);
    assert.equal((await antrean.daftar('upl_a')).length, 0);
    assert.equal(p.galat, null);
});

test('panggilan bersamaan tidak mengirim bagian ganda', async () => {
    const { p, antrean, dikirim } = pengirim();
    await antrean.simpan({ uploadId: 'upl_a', partNo: 1, blob: 'a' });
    await antrean.simpan({ uploadId: 'upl_a', partNo: 2, blob: 'b' });
    await Promise.all([p.kirim(), p.kirim(), p.tambah(3, 'c')]);
    assert.deepEqual(dikirim.map(([n]) => n), [1, 2, 3]);
});

test('antrean unggahan lain tidak ikut terkirim', async () => {
    const { p, antrean, dikirim } = pengirim();
    await antrean.simpan({ uploadId: 'upl_lain', partNo: 1, blob: 'x' });
    await p.tambah(1, 'a');
    assert.deepEqual(dikirim.map(([n]) => n), [1]);
    assert.equal((await antrean.daftar('upl_lain')).length, 1);
});

test('Hentikan menunggu selama galat sementara lalu berhasil', async () => {
    let percobaan = 0;
    const menunggu = [];
    const hasil = await ulangiSelamaSementara(async () => {
        percobaan++;
        if (percobaan < 3) {
            throw new UploadError('jaringan');
        }
        return 'selesai';
    }, { tunggu: async (ms) => menunggu.push(ms), jedaMs: 5 });
    assert.equal(hasil, 'selesai');
    assert.deepEqual(menunggu, [5, 5]);
});

test('galat permanen saat Hentikan diteruskan tanpa menunggu', async () => {
    const menunggu = [];
    await assert.rejects(
        ulangiSelamaSementara(async () => {
            throw new UploadError('upload_deleted', undefined, 410);
        }, { tunggu: async (ms) => menunggu.push(ms) }),
        (galat) => galat.code === 'upload_deleted',
    );
    assert.deepEqual(menunggu, []);
});

test('token tidak bisa diperbarui karena jaringan putus tetap ditunggu (bukan "Unggahan gagal")', async () => {
    // Livewire 4 menolak $wire.tokenUnggah() dengan { status: null } saat jaringan putus.
    const { p, antrean } = pengirim();
    let online = false;
    p.put = async () => {
        if (!online) {
            throw galatPanggilanWeb({ status: null });
        }
    };
    await antrean.simpan({ uploadId: 'upl_a', partNo: 1, blob: 'a' });
    let tunggu = 0;
    await ulangiSelamaSementara(async () => {
        const tertunda = await p.kirim();
        if (tertunda > 0) {
            throw p.galat;
        }
    }, {
        tunggu: async () => {
            tunggu++;
            online = true;
        },
    });
    assert.equal(tunggu, 1);
    assert.equal((await antrean.daftar('upl_a')).length, 0);
});

test('tetap berfungsi bila dibungkus Proxy (Alpine membungkus data komponen)', async () => {
    const { p, dikirim } = pengirim();
    const proxied = new Proxy(p, {});
    await proxied.tambah(1, 'a');
    await proxied.kirim();
    assert.deepEqual(dikirim.map(([n]) => n), [1]);
});
