# Pemberitahuan pihak ketiga

Kode SINORA berlisensi MIT ([`LICENSE`](LICENSE)). SINORA memakai pustaka dan model AI milik pihak lain yang tetap tunduk pada lisensinya masing-masing. Pustaka dan model itu **tidak** disimpan di repositori ini: pustaka dipasang lewat Composer, npm, dan uv, sedangkan model diunduh saat instalasi. Paket rilis web memuat `vendor/`, jadi pemberitahuan ini ikut berlaku untuk paket rilis.

Lisensi di bawah dibaca dari `composer.lock`, metadata paket Python, kartu model Hugging Face, dan `ollama show --license` pada 11 Desember 2026. Periksa ulang saat memperbarui dependensi atau mengganti model.

## Model AI

| Model | Dipakai untuk | Lisensi | Sumber |
|---|---|---|---|
| pyannote `speaker-diarization-community-1` | Mengenali pembicara | CC-BY-4.0 | https://huggingface.co/pyannote/speaker-diarization-community-1 |
| Whisper large-v3-turbo (konversi CTranslate2 oleh Mobius Labs) | Transkripsi | MIT | https://huggingface.co/mobiuslabsgmbh/faster-whisper-large-v3-turbo |
| Whisper small (konversi CTranslate2 oleh Systran) | Transkrip live (pratinjau) | MIT (bobot Whisper OpenAI) | https://huggingface.co/Systran/faster-whisper-small |
| BAAI BGE-M3 | Segmentasi topik | MIT | https://huggingface.co/BAAI/bge-m3 |
| Qwen3.5 9B | Penyusun notula | Apache-2.0 | Ollama (`qwen3.5:9b`), lisensi dari `ollama show --license` |
| Gemma 4 12B | Pemeriksa konsistensi | Apache-2.0 | Ollama (`gemma4:12b`), lisensi dari `ollama show --license` |
| Silero VAD | Deteksi suara | MIT | https://github.com/snakers4/silero-vad |
| Qwen3-ASR 0.6B dan 1.7B (opsional, bukan bawaan) | Pembanding ASR | Apache-2.0 | https://huggingface.co/Qwen |

**Atribusi CC-BY-4.0.** Pengenalan pembicara memakai model *speaker-diarization-community-1* oleh pyannote (pyannoteAI), dilisensikan di bawah Creative Commons Attribution 4.0 International (https://creativecommons.org/licenses/by/4.0/). Model dipakai apa adanya tanpa perubahan. Model ini hanya bisa diunduh setelah menyetujui syaratnya di Hugging Face.

## Pustaka layanan AI (Python)

| Pustaka | Lisensi |
|---|---|
| FastAPI, Pydantic, PyJWT, faster-whisper, CTranslate2, redis-py, ONNX Runtime | MIT |
| pyannote.audio | MIT |
| Uvicorn, HTTPX, websockets | BSD-3-Clause |
| RQ | BSD-2-Clause |
| PyTorch | Gabungan BSD-3-Clause, Apache-2.0, MIT, dan lisensi bebas lain (lihat metadata paket) |
| torchaudio | BSD |
| sentence-transformers, Hugging Face Transformers | Apache-2.0 |
| NumPy | BSD-3-Clause beserta komponen berlisensi bebas lainnya |
| Ollama (server LLM, dipasang terpisah) | MIT |

## Pustaka web (PHP dan JavaScript)

| Pustaka | Lisensi | Catatan |
|---|---|---|
| Laravel (framework, Fortify, Sanctum, Tinker, Prompts), Livewire, Spatie Activitylog, barryvdh/laravel-dompdf | MIT | |
| Dompdf, php-font-lib | LGPL-2.1 | Dipakai sebagai pustaka tanpa diubah; dapat diganti versi lain lewat Composer |
| php-svg-lib | LGPL-3.0-or-later | Dependensi Dompdf; sama seperti di atas |
| chillerlan/php-qrcode | MIT atau Apache-2.0 | Kode QR di PDF |
| Flux (versi gratis) | Lisensi Flux (proprietary, versi gratis) | Komponen antarmuka. Hanya komponen gratis yang dipakai; syaratnya di https://fluxui.dev. Komponen Pro tidak dipakai |
| Tailwind CSS, Vite, laravel-vite-plugin, signature_pad | MIT | Hanya dipakai saat membangun aset; hasil jadinya ada di `public/build` |

Daftar lengkap dependensi beserta versinya ada di `apps/web/composer.lock`, `apps/web/package-lock.json`, dan `services/ai/uv.lock`.
