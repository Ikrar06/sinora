// Pengirim bagian rekaman (A6.2, KNF-16): setiap potongan disimpan dulu ke antrean (IndexedDB di
// peramban), baru dikirim berurutan; dihapus hanya setelah layanan AI menjawab 200. Bila jaringan
// putus, bagian tetap di antrean dan dikirim ulang saat `kirim()` dipanggil lagi (event `online`,
// timer, atau saat Hentikan). Penyimpanan dan API disuntikkan agar teruji tanpa peramban.
import { adalahSementara } from '../ai-upload/uploader.js';

/**
 * Menjalankan `langkah` sampai berhasil selama galatnya sementara (jaringan putus, layanan
 * sibuk); galat permanen diteruskan. Dipakai saat Hentikan agar gangguan koneksi tidak
 * menggagalkan penyelesaian rekaman yang audionya masih aman di perangkat.
 *
 * @template T
 * @param {() => Promise<T>} langkah
 * @param {{ sementara?: (e: unknown) => boolean, tunggu?: (ms: number) => Promise<void>, jedaMs?: number, saatMenunggu?: (e: unknown) => void }} [opsi]
 * @returns {Promise<T>}
 */
export async function ulangiSelamaSementara(langkah, {
    sementara = adalahSementara,
    tunggu = (ms) => new Promise((resolve) => setTimeout(resolve, ms)),
    jedaMs = 5000,
    saatMenunggu = () => {},
} = {}) {
    for (;;) {
        try {
            return await langkah();
        } catch (error) {
            if (!sementara(error)) {
                throw error;
            }
            saatMenunggu(error);
            await tunggu(jedaMs);
        }
    }
}

export class PengirimBagian {
    /**
     * @param {object} deps
     * @param {{ simpan(b: {uploadId: string, partNo: number, blob: Blob}): Promise<void>,
     *           daftar(uploadId: string): Promise<{partNo: number, blob: Blob}[]>,
     *           hapus(uploadId: string, partNo: number): Promise<void> }} deps.antrean
     * @param {(uploadId: string, partNo: number, blob: Blob) => Promise<void>} deps.put
     * @param {string} deps.uploadId
     * @param {(status: {terkirim: number, tertunda: number, galat: Error|null}) => void} [deps.onStatus]
     */
    constructor({ antrean, put, uploadId, onStatus = () => {} }) {
        this.antrean = antrean;
        this.put = put;
        this.uploadId = uploadId;
        this.onStatus = onStatus;
        this.terkirim = 0;
        this.berjalan = null;
        this.lagi = false;
        /** Galat pengiriman terakhir (null bila putaran terakhir berhasil). */
        this.galat = null;
    }

    /** Simpan potongan ke antrean lalu coba kirim. */
    async tambah(partNo, blob) {
        await this.antrean.simpan({ uploadId: this.uploadId, partNo, blob });
        return this.kirim();
    }

    /**
     * Kirim semua bagian di antrean berurutan. Panggilan bersamaan digabung: bila pengiriman
     * sedang berjalan, satu putaran lagi dijadwalkan setelahnya.
     * @returns {Promise<number>} jumlah bagian yang masih tertunda
     */
    kirim() {
        if (this.berjalan) {
            this.lagi = true;
            return this.berjalan;
        }
        this.berjalan = this._putar().finally(() => {
            this.berjalan = null;
        });

        return this.berjalan;
    }

    async _putar() {
        let tertunda = 0;
        this.galat = null;
        do {
            this.lagi = false;
            const bagian = (await this.antrean.daftar(this.uploadId)).sort((a, b) => a.partNo - b.partNo);
            tertunda = bagian.length;
            for (const b of bagian) {
                try {
                    await this.put(this.uploadId, b.partNo, b.blob);
                } catch (error) {
                    this.galat = error;
                    this.onStatus({ terkirim: this.terkirim, tertunda, galat: error });
                    return tertunda;
                }
                await this.antrean.hapus(this.uploadId, b.partNo);
                this.terkirim++;
                tertunda--;
                this.onStatus({ terkirim: this.terkirim, tertunda, galat: null });
            }
        } while (this.lagi);

        return tertunda;
    }
}

/** Antrean di memori dengan antarmuka yang sama seperti antrean IndexedDB (untuk tes). */
export class AntreanMemori {
    constructor() {
        this.isi = new Map();
    }

    async simpan({ uploadId, partNo, blob }) {
        this.isi.set(`${uploadId}#${partNo}`, { uploadId, partNo, blob });
    }

    async daftar(uploadId) {
        return [...this.isi.values()].filter((b) => b.uploadId === uploadId);
    }

    async hapus(uploadId, partNo) {
        this.isi.delete(`${uploadId}#${partNo}`);
    }
}
