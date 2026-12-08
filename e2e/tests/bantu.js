// Pembantu E2E: login dan pembacaan kode verifikasi dari PDF terbit.
const zlib = require('node:zlib');

async function masuk(page, email, sandi = 'password') {
    await page.goto('/login');
    await page.fill('input[name=email]', email);
    await page.fill('input[name=password]', sandi);
    await page.click('[data-test=login-button]');
    await page.waitForURL('**/dashboard');
}

/**
 * Teks halaman PDF DomPDF: stream FlateDecode berisi string polos `(...)` pada operator TJ
 * (font inti Times). Cukup untuk mencari kode verifikasi di kaki halaman.
 */
function teksPdf(buffer) {
    const biner = buffer.toString('latin1');
    const potongan = [];
    const reStream = /stream\r?\n([\s\S]*?)endstream/g;
    for (let m; (m = reStream.exec(biner)); ) {
        let isi;
        try {
            isi = zlib.inflateSync(Buffer.from(m[1], 'latin1')).toString('latin1');
        } catch {
            continue;
        }
        for (const s of isi.matchAll(/\(((?:\\.|[^\\)])*)\)/g)) {
            potongan.push(s[1].replace(/\\([()\\])/g, '$1'));
        }
    }
    return potongan.join(' ');
}

/** Kode verifikasi 10 karakter (VerificationCode, KF-16) dari kaki halaman PDF. */
function kodeVerifikasi(buffer) {
    const m = teksPdf(buffer).match(/kode\s+([A-Z0-9]{10})\b/) || teksPdf(buffer).match(/\/v\/([A-Z0-9]{10})\b/);
    return m ? m[1] : null;
}

module.exports = { masuk, teksPdf, kodeVerifikasi };
