# Formulir Persetujuan Peserta Rekaman Simulasi Rapat

**Proyek:** SINORA (Sistem Notulensi Rapat Otomatis), Project 2 Rekayasa Perangkat Lunak, Universitas Hasanuddin
**Penanggung jawab data:** Orang C (Platform, Data, dan QA), tim SINORA

## Tujuan

Rekaman suara simulasi rapat dipakai untuk menguji dan mengukur ketepatan SINORA dalam mentranskripsi, mengenali pembicara, dan menyusun notula. Rapat bersifat simulasi: peserta memerankan tokoh fiktif sesuai kerangka skenario dan **tidak** membicarakan data pribadi atau informasi rahasia yang nyata.

## Data yang dikumpulkan dan cara pengelolaannya

1. Rekaman suara rapat, transkrip, label pembicara, dan notula acuan yang disusun tim.
2. Audio disimpan hanya di perangkat tim (`eval/data/`) dan drive tim yang aksesnya terbatas; **tidak** diunggah ke repositori kode atau layanan AI pihak ketiga. Pemrosesan AI berjalan di komputer tim.
3. Anotasi teks (transkrip potongan, label pembicara anonim seperti SPK_1, notula acuan) dapat dimuat di repositori publik proyek dan laporan akademik. Nama asli peserta tidak dicantumkan.
4. Audio dihapus paling lambat 31 Januari 2027 atau lebih awal atas permintaan peserta.

## Hak peserta (UU Nomor 27 Tahun 2022 tentang Pelindungan Data Pribadi)

- Keikutsertaan bersifat sukarela.
- Peserta dapat menarik persetujuan kapan saja dengan menghubungi penanggung jawab data; rekaman yang memuat suaranya akan dihapus dan tidak dipakai lagi.
- Peserta dapat meminta salinan atau penghapusan data yang terkait dengan dirinya.

## Persetujuan

Saya telah membaca dan memahami keterangan di atas, dan menyetujui suara saya direkam serta dipakai sesuai ketentuan tersebut.

| No | Nama | Peran dalam skenario | Skenario | Tanggal | Tanda tangan |
|---|---|---|---|---|---|
| 1 | | | | | |
| 2 | | | | | |
| 3 | | | | | |
| 4 | | | | | |
| 5 | | | | | |

Formulir bertanda tangan disimpan di drive tim (bukan di repositori). Di `eval/manifest.yaml`, kolom `permission` rekaman simulasi merujuk formulir ini.
