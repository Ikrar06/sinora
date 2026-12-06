// Fungsi murni untuk perekaman dan transkrip live (KF-04, KF-05, B6.3).
// Layanan AI menerima frame biner PCM 16-bit little-endian, 16 kHz, mono, 250 ms (8000 byte).

export const LIVE_SAMPLE_RATE = 16000;
export const FRAME_SAMPLES = 4000; // 250 ms pada 16 kHz

/**
 * Turunkan sample rate dengan rata-rata per jendela (cukup untuk pratinjau ucapan).
 * @param {Float32Array} input
 * @param {number} fromRate
 * @param {number} [toRate]
 * @returns {Float32Array}
 */
export function downsample(input, fromRate, toRate = LIVE_SAMPLE_RATE) {
    if (fromRate === toRate) {
        return input;
    }
    if (fromRate < toRate) {
        throw new Error(`Sample rate ${fromRate} lebih rendah dari ${toRate}.`);
    }
    const ratio = fromRate / toRate;
    const length = Math.floor(input.length / ratio);
    const output = new Float32Array(length);
    for (let i = 0; i < length; i++) {
        const start = Math.floor(i * ratio);
        const end = Math.min(input.length, Math.floor((i + 1) * ratio));
        let sum = 0;
        for (let j = start; j < end; j++) {
            sum += input[j];
        }
        output[i] = end > start ? sum / (end - start) : 0;
    }

    return output;
}

/**
 * Float [-1, 1] → PCM16 little-endian (ArrayBuffer), dengan pemotongan nilai di luar rentang.
 * @param {Float32Array} samples
 * @returns {ArrayBuffer}
 */
export function toPcm16(samples) {
    const buffer = new ArrayBuffer(samples.length * 2);
    const view = new DataView(buffer);
    for (let i = 0; i < samples.length; i++) {
        const s = Math.max(-1, Math.min(1, samples[i]));
        view.setInt16(i * 2, s < 0 ? s * 0x8000 : s * 0x7fff, true);
    }

    return buffer;
}

/** Mengumpulkan sampel 16 kHz menjadi frame PCM16 tepat 250 ms. */
export class FrameBuffer {
    constructor(frameSamples = FRAME_SAMPLES) {
        this.frameSamples = frameSamples;
        this.pending = new Float32Array(0);
    }

    /**
     * @param {Float32Array} samples sampel 16 kHz
     * @returns {ArrayBuffer[]} frame lengkap yang siap dikirim
     */
    push(samples) {
        const merged = new Float32Array(this.pending.length + samples.length);
        merged.set(this.pending);
        merged.set(samples, this.pending.length);

        const frames = [];
        let offset = 0;
        while (merged.length - offset >= this.frameSamples) {
            frames.push(toPcm16(merged.subarray(offset, offset + this.frameSamples)));
            offset += this.frameSamples;
        }
        this.pending = merged.slice(offset);

        return frames;
    }

    reset() {
        this.pending = new Float32Array(0);
    }
}

/** Level suara 0..1 dari sampel waktu (RMS, diskalakan agar ucapan normal terlihat). */
export function level(samples) {
    if (samples.length === 0) {
        return 0;
    }
    let sum = 0;
    for (let i = 0; i < samples.length; i++) {
        sum += samples[i] * samples[i];
    }

    return Math.min(1, Math.sqrt(sum / samples.length) * 4);
}

/** "04:07" atau "1:02:03". */
export function formatDurasi(ms) {
    const total = Math.max(0, Math.floor(ms / 1000));
    const h = Math.floor(total / 3600);
    const m = Math.floor((total % 3600) / 60);
    const s = total % 60;
    const two = (n) => String(n).padStart(2, '0');

    return h > 0 ? `${h}:${two(m)}:${two(s)}` : `${two(m)}:${two(s)}`;
}

/** URL WebSocket transkrip live dari URL publik layanan AI (https → wss, http → ws). */
export function liveUrl(aiUrl, token) {
    const url = new URL('/v1/live', aiUrl.replace(/\/+$/, '') + '/');
    url.protocol = url.protocol === 'https:' ? 'wss:' : 'ws:';
    url.searchParams.set('token', token);

    return url.toString();
}

/** Jeda sebelum menyambung ulang transkrip live ke-n (mulai 0): 1, 2, 5, 10, 20, lalu 30 detik. */
export function jedaSambungUlang(percobaan) {
    const jeda = [1000, 2000, 5000, 10000, 20000];

    return jeda[Math.max(0, percobaan)] ?? 30000;
}

/** MIME perekaman pertama yang didukung peramban (opus diutamakan, A6.2). */
export function pilihMime(isSupported) {
    const kandidat = ['audio/webm;codecs=opus', 'audio/webm', 'audio/ogg;codecs=opus', 'audio/mp4'];

    return kandidat.find((m) => isSupported(m)) ?? null;
}

/** Nama berkas rekaman: rekaman-2026-12-04-1305.webm. */
export function namaBerkas(date, mime) {
    const two = (n) => String(n).padStart(2, '0');
    const ext = mime.startsWith('audio/ogg') ? 'ogg' : mime.startsWith('audio/mp4') ? 'm4a' : 'webm';

    return `rekaman-${date.getFullYear()}-${two(date.getMonth() + 1)}-${two(date.getDate())}-${two(date.getHours())}${two(date.getMinutes())}.${ext}`;
}
