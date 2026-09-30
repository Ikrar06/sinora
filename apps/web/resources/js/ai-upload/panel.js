// Komponen Alpine bagian Rekaman di halaman rapat (livewire/meetings/recording-panel).
// Token dan pencatatan lewat aksi Livewire RecordingPanel: tokenUnggah, daftarkan, selesai.
import { UploadError, checkFile, messageFor, uploadFile } from './uploader.js';

/** Token diperbarui bila sisa masa berlakunya kurang dari ini (detik). */
const TOKEN_MARGIN_SECONDS = 60;

document.addEventListener('alpine:init', () => {
    window.Alpine.data('panelRekaman', () => ({
        berkas: null,
        mime: null,
        sibuk: false,
        persen: 0,
        keterangan: '',
        galat: '',
        token: null,

        init() {
            window.addEventListener('beforeunload', (event) => {
                if (this.sibuk) {
                    event.preventDefault();
                    event.returnValue = '';
                }
            });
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

            const tokens = {
                get: async () => {
                    if (!this.token || this.token.expires_at - Date.now() / 1000 < TOKEN_MARGIN_SECONDS) {
                        await tokens.refresh();
                    }

                    return this.token;
                },
                refresh: async () => {
                    const result = await this.$wire.tokenUnggah();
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
                    register: async (id, filename, mime, size) => {
                        const result = await this.$wire.daftarkan(id, filename, mime, size);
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
                const result = await this.$wire.selesai(uploadId);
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
            }
        },
    }));
});

function formatMb(bytes) {
    return (bytes / 1048576).toLocaleString('id-ID', { minimumFractionDigits: 1, maximumFractionDigits: 1 });
}
