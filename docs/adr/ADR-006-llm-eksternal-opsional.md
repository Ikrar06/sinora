# ADR-006: LLM eksternal opsional untuk instalasi di luar Brida

- **Status:** Diterima
- **Tanggal:** 16 Desember 2026
- **Pengambil keputusan:** Ikrar (atas nama A, B, C)
- **Kebutuhan terkait:** KNF-01, KNF-27, aturan wajib 6 dan 7 (`CLAUDE.md`)

## Konteks

SINORA dirancang sepenuhnya lokal (KNF-01, ADR-002). Rekaman dan isi rapat Brida tidak boleh keluar dari perangkat tim atau mitra, dan mitra sudah diberi tahu bahwa tidak ada layanan AI pihak ketiga (rapat mitra 2). Aturan wajib 6 melarang layanan AI eksternal seperti OpenAI dan Gemini di kode aplikasi.

SINORA juga bisa dipakai untuk keperluan lain selain Brida, misalnya instansi atau kegiatan yang tidak punya GPU, atau rapat yang isinya tidak rahasia. Di kasus seperti itu, LLM berbasis API membuat layanan tetap jalan tanpa GPU 12 GB untuk tahap LLM, yang memakan sekitar 65% waktu proses rapat 60 menit.

## Pilihan yang dipertimbangkan

1. **Tetap lokal sepenuhnya.** Paling aman, tetapi instalasi di luar Brida tanpa GPU tidak bisa memakai tahap LLM.
2. **Penyedia eksternal untuk semua tahap**, termasuk ASR berbasis audio. Audio rapat akan keluar perangkat, dan risiko kebocorannya terlalu besar.
3. **Hanya LLM yang boleh eksternal, mati secara bawaan, dan dijaga gerbang di tingkat instalasi.** Yang dikirim hanya teks transkrip ke tahap `extract`, `compose`, dan pemeriksa konsistensi.

## Keputusan

Pilihan 3, dengan Gemini API sebagai penyedia pertama.

- `llm.provider: ollama | gemini` di konfigurasi pipeline. Bawaan `configs/default.yaml` tetap `ollama`. Kandidat `configs/candidates/llm_gemini.yaml` menyalakan Gemini.
- **Gerbang instalasi** (`sinora_ai/llm/policy.py`): penyedia eksternal ditolak kecuali `ai.env` berisi `SINORA_AI_IZINKAN_LLM_EKSTERNAL=ya` **dan** `GEMINI_API_KEY`. Pemeriksaan berjalan di tiga titik: worker start (menolak start, kode keluar 4), `sinora-ai doctor` (pemeriksaan `llm_lokal`), dan pembuatan klien LLM. Konfigurasi yang salah tidak pernah sempat mengirim transkrip.
- **Instalasi Brida tidak pernah mengisi `SINORA_AI_IZINKAN_LLM_EKSTERNAL`.** Bawaan, semua kandidat selain `llm_gemini.yaml`, dan izin yang mati secara bawaan dijaga oleh `tests/unit/test_llm_policy.py`.
- Audio, normalisasi, diarisasi, ASR (batch dan live), dan embedding **selalu lokal**. Penyedia eksternal untuk komponen itu butuh ADR baru.
- Pemeriksa konsistensi memakai penyedia yang sama. Tag Ollama (`nama:tag`) sebagai pemeriksa Gemini ditolak saat konfigurasi dimuat, sehingga tidak ada campuran penyedia yang diam-diam.
- Jejak: `AiResult.models.llm` bernilai `gemini/<model>`, dan worker serta `doctor` menulis peringatan "transkrip dikirim ke layanan di luar perangkat".
- Klien memakai REST lewat `httpx` (tanpa SDK baru). Keluaran terstruktur memakai `responseJsonSchema`, kunci dikirim di header `x-goog-api-key` (tidak pernah di URL), dan keluaran salah skema diulang sekali, sama dengan Ollama.
- Kontrak tidak berubah.

## Konsekuensi

- Aturan wajib 6 (`CLAUDE.md`), `.claude/rules/ai.md`, CONTRIBUTING, README, dan panduan peran memuat pengecualian ini. Web tetap tidak pernah memanggil layanan AI eksternal.
- Mutu Gemini **belum diukur**. Sebelum dipakai, jalankan T8 dengan `sinora-ai stage extract|compose --config configs/candidates/llm_gemini.yaml` pada rekaman yang boleh dikirim keluar (misalnya rekaman publik DPR), bukan rapat Brida.
- Data yang dikirim tunduk pada ketentuan Google untuk Gemini API, termasuk kemungkinan dipakai untuk peningkatan layanan pada tier gratis. Pemilik instalasi di luar Brida yang menyalakan opsi ini bertanggung jawab atas izin pemilik data.
- Klaim "tanpa internet" (demo Expo, uji offline) hanya berlaku bila opsi ini mati.
