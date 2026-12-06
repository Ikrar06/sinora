// Unggah bertahap peramban → layanan AI (kontrak 2.x, ROLE_A_WEB.md A6.1).
// Tanpa Alpine atau Livewire: token dan pencatatan ke web diberikan pemanggil.

/** Jeda ulang saat jaringan putus atau layanan AI sibuk (408, 429, 5xx). */
const RETRY_DELAYS_MS = [1000, 2000, 4000];

/** Paling banyak token diperbarui berturut-turut untuk satu permintaan. */
const MAX_TOKEN_REFRESH = 3;

const MIME_BY_EXTENSION = {
    mp3: 'audio/mpeg',
    m4a: 'audio/mp4',
    wav: 'audio/wav',
    ogg: 'audio/ogg',
    webm: 'audio/webm',
    mp4: 'video/mp4',
};

const MIME_PATTERN = /^(audio|video)\/[A-Za-z0-9.+-]+(;.*)?$/;

const MESSAGES = {
    format: 'Format berkas tidak didukung. Pilih MP3, M4A, WAV, OGG, WEBM, atau MP4.',
    kosong: 'Berkas kosong.',
    jaringan: 'Koneksi ke layanan AI terputus. Periksa jaringan lalu unggah lagi.',
    token_invalid: 'Token unggah ditolak layanan AI. Hubungi admin.',
    token_scope: 'Token unggah ditolak layanan AI. Hubungi admin.',
    forbidden_meeting: 'Layanan AI menolak unggahan untuk rapat ini.',
    payload_too_large: 'Berkas terlalu besar.',
    part_too_large: 'Bagian berkas terlalu besar.',
    size_mismatch: 'Ukuran berkas yang diterima layanan AI tidak sesuai. Unggah lagi.',
    audio_decode_failed: 'Berkas tidak dapat dibaca sebagai audio.',
    audio_too_long: 'Durasi rekaman lebih dari 4 jam.',
    upload_deleted: 'Unggahan sudah dihapus di layanan AI. Unggah lagi.',
    sesi_habis: 'Sesi login berakhir. Muat ulang halaman lalu masuk lagi.',
};

export class UploadError extends Error {
    /**
     * @param {string} code
     * @param {string} [message]
     * @param {number|null} [status] status HTTP bila galat berasal dari respons
     */
    constructor(code, message, status = null) {
        super(message || MESSAGES[code] || `Unggahan gagal (${code}).`);
        this.code = code;
        this.status = status;
    }
}

/**
 * Galat yang layak ditunggu lalu dicoba lagi: jaringan putus, atau layanan sibuk/sedang
 * dimulai ulang (408, 429, 5xx). Galat lain (token ditolak, unggahan dihapus) permanen.
 */
export function adalahSementara(error) {
    if (!(error instanceof UploadError)) {
        return false;
    }
    if (error.code === 'jaringan') {
        return true;
    }

    return error.status === 408 || error.status === 429 || (error.status !== null && error.status >= 500);
}

/**
 * Aksi Livewire (`$wire.x()`) yang gagal ditolak dengan `{ status }`, bukan Error:
 * status null berarti permintaan tidak sampai (jaringan putus). Diubah menjadi UploadError
 * agar bisa dibedakan antara gangguan sementara dan galat permanen.
 */
export function galatPanggilanWeb(rejection) {
    if (rejection instanceof UploadError) {
        return rejection;
    }
    const status = typeof rejection?.status === 'number' ? rejection.status : null;
    if (status === null || status === 0) {
        return new UploadError('jaringan', 'Koneksi ke server SINORA terputus.');
    }
    if (status === 419 || status === 401) {
        return new UploadError('sesi_habis', undefined, status);
    }

    return new UploadError(`web_${status}`, 'Server SINORA sedang bermasalah. Coba lagi sebentar lagi.', status);
}

/** Pesan Indonesia untuk kode galat; pesan dari layanan AI hanya cadangan. */
export function messageFor(error) {
    if (error instanceof UploadError && MESSAGES[error.code]) {
        return MESSAGES[error.code];
    }

    return error?.message || 'Unggahan gagal.';
}

/**
 * @returns {{ mime: string } | { error: string }}
 */
export function checkFile(file) {
    const extension = (file.name.split('.').pop() || '').toLowerCase();
    if (!(extension in MIME_BY_EXTENSION)) {
        return { error: MESSAGES.format };
    }
    if (file.size < 1) {
        return { error: MESSAGES.kosong };
    }

    return { mime: MIME_PATTERN.test(file.type) ? file.type : MIME_BY_EXTENSION[extension] };
}

/**
 * Mengunggah satu berkas: create → catat ke web → PUT per bagian → complete.
 *
 * @param {object} options
 * @param {File} options.file
 * @param {string} options.meetingId
 * @param {string} options.mime
 * @param {{ get(): Promise<{token: string, ai_url: string}>, refresh(): Promise<void> }} options.tokens
 * @param {(uploadId: string, filename: string, mime: string, size: number) => Promise<void>} options.register
 * @param {(sent: number, total: number) => void} [options.onProgress]
 * @returns {Promise<string>} upload_id berstatus ready
 */
export async function uploadFile({ file, meetingId, mime, tokens, register, onProgress = () => {}, fetchImpl = fetch, sleep = wait }) {
    const call = (method, path, options) => request({ method, path, ...options, tokens, fetchImpl, sleep });

    const created = await call('POST', '/v1/uploads', {
        json: { meeting_id: meetingId, filename: file.name, mime, size_bytes: file.size },
    });
    const uploadId = created.upload_id;
    const partSize = created.part_size_bytes;
    if (typeof uploadId !== 'string' || !Number.isInteger(partSize) || partSize < 1) {
        throw new UploadError('respons', 'Layanan AI mengirim respons yang tidak dikenal.');
    }

    await register(uploadId, file.name, mime, file.size);

    const path = `/v1/uploads/${encodeURIComponent(uploadId)}`;
    const totalParts = Math.ceil(file.size / partSize);
    onProgress(0, file.size);

    for (let part = 1; part <= totalParts; part++) {
        const end = Math.min(part * partSize, file.size);
        await call('PUT', `${path}/parts/${part}`, { body: file.slice((part - 1) * partSize, end) });
        onProgress(end, file.size);
    }

    const status = await call('POST', `${path}/complete`, { json: { total_parts: totalParts } });
    if (status.status !== 'ready') {
        throw new UploadError(status.error?.code || 'tidak_siap', status.error?.message || 'Rekaman belum siap di layanan AI.');
    }

    return uploadId;
}

/**
 * Unggahan tanpa ukuran di muka (perekaman langsung, A6.2): `size_bytes: null`.
 * @returns {Promise<{upload_id: string, part_size_bytes: number}>}
 */
export async function createUpload({ meetingId, filename, mime, tokens, fetchImpl = fetch, sleep = wait }) {
    const created = await request({
        method: 'POST',
        path: '/v1/uploads',
        json: { meeting_id: meetingId, filename, mime, size_bytes: null },
        tokens,
        fetchImpl,
        sleep,
    });
    if (typeof created?.upload_id !== 'string') {
        throw new UploadError('respons', 'Layanan AI mengirim respons yang tidak dikenal.');
    }

    return created;
}

/** PUT satu bagian (idempoten sampai complete). */
export function putPart({ uploadId, partNo, body, tokens, fetchImpl = fetch, sleep = wait }) {
    return request({ method: 'PUT', path: `/v1/uploads/${encodeURIComponent(uploadId)}/parts/${partNo}`, body, tokens, fetchImpl, sleep });
}

/** Menyelesaikan unggahan; galat bila status akhir bukan `ready`. */
export async function completeUpload({ uploadId, totalParts, tokens, fetchImpl = fetch, sleep = wait }) {
    const status = await request({
        method: 'POST',
        path: `/v1/uploads/${encodeURIComponent(uploadId)}/complete`,
        json: { total_parts: totalParts },
        tokens,
        fetchImpl,
        sleep,
    });
    if (status?.status !== 'ready') {
        throw new UploadError(status?.error?.code || 'tidak_siap', status?.error?.message || 'Rekaman belum siap di layanan AI.');
    }

    return status;
}

/**
 * Satu permintaan ke layanan AI. PUT bagian idempoten sebelum complete, jadi
 * permintaan yang sama boleh diulang setelah token diperbarui atau jaringan putus.
 */
async function request({ method, path, json, body, tokens, fetchImpl, sleep }) {
    let retries = 0;
    let refreshes = 0;

    for (;;) {
        const { token, ai_url: aiUrl } = await tokens.get();
        const headers = { Authorization: `Bearer ${token}`, Accept: 'application/json' };
        if (json !== undefined) {
            headers['Content-Type'] = 'application/json';
        } else if (body !== undefined) {
            headers['Content-Type'] = 'application/octet-stream';
        }

        let response;
        try {
            response = await fetchImpl(aiUrl + path, {
                method,
                headers,
                body: json !== undefined ? JSON.stringify(json) : body,
            });
        } catch {
            if (retries < RETRY_DELAYS_MS.length) {
                await sleep(RETRY_DELAYS_MS[retries++]);
                continue;
            }
            throw new UploadError('jaringan');
        }

        if (response.ok) {
            return response.status === 204 ? null : response.json();
        }

        const data = await response.json().catch(() => null);
        const code = data?.error?.code || `http_${response.status}`;

        if (response.status === 401 && code === 'token_expired' && refreshes < MAX_TOKEN_REFRESH) {
            refreshes++;
            await tokens.refresh();
            continue;
        }
        if ((response.status === 408 || response.status === 429 || response.status >= 500) && retries < RETRY_DELAYS_MS.length) {
            await sleep(RETRY_DELAYS_MS[retries++]);
            continue;
        }

        throw new UploadError(code, data?.error?.message, response.status);
    }
}

function wait(ms) {
    return new Promise((resolve) => setTimeout(resolve, ms));
}
