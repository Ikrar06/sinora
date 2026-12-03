# eval/

Dataset, anotasi, dan skrip evaluasi kualitas SINORA (pemilik: Orang C, panduan C9). Target: WER ≤ 20% (KNF-19), recall keputusan dan tindak lanjut ≥ 80% (KNF-20), bukti 100% (KNF-21), kualitas narasi ≥ 4/5 (KNF-22), pemrosesan 60 menit ≤ 20 menit (KNF-13).

## Aturan data

- Audio dan data mentah **hanya** di `eval/data/` (diabaikan Git). Yang di-commit: manifest, anotasi teks, skrip, dan ringkasan hasil.
- Repo publik: anotasi rekaman mitra atau rapat Brida **tidak** di-commit; simpan di drive tim.
- Rekaman rapat Brida hanya diproses di PC lokal, tidak ke Colab, Kaggle, atau cloud.
- Split `dev` untuk menyetel; `test` hanya untuk laporan akhir.
- Simulasi tim hanya direkam setelah semua peserta menandatangani `consent/formulir_persetujuan.md`.

## Struktur

| Path | Isi |
|---|---|
| `manifest.yaml` | Daftar rekaman: sumber, izin, durasi, perangkat, split |
| `scenarios/` | Kerangka 5 skenario simulasi rapat (C9.2) |
| `consent/` | Formulir persetujuan peserta simulasi |
| `annotations/<id>/` | Transkrip potongan, RTTM, topik, notula dan narasi acuan (C9.3) |
| `scripts/` | `manifest.py` (validasi), `download_public.py` (unduh data publik), `metrics/` (WER/CER, DER, Pk/WindowDiff, recall, mutu bukti dan narasi, kinerja), `report.py` (laporan) |
| `results/` | Laporan `<tanggal>_<config>.md` |
| `data/` | Audio mentah (tidak di-commit) |

## Perintah

```bash
python -m venv eval/.venv && eval/.venv/Scripts/pip install -r eval/requirements.txt   # sekali (Linux/macOS: eval/.venv/bin/pip)
python eval/scripts/manifest.py                       # validasi manifest
python eval/scripts/download_public.py --dry-run      # rencana unduh data publik
python eval/scripts/download_public.py                # unduh (butuh yt-dlp dan ffmpeg)
python -m pytest eval/tests                           # tes skrip
# pra-anotasi: draf dari keluaran AI -> koreksi di Audacity -> berkas final C9.3
python eval/scripts/pra_anotasi.py buat --result hasil.json --out eval/annotations/<id> --mulai 05:00 --menit 10
python eval/scripts/pra_anotasi.py selesai --anotasi eval/annotations/<id> --id <id>
python eval/scripts/report.py --result hasil.json --annotations eval/annotations/<id> --config default
# isi kolom "konfirmasi" (ya/tidak) di eval/results/<id>_items.csv, lalu:
python eval/scripts/report.py ... --confirmed eval/results/<id>_items.csv   # recall final KNF-20
```

**Pra-anotasi** (`scripts/pra_anotasi.py`): `buat` mengubah AiResult (atau checkpoint `stage_validate.json` di PC GPU) menjadi label Audacity di `annotations/<id>/draf/` (transkrip jendela 10 menit, pembicara dan topik seluruh rekaman, draf notula). Setelah dikoreksi sambil didengar, `selesai` menulis `transcript_excerpt.json`, `diarization.rttm`, `topics_ref.json`, dan `reference_notula.json`. Draf tidak pernah dibaca `report.py`. Setiap label wajib didengar ulang (bias jangkar), dan laporan mencatat bahwa acuan dibuat dari pra-anotasi. Folder `draf/` rekaman mitra atau Brida ikut aturan tidak di-commit.

Pencocokan butir keputusan sementara memakai kemiripan leksikal; `sentence-transformers` (kemiripan makna, ambang 0,75 di C9.4) ditambahkan saat benchmark dimulai.
