// Penjaga navigasi di dalam aplikasi (wire:navigate). Navigasi Livewire tidak memicu
// `beforeunload`, sehingga perekaman atau unggahan yang sedang berjalan bisa berhenti diam-diam
// saat pengguna mengklik menu. Livewire mengirim event `livewire:navigate` yang dapat dibatalkan
// (juga untuk tombol Kembali dan redirect `navigate: true`); bila pengguna tidak setuju,
// `preventDefault()` membatalkan perpindahan halaman.
//
// `konfirmasi` boleh menjawab langsung (boolean) atau lewat Promise (dialog SINORA). Untuk Promise,
// navigasi selalu ditahan dulu, lalu dilanjutkan ke URL tujuan bila pengguna setuju.

const konfirmasiBawaan = (teks) => (typeof window.sinoraKonfirmasi === 'function' ? window.sinoraKonfirmasi(teks) : window.confirm(teks));
const lanjutkanBawaan = (url) => window.Livewire?.navigate(url);

/**
 * @param {() => string|null} pesan teks konfirmasi selama ada pekerjaan yang harus dijaga, selain itu null
 * @param {{ konfirmasi?: (teks: string) => boolean|Promise<boolean>, lanjutkan?: (url: string) => void, target?: EventTarget }} [opsi]
 * @returns {() => void} pelepas penjaga (panggil di `destroy()` komponen)
 */
export function pasangPenjagaNavigasi(pesan, { konfirmasi = konfirmasiBawaan, lanjutkan = lanjutkanBawaan, target = document } = {}) {
    let lolosSekali = false;
    const penangan = (event) => {
        if (lolosSekali) {
            lolosSekali = false;
            return;
        }
        const teks = pesan();
        if (!teks) {
            return;
        }
        const jawaban = konfirmasi(teks);
        if (jawaban instanceof Promise) {
            event.preventDefault();
            const url = event.detail?.url;
            jawaban.then((setuju) => {
                if (setuju && url) {
                    lolosSekali = true;
                    lanjutkan(String(url));
                }
            });
            return;
        }
        if (!jawaban) {
            event.preventDefault();
        }
    };
    target.addEventListener('livewire:navigate', penangan);

    return () => target.removeEventListener('livewire:navigate', penangan);
}
