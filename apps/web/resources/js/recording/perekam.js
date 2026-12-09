// Komponen Alpine "Rekam langsung" di panel Rekaman (A6.2: KF-04, KF-05, KNF-10, KNF-12, KNF-16).
//
// Alur: pemberitahuan perekaman (dicatat ke log audit) → getUserMedia → unggahan tanpa ukuran di
// layanan AI → MediaRecorder opus, potongan 10 detik → setiap potongan masuk antrean IndexedDB lalu
// dikirim berurutan (PengirimBagian) → Hentikan: tunggu antrean kosong → complete → web memeriksa.
// Gangguan koneksi saat Hentikan ditunggu, bukan dianggap gagal, karena audionya aman di perangkat.
// Transkrip live (pratinjau, tidak disimpan) berjalan terpisah lewat AudioWorklet + WebSocket dan
// menyambung ulang sendiri bila koneksi putus; bila gagal, perekaman tetap berjalan.
import { UploadError, completeUpload, createUpload, galatPanggilanWeb, messageFor, putPart } from '../ai-upload/uploader.js';
import { pasangPenjagaNavigasi } from '../penjaga-navigasi.js';
import { konfirmasi } from '../konfirmasi.js';
import { antreanIndexedDb, sesiRekaman } from './antrean.js';
import { FrameBuffer, LIVE_SAMPLE_RATE, downsample, formatDurasi, jedaSambungUlang, level, liveUrl, namaBerkas, pilihMime } from './pcm.js';
import { PengirimBagian, ulangiSelamaSementara } from './pengirim.js';

const POTONGAN_MS = 10_000;
const COBA_KIRIM_MS = 15_000;
const TOKEN_MARGIN_SECONDS = 60;
const FINAL_MAKS = 200;

/** Galat live yang tidak pulih dengan menyambung ulang (B6.2/B6.3); selain itu disambung ulang. */
const GALAT_LIVE_TETAP = new Set(['token_invalid', 'token_scope', 'forbidden_meeting']);

/** Kode tutup WebSocket 1008 (policy): origin atau token ditolak layanan AI. */
const TUTUP_POLICY = 1008;

const PESAN_TINGGALKAN_REKAM = 'Perekaman sedang berjalan. Jika pindah halaman, perekaman berhenti. '
    + 'Bagian yang sudah terekam tetap tersimpan di perangkat ini dan dapat dikirim dari halaman rapat ini. Tetap pindah halaman?';
const PESAN_TINGGALKAN_KIRIM = 'Rekaman sedang dikirim ke layanan AI. Jika pindah halaman, pengiriman berhenti. '
    + 'Sisa rekaman tetap tersimpan di perangkat ini dan dapat dikirim lagi dari halaman rapat ini. Tetap pindah halaman?';
const PESAN_MENUNGGU = 'Koneksi terputus. Rekaman tetap tersimpan di perangkat ini dan pengiriman dilanjutkan otomatis saat koneksi pulih…';

document.addEventListener('alpine:init', () => {
    window.Alpine.data('perekamLangsung', () => ({
        keadaan: 'siap', // siap | izin | merekam | jeda | menyelesaikan
        galat: '',
        info: '',
        durasi: '00:00',
        levelSuara: 0,
        terkirim: 0,
        tertunda: 0,
        offline: !navigator.onLine,
        liveStatus: 'mati', // mati | menyambung | aktif | gagal
        liveUlang: false,
        finals: [],
        partial: '',
        sesiTertunda: [],
        didukung: !!(navigator.mediaDevices?.getUserMedia && window.MediaRecorder && window.indexedDB),

        // Internal (tidak reaktif)
        _stream: null,
        _recorder: null,
        _pengirim: null,
        _uploadId: null,
        _bagian: 0,
        _mulai: 0,
        _jedaTotal: 0,
        _jedaMulai: 0,
        _token: null,
        _audioCtx: null,
        _analyser: null,
        _ws: null,
        _frames: null,
        _wakeLock: null,
        _simpanBerjalan: [],
        _timer: null,
        _kirimBerkala: null,
        _raf: null,
        _lepasPenjaga: null,
        _liveTimer: null,
        _livePercobaan: 0,
        _liveOffsetMs: 0,
        _liveBerhenti: true,
        _liveTetapGagal: false,

        async init() {
            this._onOnline = () => {
                this.offline = false;
                this._pengirim?.kirim();
                if (this._liveTimer) {
                    clearTimeout(this._liveTimer);
                    this._liveTimer = null;
                    this._bukaLive();
                }
            };
            this._onOffline = () => {
                this.offline = true;
            };
            this._onBeforeUnload = (event) => {
                if (this._pesanTinggalkan()) {
                    event.preventDefault();
                    event.returnValue = '';
                }
            };
            this._onVisible = () => {
                if (document.visibilityState === 'visible' && this._sedangMerekam()) {
                    this._kunciLayar();
                }
            };
            window.addEventListener('online', this._onOnline);
            window.addEventListener('offline', this._onOffline);
            window.addEventListener('beforeunload', this._onBeforeUnload);
            document.addEventListener('visibilitychange', this._onVisible);
            // wire:navigate tidak memicu beforeunload; tanpa penjaga ini perekaman berhenti diam-diam.
            this._lepasPenjaga = pasangPenjagaNavigasi(() => this._pesanTinggalkan());

            // Rekam Sekarang: halaman dibuka dengan ?rekam=1, pemberitahuan perekaman langsung tampil.
            const url = new URL(window.location.href);
            if (url.searchParams.get('rekam') === '1') {
                url.searchParams.delete('rekam');
                window.history.replaceState(window.history.state, '', url);
                this.mulai();
                this.$nextTick(() => this.$root.scrollIntoView({ block: 'center' }));
            }

            if (this.didukung) {
                try {
                    this.sesiTertunda = await sesiRekaman.tertunda(this.$root.dataset.meetingId);
                } catch {
                    this.sesiTertunda = [];
                }
            }
        },

        destroy() {
            this._lepasPenjaga?.();
            window.removeEventListener('online', this._onOnline);
            window.removeEventListener('offline', this._onOffline);
            window.removeEventListener('beforeunload', this._onBeforeUnload);
            document.removeEventListener('visibilitychange', this._onVisible);
            this._bersihkan();
        },

        _sedangMerekam() {
            return this.keadaan === 'merekam' || this.keadaan === 'jeda';
        },

        /** Teks konfirmasi saat meninggalkan halaman, atau null bila tidak ada yang perlu dijaga. */
        _pesanTinggalkan() {
            if (this._sedangMerekam()) {
                return PESAN_TINGGALKAN_REKAM;
            }

            return this.keadaan === 'menyelesaikan' ? PESAN_TINGGALKAN_KIRIM : null;
        },

        /** Aksi Livewire; penolakan (mis. jaringan putus) diubah menjadi UploadError. */
        async _panggilWeb(aksi) {
            try {
                return await aksi();
            } catch (error) {
                throw galatPanggilanWeb(error);
            }
        },

        // ---------- token ----------

        _tokens() {
            return {
                get: async () => {
                    if (!this._token || this._token.expires_at - Date.now() / 1000 < TOKEN_MARGIN_SECONDS) {
                        await this._tokens().refresh();
                    }
                    return this._token;
                },
                refresh: async () => {
                    const result = await this._panggilWeb(() => this.$wire.tokenUnggah());
                    if (result?.error) {
                        throw new UploadError('konfigurasi', result.error);
                    }
                    this._token = result;
                },
            };
        },

        _buatPengirim(uploadId) {
            const tokens = this._tokens();
            return new PengirimBagian({
                antrean: antreanIndexedDb,
                uploadId,
                put: (id, partNo, blob) => putPart({ uploadId: id, partNo, body: blob, tokens }),
                onStatus: ({ terkirim, tertunda, galat }) => {
                    this.terkirim = terkirim;
                    this.tertunda = tertunda;
                    this.info = galat ? 'Koneksi ke layanan AI terputus. Rekaman tetap disimpan di perangkat dan dikirim otomatis saat koneksi pulih.' : '';
                },
            });
        },

        // ---------- alur perekaman ----------

        mulai() {
            this.galat = '';
            if (!this.didukung) {
                this.galat = 'Peramban ini tidak mendukung perekaman. Gunakan Chrome, Edge, atau Firefox versi terbaru.';
                return;
            }
            this.keadaan = 'izin';
        },

        batalIzin() {
            this.keadaan = 'siap';
        },

        async setuju() {
            this.galat = '';
            const mime = pilihMime((m) => window.MediaRecorder.isTypeSupported(m));
            if (!mime) {
                this.galat = 'Peramban ini tidak dapat merekam audio dalam format yang didukung.';
                this.keadaan = 'siap';
                return;
            }

            try {
                // KNF-10: persetujuan pemberitahuan perekaman dicatat sebelum mikrofon dibuka.
                await this.$wire.setujuiPerekaman();
                this._stream = await navigator.mediaDevices.getUserMedia({
                    audio: { echoCancellation: true, noiseSuppression: true, channelCount: 1 },
                });
            } catch (error) {
                this.galat = error?.name === 'NotAllowedError'
                    ? 'Izin mikrofon ditolak. Izinkan mikrofon di pengaturan peramban lalu coba lagi.'
                    : 'Mikrofon tidak dapat dibuka.';
                this.keadaan = 'siap';
                this._bersihkan();
                return;
            }

            const meetingId = this.$root.dataset.meetingId;
            const filename = namaBerkas(new Date(), mime);
            try {
                const created = await createUpload({ meetingId, filename, mime, tokens: this._tokens() });
                this._uploadId = created.upload_id;
                const result = await this._panggilWeb(() => this.$wire.daftarkan(this._uploadId, filename, mime, null, 'live'));
                if (result?.error) {
                    throw new UploadError('web', result.error);
                }
                await sesiRekaman.simpan({ uploadId: this._uploadId, meetingId, filename, mime, bagianTerakhir: 0, dimulai: Date.now() });
            } catch (error) {
                this.galat = messageFor(error);
                this.keadaan = 'siap';
                this._bersihkan();
                return;
            }

            this._pengirim = this._buatPengirim(this._uploadId);
            this._bagian = 0;
            this.terkirim = 0;
            this.tertunda = 0;
            this.finals = [];
            this.partial = '';

            this._recorder = new MediaRecorder(this._stream, { mimeType: mime });
            this._simpanBerjalan = [];
            this._recorder.ondataavailable = (event) => {
                // Hentikan menunggu semua potongan tersimpan dulu sebelum `complete` (potongan terakhir
                // keluar bersamaan dengan stop, penyimpanannya ke IndexedDB asinkron).
                this._simpanBerjalan.push(this._potongan(event.data));
            };
            this._recorder.start(POTONGAN_MS);

            this._mulai = Date.now();
            this._jedaTotal = 0;
            this.keadaan = 'merekam';
            this._timer = setInterval(() => {
                this._detak();
                if (this.tertunda > 0 && !this.offline) {
                    this._pengirim?.kirim();
                }
            }, 1000);
            this._kirimBerkala = setInterval(() => this._pengirim?.kirim(), COBA_KIRIM_MS);
            this._kunciLayar();
            this._mulaiAudio();
        },

        async _potongan(blob) {
            if (!blob || blob.size === 0 || !this._pengirim) {
                return;
            }
            const partNo = ++this._bagian;
            try {
                await sesiRekaman.simpan({ ...(await this._sesi()), bagianTerakhir: partNo });
                this.tertunda++;
                // Simpan ke antrean ditunggu; pengiriman boleh berjalan di belakang.
                await this._pengirim.antrean.simpan({ uploadId: this._uploadId, partNo, blob });
                this._pengirim.kirim();
            } catch {
                this.info = 'Potongan rekaman gagal disimpan di perangkat. Periksa ruang penyimpanan peramban.';
            }
        },

        async _sesi() {
            const semua = await sesiRekaman.tertunda(this.$root.dataset.meetingId);
            return semua.find((s) => s.uploadId === this._uploadId) ?? { uploadId: this._uploadId, meetingId: this.$root.dataset.meetingId };
        },

        jeda() {
            if (this.keadaan !== 'merekam') {
                return;
            }
            this._recorder.pause();
            this._jedaMulai = Date.now();
            this.keadaan = 'jeda';
        },

        lanjut() {
            if (this.keadaan !== 'jeda') {
                return;
            }
            this._recorder.resume();
            this._jedaTotal += Date.now() - this._jedaMulai;
            this.keadaan = 'merekam';
        },

        async hentikan() {
            if (!this._sedangMerekam()) {
                return;
            }
            if (!(await konfirmasi('Hentikan perekaman? Rekaman akan dikirim lengkap ke layanan AI.', { bahaya: false }))) {
                return;
            }

            this.keadaan = 'menyelesaikan';
            this.info = 'Menyelesaikan rekaman…';
            await new Promise((resolve) => {
                this._recorder.onstop = resolve;
                this._recorder.stop();
            });
            this._hentikanAudio();
            clearInterval(this._timer);
            clearInterval(this._kirimBerkala);
            await Promise.allSettled(this._simpanBerjalan);

            await this._selesaikan(this._uploadId, this._pengirim, this._bagian);
        },

        /**
         * Kirim sisa antrean, complete, lalu web memeriksa status ke layanan AI. Gangguan sementara
         * (jaringan putus, token tidak bisa diperbarui, layanan sibuk) ditunggu lalu dicoba lagi;
         * ketiga langkah aman diulang. Hanya galat permanen yang menghentikan proses.
         */
        async _selesaikan(uploadId, pengirim, totalBagian) {
            const menunggu = { saatMenunggu: () => { this.info = PESAN_MENUNGGU; } };
            try {
                await ulangiSelamaSementara(async () => {
                    const tertunda = await pengirim.kirim();
                    if (tertunda > 0) {
                        throw pengirim.galat ?? new UploadError('jaringan');
                    }
                }, menunggu);
                if (totalBagian < 1) {
                    throw new UploadError('kosong', 'Rekaman kosong; tidak ada audio yang terekam.');
                }
                this.info = 'Memeriksa rekaman…';
                await ulangiSelamaSementara(() => completeUpload({ uploadId, totalParts: totalBagian, tokens: this._tokens() }), menunggu);
                this.info = 'Memeriksa rekaman…';
                const result = await ulangiSelamaSementara(() => this._panggilWeb(() => this.$wire.selesai(uploadId)), menunggu);
                if (result?.error) {
                    throw new UploadError('web', result.error);
                }
                await sesiRekaman.hapus(uploadId);
                this.sesiTertunda = this.sesiTertunda.filter((s) => s.uploadId !== uploadId);
                this.info = 'Rekaman tersimpan dan siap diproses.';
                this.keadaan = 'siap';
                this._bersihkan();
                this.$wire.$refresh();
            } catch (error) {
                this.galat = messageFor(error);
                this.info = '';
                this.keadaan = 'siap';
                this._bersihkan();
                try {
                    this.sesiTertunda = await sesiRekaman.tertunda(this.$root.dataset.meetingId);
                } catch {
                    // abaikan
                }
            }
        },

        /** Halaman dimuat ulang saat merekam: kirim bagian yang tersimpan lalu selesaikan unggahan. */
        async lanjutkanSesi(sesi) {
            if (this.keadaan !== 'siap') {
                return;
            }
            this.galat = '';
            this.keadaan = 'menyelesaikan';
            this.info = 'Mengirim rekaman yang tersimpan di perangkat…';
            const pengirim = this._buatPengirim(sesi.uploadId);
            await this._selesaikan(sesi.uploadId, pengirim, sesi.bagianTerakhir);
        },

        // ---------- audio: level suara dan transkrip live ----------

        async _mulaiAudio() {
            try {
                const { ctx, source } = this._bukaKonteksAudio();
                this._audioCtx = ctx;
                this._analyser = ctx.createAnalyser();
                this._analyser.fftSize = 2048;
                source.connect(this._analyser);
                const data = new Float32Array(this._analyser.fftSize);
                const tick = () => {
                    this._analyser.getFloatTimeDomainData(data);
                    this.levelSuara = this.keadaan === 'merekam' ? level(data) : 0;
                    this._raf = requestAnimationFrame(tick);
                };
                tick();

                await this._mulaiLive(source);
            } catch {
                this.liveStatus = 'gagal';
            }
        },

        /**
         * AudioContext 16 kHz agar tidak perlu menurunkan sampel. Firefox menolak menyambungkan
         * mikrofon ke konteks dengan laju sampel berbeda, jadi bila ditolak dipakai laju bawaan
         * dan sampel diturunkan di JS (`downsample`).
         */
        _bukaKonteksAudio() {
            try {
                const ctx = new AudioContext({ sampleRate: LIVE_SAMPLE_RATE });
                try {
                    return { ctx, source: ctx.createMediaStreamSource(this._stream) };
                } catch {
                    ctx.close().catch(() => {});
                }
            } catch {
                // Laju sampel 16 kHz tidak didukung konstruktor.
            }
            const ctx = new AudioContext();

            return { ctx, source: ctx.createMediaStreamSource(this._stream) };
        },

        async _mulaiLive(source) {
            this.liveStatus = 'menyambung';
            this.liveUlang = false;
            this._liveBerhenti = false;
            this._liveTetapGagal = false;
            this._livePercobaan = 0;

            await this._audioCtx.audioWorklet.addModule(new URL('./pcm-worklet.js', import.meta.url));
            const node = new AudioWorkletNode(this._audioCtx, 'penerus-pcm');
            const rate = this._audioCtx.sampleRate;
            this._frames = new FrameBuffer();
            node.port.onmessage = (event) => {
                if (this.keadaan !== 'merekam' || this._ws?.readyState !== WebSocket.OPEN) {
                    return;
                }
                for (const frame of this._frames.push(downsample(event.data, rate))) {
                    this._ws.send(frame);
                }
            };
            source.connect(node);

            await this._bukaLive();
        },

        /**
         * Membuka (atau membuka ulang) WebSocket live dengan token baru; token live hanya diperiksa
         * saat koneksi dibuka (B6.3). `start_ms` dihitung dari awal koneksi, jadi cap waktu di layar
         * digeser sebesar durasi rekaman saat koneksi siap.
         */
        async _bukaLive() {
            this._liveTimer = null;
            if (this._liveBerhenti || !this._sedangMerekam()) {
                return;
            }
            this.liveStatus = 'menyambung';

            let result;
            try {
                result = await this._panggilWeb(() => this.$wire.tokenLive());
            } catch {
                this._jadwalkanLive();
                return;
            }
            if (result?.error) {
                // Layanan AI belum dikonfigurasi: tidak akan pulih dengan menyambung ulang.
                this.liveStatus = 'gagal';
                return;
            }
            if (this._liveBerhenti || !this._sedangMerekam()) {
                return;
            }

            const ws = new WebSocket(liveUrl(result.ai_url, result.token));
            ws.binaryType = 'arraybuffer';
            this._ws = ws;
            ws.onmessage = (event) => {
                let msg;
                try {
                    msg = JSON.parse(event.data);
                } catch {
                    return;
                }
                if (msg.type === 'ready') {
                    this.liveStatus = 'aktif';
                    this.liveUlang = false;
                    this._livePercobaan = 0;
                    this._liveOffsetMs = this._durasiMs();
                    this._frames = new FrameBuffer();
                } else if (msg.type === 'partial') {
                    this.partial = msg.text;
                } else if (msg.type === 'final') {
                    this.partial = '';
                    if (msg.text.trim()) {
                        this.finals.push({ text: msg.text, start: formatDurasi(this._liveOffsetMs + msg.start_ms) });
                        if (this.finals.length > FINAL_MAKS) {
                            this.finals.shift();
                        }
                        this.$nextTick(() => {
                            const box = this.$refs.transkrip;
                            if (box) {
                                box.scrollTop = box.scrollHeight;
                            }
                        });
                    }
                } else if (msg.type === 'error' && GALAT_LIVE_TETAP.has(msg.code)) {
                    this._liveTetapGagal = true;
                }
            };
            // `error` selalu diikuti `close`; keputusan menyambung ulang diambil di sini.
            ws.onclose = (event) => {
                if (this._ws === ws) {
                    this._ws = null;
                }
                if (this._liveBerhenti || !this._sedangMerekam()) {
                    return;
                }
                if (this._liveTetapGagal || event.code === TUTUP_POLICY) {
                    this.liveStatus = 'gagal';
                    return;
                }
                this._jadwalkanLive();
            };
        },

        _jadwalkanLive() {
            if (this._liveBerhenti || !this._sedangMerekam() || this._liveTimer) {
                return;
            }
            this.liveStatus = 'menyambung';
            this.liveUlang = true;
            this.partial = '';
            this._liveTimer = setTimeout(() => this._bukaLive(), jedaSambungUlang(this._livePercobaan++));
        },

        _hentikanAudio() {
            this._liveBerhenti = true;
            clearTimeout(this._liveTimer);
            this._liveTimer = null;
            if (this._ws?.readyState === WebSocket.OPEN) {
                try {
                    this._ws.send(JSON.stringify({ type: 'stop' }));
                } catch {
                    // abaikan
                }
            }
            this._ws?.close();
            this._ws = null;
            if (this._raf) {
                cancelAnimationFrame(this._raf);
            }
            this._audioCtx?.close().catch(() => {});
            this._audioCtx = null;
            this.levelSuara = 0;
            if (this.liveStatus !== 'gagal') {
                this.liveStatus = 'mati';
            }
        },

        // ---------- lain-lain ----------

        /** Lama rekaman tanpa jeda (ms). */
        _durasiMs() {
            const jeda = this.keadaan === 'jeda' ? Date.now() - this._jedaMulai : 0;
            return Date.now() - this._mulai - this._jedaTotal - jeda;
        },

        _detak() {
            this.durasi = formatDurasi(this._durasiMs());
        },

        async _kunciLayar() {
            try {
                this._wakeLock = await navigator.wakeLock?.request('screen');
            } catch {
                this._wakeLock = null;
            }
        },

        _bersihkan() {
            clearInterval(this._timer);
            clearInterval(this._kirimBerkala);
            this._hentikanAudio();
            // Komponen dibuang saat merekam (pengguna setuju pindah halaman): hentikan perekam dulu
            // agar potongan terakhir dikeluarkan dan tersimpan ke IndexedDB.
            if (this._recorder && this._recorder.state !== 'inactive') {
                try {
                    this._recorder.stop();
                } catch {
                    // abaikan
                }
            }
            this._stream?.getTracks().forEach((t) => t.stop());
            this._stream = null;
            this._recorder = null;
            this._wakeLock?.release().catch(() => {});
            this._wakeLock = null;
        },
    }));
});
