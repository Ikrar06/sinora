# Contoh teks uji tempel ke SIGAP (IS-14)

Berkas ini untuk gladi uji mitra (C10). Mitra menempelkan contoh teks ke kolom **Catatan Notulensi / Jalannya Rapat** di formulir SIGAP, lalu mengirimkan kembali PDF ekspor SIGAP. Hasilnya menentukan format akhir tombol **Salin Teks** (KF-24).

Isi contoh adalah rapat rekaan dari fixture kontrak (`contracts/fixtures/ai_result.example.json`), bukan rapat Brida. Teks dihasilkan oleh `SigapTextFormatter` yang sama dengan tombol Salin Teks, dengan pemetaan pembicara SPK_1 = Kepala Bidang, SPK_2 = Bapak Andi, SPK_3 = Ibu Rina. Tes `tests/Feature/Docs/ContohUjiTempelTest.php` gagal bila contoh di sini tidak lagi sama dengan keluaran formatter.

## Langkah untuk mitra

1. Buka formulir notulensi rapat uji di SIGAP (jangan rapat yang sebenarnya).
2. Salin seluruh isi blok **Format A**, tempel ke kolom Catatan Notulensi / Jalannya Rapat, lalu simpan dan ekspor PDF.
3. Ulangi dengan **Format B** pada rapat uji lain atau setelah mengosongkan kolom.
4. Kirim kedua PDF ekspor kepada tim, beserta jawaban di bagian "Yang dicatat".

## Format A: bernomor (bawaan SINORA sekarang)

Satu butir per baris, diawali "1.", "2.", dan seterusnya.

```text
1. Rapat dibuka oleh Kepala Bidang yang menyampaikan dua agenda, yaitu verifikasi berkas inovasi dan pembagian tim verifikator per OPD.
2. Kepala Bidang menyampaikan bahwa penilaian indeks inovasi daerah tahun ini dibuka lebih cepat sehingga seluruh berkas perlu diperiksa di SIGAP sebelum dikirim.
3. Ibu Rina melaporkan masih terdapat OPD yang mengunggah SK padahal memilih peraturan daerah, dan Bapak Andi menambahkan adanya video yang belum memenuhi lima unsur substansi. Kepala Bidang meminta keduanya dicatat dan berkas dikembalikan ke OPD yang bersangkutan.
4. Kepala Bidang menyampaikan bahwa berkas yang masuk berjumlah 174 dan harus diverifikasi seluruhnya. Bapak Andi mengusulkan perpanjangan tenggat selama satu minggu, tetapi rapat menyepakati verifikasi tetap diselesaikan paling lambat Jumat, 2 Oktober. Bapak Andi akan menyiapkan daftar berkas.
5. Pada agenda kedua, Ibu Rina mengusulkan verifikasi dibagi menjadi tiga tim dengan masing-masing sekitar 58 berkas, dan Kepala Bidang menyetujuinya. Tim verifikator membagi berkas per OPD paling lambat tanggal 25.
6. Bapak Andi menanyakan penanganan OPD yang berkasnya belum lengkap, dan Kepala Bidang mengarahkan agar admin OPD tersebut dihubungi langsung.
7. Ibu Rina menyampaikan bahwa format laporan akan diseragamkan untuk semua OPD dan dibahas pada rapat berikutnya.
8. Rapat ditutup oleh Kepala Bidang dengan ucapan terima kasih kepada seluruh peserta.
```

## Format B: paragraf tanpa nomor

Paragraf dipisah satu baris kosong. Formatter sudah mendukung bentuk ini, tetapi tombolnya belum ditampilkan di editor; tombol ditambahkan bila mitra memilih format ini.

```text
Rapat dibuka oleh Kepala Bidang yang menyampaikan dua agenda, yaitu verifikasi berkas inovasi dan pembagian tim verifikator per OPD.

Kepala Bidang menyampaikan bahwa penilaian indeks inovasi daerah tahun ini dibuka lebih cepat sehingga seluruh berkas perlu diperiksa di SIGAP sebelum dikirim.

Ibu Rina melaporkan masih terdapat OPD yang mengunggah SK padahal memilih peraturan daerah, dan Bapak Andi menambahkan adanya video yang belum memenuhi lima unsur substansi. Kepala Bidang meminta keduanya dicatat dan berkas dikembalikan ke OPD yang bersangkutan.

Kepala Bidang menyampaikan bahwa berkas yang masuk berjumlah 174 dan harus diverifikasi seluruhnya. Bapak Andi mengusulkan perpanjangan tenggat selama satu minggu, tetapi rapat menyepakati verifikasi tetap diselesaikan paling lambat Jumat, 2 Oktober. Bapak Andi akan menyiapkan daftar berkas.

Pada agenda kedua, Ibu Rina mengusulkan verifikasi dibagi menjadi tiga tim dengan masing-masing sekitar 58 berkas, dan Kepala Bidang menyetujuinya. Tim verifikator membagi berkas per OPD paling lambat tanggal 25.

Bapak Andi menanyakan penanganan OPD yang berkasnya belum lengkap, dan Kepala Bidang mengarahkan agar admin OPD tersebut dihubungi langsung.

Ibu Rina menyampaikan bahwa format laporan akan diseragamkan untuk semua OPD dan dibahas pada rapat berikutnya.

Rapat ditutup oleh Kepala Bidang dengan ucapan terima kasih kepada seluruh peserta.
```

## Yang dicatat

| Pertanyaan | Format A | Format B |
|---|---|---|
| Nomor dan baris baru tetap utuh setelah disimpan? | | |
| Tampilan di PDF ekspor SIGAP rapi (tidak menyatu, tidak terpotong)? | | |
| Ada karakter aneh (kotak, tanda tanya, spasi ganda)? | | |
| Panjang teks diterima kolom tanpa terpotong? | | |
| Format yang dipilih mitra | | |

Tanggal uji: ........ Nama penguji dari mitra: ........ PDF ekspor diterima: ya / tidak

## Tindak lanjut

- Bila Format A lolos: tidak ada perubahan; catat hasilnya di `docs/mitra/pertanyaan-isu-terbuka.md` baris IS-14.
- Bila mitra memilih Format B: web (A) menambah pilihan format di samping tombol Salin Teks (`SigapTextFormatter::format(..., numbered: false)`).
- Bila ada karakter yang rusak: kirim PDF ekspornya ke web (A) untuk menyesuaikan pembersihan teks di formatter.
