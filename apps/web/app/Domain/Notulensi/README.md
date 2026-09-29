# Domain Notulensi

Logika inti SINORA yang disusun agar bisa dipindah ke SIGAP (Laravel) oleh mitra
(`docs/roles/ROLE_A_WEB.md` A6.9).

| Folder | Isi | Status |
|---|---|---|
| `Pdf/` | `NotulaPdfData` 2.0 (B6.5, skema `contracts/schemas/notula_pdf_data.schema.json`); nanti `NotulaPdfDataFactory::fromMinute()` (A6.8) | DTO ada |
| `Services/` | `AiResultImporter` (AiResult 2.0 → pembicara, transkrip, topik, notula v1 draf; A6.3), `MinuteReview` (konfirmasi bagian bertanda, kunci KNF-21, teks Salin Teks); nanti versi notula dan penerbitan | Importer dan peninjauan ada |
| `Exceptions/` | `InvalidAiResult` (hasil tidak konsisten), `MinutesAlreadyExist` (impor ganda), `MinuteNotEditable` (notula bukan draf) | Ada |
| `Data/` | DTO rapat dan paragraf | M1 |
| `Formatters/` | `MeetingTimeFormatter` (hari/tanggal, waktu pelaksanaan, posisi rekaman, stempel WITA), `SigapTextFormatter` (Salin Teks, KF-24), `SpeakerNames` (label `SPK_n` → nama) | Ada |
| `Ai/` | Klien layanan AI dan penerbit token JWT (kontrak 2.1) | M1 |

Aturan:

- Domain tidak bergantung pada Livewire, view, atau lapisan HTTP. Controller dan
  komponen Livewire tipis: validasi input, panggil service, tampilkan hasil.
  Dipaksakan oleh `tests/Unit/Domain/DomainArchitectureTest.php`.
- Nama field dan kunci DTO mengikuti SIGAP (tabel di A6.9).
- Bentuk data lintas komponen mengikuti `contracts/`; tesnya memvalidasi keluaran
  terhadap skema lewat `Tests\Support\ContractSchema`.
