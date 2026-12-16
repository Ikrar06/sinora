# Berkontribusi ke SINORA

Terima kasih ingin membantu. Panduan ini berlaku untuk tim dan kontributor luar.

## Sebelum mulai

- Laporkan bug atau usulan lewat issue dengan templat yang tersedia. Untuk celah keamanan, ikuti [`SECURITY.md`](SECURITY.md), bukan issue publik.
- Pahami pembagian bagian repo di [`README.md`](README.md#struktur-repo). Kepemilikan setiap path ada di [`.github/CODEOWNERS`](.github/CODEOWNERS), dan pull request ditinjau pemilik path itu.
- Perubahan pada `contracts/` (skema antara web dan layanan AI) butuh persetujuan pemilik web dan pemilik AI. Ajukan dulu lewat issue "Perubahan kontrak".

## Alur kerja

1. Aktifkan hook Git sekali per clone: `git config core.hooksPath .githooks`.
2. Buat branch baru dari `main` dengan awalan sesuai bagian: `web/`, `ai/`, `plat/`, `eval/`, atau `contract/`.
3. Tulis pesan commit dengan format [Conventional Commits](https://www.conventionalcommits.org/), dan sebut ID kebutuhan bila relevan. Contoh: `feat(web): autosave editor (KNF-17)`.
4. Sertakan tes untuk setiap perubahan, lalu jalankan linter dan tes bagian yang diubah (perintahnya ada di [`CLAUDE.md`](CLAUDE.md#perintah)).
5. Buka pull request dan lengkapi templatnya. CI harus hijau sebelum di-merge.

## Aturan penting

- Teks antarmuka dan pesan galat untuk pengguna memakai bahasa Indonesia.
- Semua model AI berjalan lokal. Jangan menambahkan panggilan ke layanan AI eksternal (OpenAI, Gemini, Web Speech API peramban, dan sejenisnya). Pengecualian satu-satunya adalah opsi LLM eksternal di layanan AI untuk instalasi di luar Brida, yang mati secara bawaan ([ADR-006](docs/adr/ADR-006-llm-eksternal-opsional.md)).
- Jangan meng-commit `.env`, token, audio, model, atau data rapat. Data rapat asli Brida tidak boleh keluar dari perangkat tim.
- Web harus tetap bisa berjalan di shared hosting: tanpa Redis, Node, Chromium, atau ffmpeg di server.
- Tanyakan dulu lewat issue sebelum menambah dependensi besar atau mengubah arsitektur; keputusannya dicatat di [`docs/adr/`](docs/adr/).

## Lisensi

Dengan mengirim kontribusi, kamu setuju kontribusi itu dilisensikan di bawah lisensi MIT yang sama dengan proyek ini ([`LICENSE`](LICENSE)).
