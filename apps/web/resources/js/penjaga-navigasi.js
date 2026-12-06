// Penjaga navigasi di dalam aplikasi (wire:navigate). Navigasi Livewire tidak memicu
// `beforeunload`, sehingga perekaman atau unggahan yang sedang berjalan bisa berhenti diam-diam
// saat pengguna mengklik menu. Livewire mengirim event `livewire:navigate` yang dapat dibatalkan
// (juga untuk tombol Kembali dan redirect `navigate: true`); bila pengguna tidak setuju,
// `preventDefault()` membatalkan perpindahan halaman.

/**
 * @param {() => string|null} pesan teks konfirmasi selama ada pekerjaan yang harus dijaga, selain itu null
 * @param {{ konfirmasi?: (teks: string) => boolean, target?: EventTarget }} [opsi]
 * @returns {() => void} pelepas penjaga (panggil di `destroy()` komponen)
 */
export function pasangPenjagaNavigasi(pesan, { konfirmasi = (teks) => window.confirm(teks), target = document } = {}) {
    const penangan = (event) => {
        const teks = pesan();
        if (teks && !konfirmasi(teks)) {
            event.preventDefault();
        }
    };
    target.addEventListener('livewire:navigate', penangan);

    return () => target.removeEventListener('livewire:navigate', penangan);
}
