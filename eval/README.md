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
| `scripts/` | `manifest.py` (validasi), `download_public.py` (unduh data publik) |
| `results/` | Laporan `<tanggal>_<config>.md` |
| `data/` | Audio mentah (tidak di-commit) |

## Perintah

```bash
python eval/scripts/manifest.py                       # validasi manifest
python eval/scripts/download_public.py --dry-run      # rencana unduh data publik
python eval/scripts/download_public.py                # unduh (butuh yt-dlp dan ffmpeg)
python -m pytest eval/tests                           # tes skrip
```
