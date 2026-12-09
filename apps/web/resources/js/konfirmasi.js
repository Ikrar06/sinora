// Dialog konfirmasi SINORA. Menggantikan confirm() bawaan peramban (kotak "localhost says" dengan
// tombol OK/Cancel yang bisa berbahasa Inggris) untuk semua wire:confirm, tanpa mengubah tiap Blade.
//
// Livewire 4 menjalankan wire:confirm lewat `el.__livewire_confirm(action, instead)`. Hook
// `directive.init` kita berjalan setelah milik Livewire, lalu mengganti fungsi itu dengan versi
// asinkron: klik aslinya selalu dihentikan (`instead()`), dan aksinya dijalankan setelah pengguna
// memilih tombol konfirmasi.

const KATA_BAHAYA = /^(hapus|nonaktifkan|kosongkan|tarik|cabut|hentikan|batalkan)\b/i;

/**
 * Pecah pesan menjadi judul (kalimat tanya pertama) dan keterangan (sisanya).
 *
 * @param {string} pesan
 * @returns {{ judul: string, isi: string }}
 */
export function pecahPesan(pesan) {
    const teks = String(pesan ?? '').trim();
    const akhirTanya = teks.indexOf('?');
    if (akhirTanya === -1 || akhirTanya === teks.length - 1) {
        return { judul: teks, isi: '' };
    }

    return { judul: teks.slice(0, akhirTanya + 1), isi: teks.slice(akhirTanya + 1).trim() };
}

/**
 * Label tombol konfirmasi: kata kerja pertama pesan ("Hapus", "Ajukan", "Gabungkan").
 *
 * @param {string} judul
 * @returns {string}
 */
export function labelTombol(judul) {
    const kata = String(judul ?? '').trim().split(/\s+/)[0]?.replace(/[^\p{L}-]/gu, '') ?? '';

    return kata === '' ? 'Lanjutkan' : kata.charAt(0).toUpperCase() + kata.slice(1).toLowerCase();
}

/**
 * Tampilkan dialog konfirmasi. Tanpa elemen dialog (mis. di halaman tanpa layout aplikasi),
 * kembali ke confirm() bawaan agar aksi tetap terlindungi.
 *
 * @param {string} pesan
 * @param {{ tombol?: string, bahaya?: boolean }} [opsi]
 * @returns {Promise<boolean>}
 */
export function konfirmasi(pesan, opsi = {}) {
    const dialog = document.getElementById('dialog-konfirmasi');
    if (!(dialog instanceof HTMLDialogElement) || typeof dialog.showModal !== 'function') {
        return Promise.resolve(window.confirm(pesan));
    }

    const { judul, isi } = pecahPesan(pesan);
    const ya = dialog.querySelector('[data-ya]');
    const batal = dialog.querySelector('[data-batal]');
    dialog.querySelector('#dialog-konfirmasi-judul').textContent = judul;
    dialog.querySelector('#dialog-konfirmasi-isi').textContent = isi;
    ya.textContent = opsi.tombol ?? labelTombol(judul);
    ya.toggleAttribute('data-bahaya', opsi.bahaya ?? KATA_BAHAYA.test(judul));
    dialog.returnValue = '';

    return new Promise((resolve) => {
        dialog.addEventListener('close', () => resolve(dialog.returnValue === 'ya'), { once: true });
        dialog.showModal();
        // Aksi berbahaya: fokus awal di Batal agar Enter tidak langsung menghapus.
        (ya.hasAttribute('data-bahaya') ? batal : ya).focus();
    });
}

window.sinoraKonfirmasi = konfirmasi;

document.addEventListener('livewire:init', () => {
    window.Livewire.hook('directive.init', ({ el, directive }) => {
        if (directive.value !== 'confirm' || directive.modifiers.includes('prompt')) {
            return;
        }
        el.__livewire_confirm = (action, instead) => {
            instead();
            konfirmasi(directive.expression.replaceAll('\\n', '\n')).then((setuju) => {
                if (setuju) {
                    action();
                }
            });
        };
    });
});
