// Alur utama SINORA (ROLE_C_PLATFORM.md C9, UC-02 s.d. UC-10) terhadap AI mock:
// buat rapat → unggah audio fixture langsung ke AI → proses → editor (grounding, konfirmasi
// bagian bertanda, Salin Teks) → ajukan → tanda tangan notulis → PDF terbit → verifikasi QR
// dan pemeriksaan keaslian PDF.
const path = require('node:path');
const fs = require('node:fs');
const { test, expect } = require('@playwright/test');
const { masuk, kodeVerifikasi, setujui } = require('./bantu');

const AUDIO = path.resolve(__dirname, '../../contracts/fixtures/sample_meeting_30s.wav');

test('notulis membuat notula dari rekaman sampai PDF terverifikasi', async ({ page }, info) => {
    const judul = `Rapat Uji E2E ${Date.now()}`;
    // Cadangan untuk confirm() bawaan (halaman tanpa dialog SINORA); dialog SINORA lewat setujui().
    page.on('dialog', (d) => d.accept());

    await test.step('masuk sebagai notulis dan membuat rapat', async () => {
        await masuk(page, 'notulis@sinora.test');
        await page.goto('/meetings/create');
        await page.getByLabel('Nama Acara / Pembahasan Rapat').fill(judul);
        await page.getByLabel('Hari & Tanggal').fill('2026-12-08');
        await page.getByLabel('Waktu mulai').fill('09:00');
        await page.getByLabel('Tempat / Ruangan').fill('Ruang Rapat Brida');
        await page.getByLabel('Pimpinan Rapat').fill('Kepala Brida');
        await page.getByRole('button', { name: 'Simpan' }).click();
        await page.waitForURL(/\/meetings\/[0-9a-z]{26}$/i);
        await expect(page.getByRole('heading', { level: 1, name: judul })).toBeVisible();
    });
    const meetingId = page.url().split('/meetings/')[1];

    await test.step('unggah rekaman langsung ke layanan AI lalu proses', async () => {
        await page.setInputFiles('input[aria-label="Berkas rekaman"]', AUDIO);
        await page.getByRole('button', { name: 'Unggah rekaman' }).click();
        const proses = page.getByRole('button', { name: 'Proses menjadi draf notula' });
        await expect(proses).toBeVisible({ timeout: 60_000 });
        await proses.click();
        // Job dikirim lewat antrean (cron tiap menit), lalu callback/polling mengimpor hasil.
        await expect(page.getByRole('link', { name: 'Buka Editor Notula' })).toBeVisible({ timeout: 5 * 60_000 });
    });

    await test.step('editor: grounding, konfirmasi, dan Salin Teks', async () => {
        await page.getByRole('link', { name: 'Buka Editor Notula' }).click();
        await page.waitForURL(`**/meetings/${meetingId}/editor`);
        await page.locator('[id^="paragraf-"]').first().click();
        await expect(page.locator('.segmen-evidence').first()).toBeVisible();

        await expect(page.getByText(/bagian belum dikonfirmasi/)).toBeVisible();
        await page.getByRole('button', { name: 'Konfirmasi Semua' }).click();
        await setujui(page, /^Konfirmasi semua \d+ bagian bertanda\?/);
        await expect(page.getByText(/bagian belum dikonfirmasi/)).toHaveCount(0);

        await page.getByRole('button', { name: 'Salin Teks' }).click();
        await expect(page.getByText('Teks disalin')).toBeVisible();
        const teks = await page.evaluate(() => navigator.clipboard.readText());
        expect(teks).toMatch(/^1\. /);
        expect(teks).not.toContain('SPK_');
    });

    await test.step('ajukan dan tanda tangani sebagai notulis', async () => {
        await page.getByRole('button', { name: 'Ajukan Tanda Tangan' }).click();
        await setujui(page, /^Ajukan versi kerja ini/);
        await page.waitForURL(`**/meetings/${meetingId}/sign`);
        await page.getByRole('button', { name: 'Tanda tangani' }).click();
        const kanvas = page.locator('canvas[aria-label="Kanvas tanda tangan"]');
        const kotak = await kanvas.boundingBox();
        await page.mouse.move(kotak.x + 40, kotak.y + kotak.height / 2);
        await page.mouse.down();
        for (let i = 1; i <= 20; i++) {
            await page.mouse.move(kotak.x + 40 + i * 15, kotak.y + kotak.height / 2 + Math.sin(i / 2) * 30);
        }
        await page.mouse.up();
        await page.getByRole('button', { name: 'Simpan tanda tangan' }).click();
        await expect(page.getByText(/^Ditandatangani /)).toBeVisible();
    });

    let pdf;
    await test.step('PDF terbit lewat antrean dan dapat diunduh', async () => {
        const unduh = page.getByRole('link', { name: 'Unduh PDF' }).first();
        await expect(async () => {
            await page.reload();
            await expect(unduh).toBeVisible({ timeout: 2_000 });
        }).toPass({ timeout: 5 * 60_000, intervals: [10_000] });
        const respons = await page.request.get(await unduh.getAttribute('href'));
        expect(respons.status()).toBe(200);
        expect(respons.headers()['content-type']).toContain('application/pdf');
        pdf = await respons.body();
        expect(pdf.subarray(0, 4).toString()).toBe('%PDF');
    });

    await test.step('halaman verifikasi QR dan pemeriksaan keaslian PDF', async () => {
        const kode = kodeVerifikasi(pdf);
        expect(kode, 'kode verifikasi tercetak di kaki PDF').toMatch(/^[A-Z0-9]{10}$/);
        await page.goto(`/v/${kode}`);
        await expect(page.getByText('Dokumen terdaftar', { exact: true })).toBeVisible();
        await expect(page.getByText(judul)).toBeVisible();

        const berkas = info.outputPath('notula.pdf');
        fs.writeFileSync(berkas, pdf);
        await page.setInputFiles('input#pdf', berkas);
        await page.getByRole('button', { name: 'Periksa' }).click();
        await expect(page.getByRole('status')).toContainText('Asli dan belum diubah');
    });
});
