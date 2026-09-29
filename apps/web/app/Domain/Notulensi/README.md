# Domain Notulensi

Logika inti SINORA yang disusun agar bisa dipindah ke SIGAP (Laravel) oleh mitra
(`docs/roles/ROLE_A_WEB.md` A6.9).

| Folder | Isi | Status |
|---|---|---|
| `Pdf/` | `NotulaPdfData` 2.0 (B6.5, skema `contracts/schemas/notula_pdf_data.schema.json`); nanti `NotulaPdfDataFactory::fromMinute()` (A6.8) | DTO ada |
| `Services/` | `AiResultImporter` (AiResult 2.0 → pembicara, transkrip, topik, notula v1 draf AI yang dibekukan + v2 versi kerja; A6.3), `MinuteReview` (konfirmasi bagian bertanda, kunci KNF-21, teks Salin Teks), `MinuteEditing` (sunting, tambah, hapus, urutkan, tindak lanjut; KF-12), `MinuteVersions` (Simpan versi, salin ke versi kerja berikutnya); nanti bandingkan/pulihkan versi dan penerbitan | Ada |
| `Exceptions/` | `InvalidAiResult` (hasil tidak konsisten), `MinutesAlreadyExist` (impor ganda), `MinuteNotEditable` (bukan versi kerja), `MinuteItemChanged` (teks diubah dari tab lain) | Ada |
| `Data/` | DTO rapat dan paragraf | M1 |
| `Formatters/` | `MeetingTimeFormatter` (hari/tanggal, waktu pelaksanaan, posisi rekaman, stempel WITA), `SigapTextFormatter` (Salin Teks, KF-24), `SpeakerNames` (label `SPK_n` → nama) | Ada |
| `Ai/` | `AiServiceClient` (REST server → AI, Bearer), `AiJobStarter` (`prepare` + `submit`), `AiJobSync` (status `seq`, impor tervalidasi), `AiJobFailures` (menandai gagal tanpa klien), `StageLabel`; penerbit token JWT dan callback menyusul (kontrak 2.1). Boleh memakai `Illuminate\Http\Client`, tidak lapisan HTTP masuk | Klien ada |

Aturan:

- Domain tidak bergantung pada Livewire, view, atau lapisan HTTP. Controller dan
  komponen Livewire tipis: validasi input, panggil service, tampilkan hasil.
  Dipaksakan oleh `tests/Unit/Domain/DomainArchitectureTest.php`.
- Nama field dan kunci DTO mengikuti SIGAP (tabel di A6.9).
- Bentuk data lintas komponen mengikuti `contracts/`; tesnya memvalidasi keluaran
  terhadap skema lewat `Tests\Support\ContractSchema`.
