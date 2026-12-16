# Benchmark ASR lokal (PC GPU)

Membandingkan varian ASR pada audio yang kamu berikan, dengan jalur yang sama seperti layanan: diarisasi, potongan, gerbang energi + Silero VAD, ASR tanpa konteks antar-potongan, dan filter halusinasi. Hasilnya dipakai untuk aturan ganti ADR-002 dan kandidat uji M4. Angka resmi T8/T9 tetap berasal dari evaluasi C di `eval/`.

**Direktori keluaran wajib di luar repo** (skrip menolak path di dalam repo). Audio, transkrip, dan hasil rapat tidak boleh di-commit (CLAUDE.md aturan 7).

## Varian

| Nama | Isi |
|---|---|
| `fw` | faster-whisper `large-v3-turbo` `int8_float16` tanpa `hotwords` (pembanding tetap; bawaan sebelum 0.3.0) |
| `fw_hot` | `fw` + istilah glosarium sebagai `hotwords` (`asr.hotwords_from_glossary`, bawaan sejak 0.3.0) |
| `fw_merge` | `fw` + `short_segments: merge` dan `short_standalone: transcribe` |
| `fw_hot_merge` | gabungan dua opsi di atas |
| `qwen` | Qwen3-ASR-1.7B bf16 (`configs/candidates/asr_qwen3.yaml`) |
| `qwen_merge` | `qwen` + `merge` |

Bawaan `--variants`: `fw,fw_hot,fw_merge,qwen`. Varian yang mesinnya belum terpasang (misalnya `qwen-asr`) dilewati dengan pesan `[lewati]`.

## Menjalankan

```bash
cd ~/sinora/services/ai
source scripts/env.sh                         # LD_LIBRARY_PATH cuBLAS untuk ctranslate2
export HF_HUB_OFFLINE=1                       # model dari cache lokal
OUT=~/sinora-lab/bench/asr-$(date +%Y%m%d)

uv run python scripts/bench/asr_bench.py run \
  ../../contracts/fixtures/sample_meeting_30s.wav \
  ~/sinora-lab/audio/rapat.wav \
  --ref ~/sinora-lab/audio/rapat.wav=/path/ke/pembanding.txt \
  --out "$OUT"

uv run python scripts/bench/asr_bench.py report --out "$OUT" --challenger qwen,qwen_merge
```

- Diarisasi dijalankan sekali per berkas dan disimpan di `$OUT/<berkas>/turns.json`, sehingga semua varian memakai giliran yang sama. `--diarization single` melewati pyannote (satu pembicara, seluruh audio).
- Qwen3-ASR memakai `transformers==4.57.6`, sedangkan venv layanan memakai 5.x. Bila `qwen-asr` tidak bisa dipasang di venv yang sama, jalankan `run --variants qwen` dari venv terpisah dengan `--out` yang sama; `report` menggabungkan semua hasil (lihat `docs/model.md`).
- `--ref AUDIO=TXT` berulang per berkas. Pembanding dibersihkan dari cap waktu (`[00:01:02]`, `12:30`), label pembicara di awal baris (`Pak Kabid: ...`), dan catatan dalam kurung sebelum dinormalkan. Pakai `report --keep-labels` bila label itu bagian dari ucapan.
- `--glossary FILE` (satu istilah per baris) mengganti glosarium dasar untuk `hotwords` dan kolom "Istilah tepat".

## Keluaran

| Berkas | Isi |
|---|---|
| `$OUT/<berkas>/audio.wav` | Audio 16 kHz mono (loudnorm) |
| `$OUT/<berkas>/turns.json` | Giliran diarisasi yang dipakai semua varian |
| `$OUT/<berkas>/<varian>.json` | Segmen, statistik potongan (`stats`), waktu tahap ASR, RTF, puncak VRAM (NVML), dan hotwords yang dikirim |
| `$OUT/report.md`, `report.json` | Tabel per varian (WER, CER, sub/hapus/sisip, istilah tepat, waktu, RTF, VRAM, teks dibuang filter), aturan ganti, dan ringkasan per berkas |

WER/CER dihitung dengan Levenshtein persis untuk potongan kecil. Untuk rekaman panjang, blok sama dari difflib menjadi jangkar lalu setiap celah dihitung persis. Hasilnya batas atas yang sangat dekat dengan nilai penuh; tes membatasi selisihnya ≤ 2%.

## Menerapkan aturan ganti ADR-002

Penantang **menggantikan** default hanya bila kedua syarat terpenuhi pada data yang sama:

1. WER penantang **≥ 10% relatif lebih rendah**: `(WER_default - WER_penantang) / WER_default ≥ 0,10`;
2. waktu proses penantang **≤ 1,5 kali** default (kolom "Waktu ASR"; RTF bila durasi audio berbeda).

`report` menuliskan putusan `GANTI default` atau `TETAP default` beserta angkanya untuk setiap `--challenger` terhadap `--baseline` (bawaan `fw`). Catatan:

- Keputusan final ADR-002 dibuat bersama C pada **split dev C** (≥ 3 rekaman berlabel), bukan satu rekaman. Hasil skrip ini menjadi data awal di PR atau komentar ADR, **tanpa kutipan isi rapat**.
- Varian opsi (`fw_hot`, `fw_merge`) bukan penantang mesin. Opsi itu layak dijadikan default bila WER tidak naik, sisipan tidak naik berarti, dan (untuk hotwords) istilah tepat naik. Bila layak, ubah `configs/default.yaml` lewat PR dengan tabel `report.md` (tanpa kutipan) dan catat di `CHANGELOG.md`.
- Untuk rekaman tanpa pembanding, kolom WER berisi `-`. Waktu, RTF, VRAM, dan jumlah teks yang dibuang filter tetap berguna untuk KNF-13.
