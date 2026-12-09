// Jalankan: npm run test:js
import { test } from 'node:test';
import assert from 'node:assert/strict';

globalThis.window = globalThis.window ?? {};
globalThis.document = globalThis.document ?? { addEventListener() {}, getElementById() { return null; } };
const { pecahPesan, labelTombol } = await import('./konfirmasi.js');

test('judul dari kalimat tanya pertama, sisanya keterangan', () => {
    assert.deepEqual(pecahPesan('Hapus bagian ini dari notula? Isinya tetap tersimpan di riwayat versi.'), {
        judul: 'Hapus bagian ini dari notula?',
        isi: 'Isinya tetap tersimpan di riwayat versi.',
    });
    assert.deepEqual(pecahPesan('Kosongkan nama dan jabatan SPK_1?'), { judul: 'Kosongkan nama dan jabatan SPK_1?', isi: '' });
});

test('label tombol memakai kata kerja pertama', () => {
    assert.equal(labelTombol('Ajukan versi kerja ini untuk ditandatangani?'), 'Ajukan');
    assert.equal(labelTombol('Gabungkan SPK_2 ke pembicara yang dipilih?'), 'Gabungkan');
    assert.equal(labelTombol(''), 'Lanjutkan');
});
