// Komponen Alpine bagian Rekaman di halaman rapat (livewire/meetings/recording-panel).
// Token dan pencatatan lewat aksi Livewire RecordingPanel: tokenUnggah, daftarkan, selesai.
import { pasangPenjagaNavigasi } from '../penjaga-navigasi.js';
import { UploadError, checkFile, galatPanggilanWeb, messageFor, uploadFile } from './uploader.js';

/** Token diperbarui bila sisa masa berlakunya kurang dari ini (detik). */
const TOKEN_MARGIN_SECONDS = 60;

const PESAN_TINGGALKAN = 'Unggahan rekaman belum selesai. Jika pindah halaman, unggahan dihentikan dan berkas perlu diunggah ulang. Tetap pindah halaman?';

document.addEventListener('alpine:init', () => {
    window.Alpine.data('panelRekaman', () => ({
        berkas: null,
        mime: null,
        sibuk: false,
        persen: 0,
        keterangan: '',
        galat: '',
        token: null,
        _batal: null,
        _lepasPenjaga: null,

        init() {
            this._onBeforeUnload = (event) => {
                if (this.sibuk) {
                    event.preventDefault();
                    event.returnValue = '';
                }
            };
            window.addEventListener('beforeunload', this._onBeforeUnload);
            // wire:navigate tidak memicu beforeunload (lihat penjaga-navigasi.js).
            this._lepasPenjaga = pasangPenjagaNavigasi(() => (this.sibuk ? PESAN_TINGGALKAN : null));
        },

        destroy() {
            this._lepasPenjaga?.();
            window.removeEventListener('beforeunload', this._onBeforeUnload);
            // Pengguna setuju pindah halaman: hentikan permintaan yang masih berjalan.
            this._batal?.abort();
        },

        pilih(event) {
            this.galat = '';
            this.persen = 0;
            this.keterangan = '';
            this.berkas = null;

            const file = event.target.files?.[0];
            if (!file) {
                return;
            }

            const check = checkFile(file);
            if (check.error) {
                this.galat = check.error;
                event.target.value = '';

                return;
            }

            this.berkas = file;
            this.mime = check.mime;
        },

        async unggah() {
            if (!this.berkas || this.sibuk) {
                return;
            }

            this.sibuk = true;
            this.galat = '';
            this.persen = 0;
            this.keterangan = 'Menyiapkan unggahan…';
            this._batal = new AbortController();
            const sinyal = this._batal.signal;
            const panggilWeb = async (aksi) => {
                try {
                    return await aksi();
                } catch (error) {
                    throw galatPanggilanWeb(error);
                }
            };

            const tokens = {
                get: async () => {
                    if (!this.token || this.token.expires_at - Date.now() / 1000 < TOKEN_MARGIN_SECONDS) {
                        await tokens.refresh();
                    }

                    return this.token;
                },
                refresh: async () => {
                    const result = await panggilWeb(() => this.$wire.tokenUnggah());
                    if (result?.error) {
                        throw new UploadError('konfigurasi', result.error);
                    }
                    this.token = result;
                },
            };

            try {
                const uploadId = await uploadFile({
                    file: this.berkas,
                    meetingId: this.$root.dataset.meetingId,
                    mime: this.mime,
                    tokens,
                    fetchImpl: (url, options) => fetch(url, { ...options, signal: sinyal }),
                    // Setelah dibatalkan, jangan menunggu jeda coba ulang jaringan.
                    sleep: (ms) => (sinyal.aborted ? Promise.resolve() : new Promise((resolve) => setTimeout(resolve, ms))),
                    register: async (id, filename, mime, size) => {
                        const result = await panggilWeb(() => this.$wire.daftarkan(id, filename, mime, size));
                        if (result?.error) {
                            throw new UploadError('web', result.error);
                        }
                    },
                    onProgress: (sent, total) => {
                        this.persen = Math.floor((sent / total) * 100);
                        this.keterangan = `Mengunggah ${formatMb(sent)} dari ${formatMb(total)} MB`;
                    },
                });

                this.keterangan = 'Memeriksa rekaman…';
                const result = await panggilWeb(() => this.$wire.selesai(uploadId));
                if (result?.error) {
                    throw new UploadError('web', result.error);
                }

                this.persen = 100;
                this.keterangan = 'Rekaman siap diproses.';
                this.berkas = null;
                this.$refs.berkas.value = '';
            } catch (error) {
                this.galat = messageFor(error);
                this.keterangan = '';
                this.persen = 0;
            } finally {
                this.sibuk = false;
                this._batal = null;
            }
        },
    }));
});

function formatMb(bytes) {
    return (bytes / 1048576).toLocaleString('id-ID', { minimumFractionDigits: 1, maximumFractionDigits: 1 });
}
