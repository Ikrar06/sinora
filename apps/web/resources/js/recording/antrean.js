// Antrean IndexedDB untuk potongan rekaman (A6.2, KNF-16): potongan bertahan walau koneksi putus
// atau halaman dimuat ulang, dan dihapus hanya setelah layanan AI menerimanya.
const DB = 'sinora-rekaman';
const VERSI = 1;
const BAGIAN = 'bagian';
const SESI = 'sesi';

let dbPromise = null;

function buka() {
    if (!dbPromise) {
        dbPromise = new Promise((resolve, reject) => {
            const req = indexedDB.open(DB, VERSI);
            req.onupgradeneeded = () => {
                const db = req.result;
                if (!db.objectStoreNames.contains(BAGIAN)) {
                    db.createObjectStore(BAGIAN, { keyPath: ['uploadId', 'partNo'] }).createIndex('uploadId', 'uploadId');
                }
                if (!db.objectStoreNames.contains(SESI)) {
                    db.createObjectStore(SESI, { keyPath: 'uploadId' }).createIndex('meetingId', 'meetingId');
                }
            };
            req.onsuccess = () => resolve(req.result);
            req.onerror = () => reject(req.error);
        });
    }

    return dbPromise;
}

async function jalankan(store, mode, fn) {
    const db = await buka();
    return new Promise((resolve, reject) => {
        const tx = db.transaction(store, mode);
        const req = fn(tx.objectStore(store));
        tx.oncomplete = () => resolve(req?.result);
        tx.onerror = () => reject(tx.error);
        tx.onabort = () => reject(tx.error);
    });
}

/** Antarmuka sama dengan AntreanMemori (pengirim.js). */
export const antreanIndexedDb = {
    simpan: ({ uploadId, partNo, blob }) => jalankan(BAGIAN, 'readwrite', (s) => s.put({ uploadId, partNo, blob })),
    daftar: (uploadId) => jalankan(BAGIAN, 'readonly', (s) => s.index('uploadId').getAll(uploadId)),
    hapus: (uploadId, partNo) => jalankan(BAGIAN, 'readwrite', (s) => s.delete([uploadId, partNo])),
};

/**
 * Sesi rekaman: { uploadId, meetingId, filename, mime, bagianTerakhir, dimulai }.
 * Dihapus setelah unggahan diselesaikan (`complete`).
 */
export const sesiRekaman = {
    simpan: (sesi) => jalankan(SESI, 'readwrite', (s) => s.put(sesi)),
    hapus: (uploadId) => jalankan(SESI, 'readwrite', (s) => s.delete(uploadId)),
    tertunda: (meetingId) => jalankan(SESI, 'readonly', (s) => s.index('meetingId').getAll(meetingId)),
};
