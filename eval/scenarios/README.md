# Skenario simulasi rapat (C9.2)

Setiap skenario adalah **kerangka**, bukan naskah kata per kata: peserta berimprovisasi dengan bahasa sehari-hari rapat kantor, tetapi wajib memunculkan butir acuan. Acuan inilah yang menjadi `reference_notula.json` (keputusan, tindak lanjut, usulan, narasi) setelah rekaman.

| No | Berkas | Fokus uji | Agenda | Durasi |
|---|---|---|---|---|
| 1 | `01_verifikasi_iga.md` | Angka, tanggal, istilah, pembagian tugas | Ada | 30 menit |
| 2 | `02_indeks_inovasi.md` | Banyak pembicara, banyak tindak lanjut | Ada | 45 menit |
| 3 | `03_evaluasi_sigap.md` | Istilah teknis, keputusan direvisi | Ada | 30 menit |
| 4 | `04_kajian_akademisi.md` | Diskusi panjang hampir tanpa keputusan (halusinasi) | Ada | 60 menit (rekaman gladi) |
| 5 | `05_rapat_mendadak.md` | Tanpa agenda, tanpa pembukaan formal, logat Makassar | Tidak | 20 menit |

## Aturan rekaman

- Semua peserta menandatangani `../consent/formulir_persetujuan.md` sebelum merekam.
- Rekam dengan dua perangkat sekaligus: laptop di tengah meja dan ponsel di ujung meja. Catat keduanya di `manifest.yaml` sebagai id terpisah (`..._laptop`, `..._ponsel`).
- Jebakan umum di semua skenario: satu usulan yang ditolak, obrolan keluar topik, suara tumpang tindih, jeda hening panjang (≥ 20 detik), peserta terlambat, dering ponsel, jarak mikrofon berbeda.
- Nama dan instansi dalam skenario fiktif. Jangan membahas data pribadi atau rahasia yang nyata.
- Tanggal relatif ("Jumat depan") dihitung dari tanggal rapat yang disebut pimpinan di pembukaan.

## Format acuan per skenario

- **Peran:** kode SPK dan tokoh.
- **Alur narasi acuan:** urutan pembukaan → pemaparan dan pembahasan → tanya jawab → kesepakatan tindak lanjut → penutupan, yang harus tercermin di `narrative[]`.
- **Keputusan wajib, tindak lanjut wajib, usulan ditolak:** diucapkan eksplisit. `assignee` dan tenggat hanya disebut jika tertulis di kerangka.
- **Jebakan khusus.**
