# `sinora_ai.textproc` · algoritme teks murni

Fungsi deterministik untuk pipeline batch: tanpa model, tanpa I/O, tanpa dependensi di luar
pustaka standar Python. Semua tipe lolos `mypy --strict`. Tes: `tests/unit/textproc/`.

Integrasi ke tahap pipeline dilakukan setelah `ai/pipeline-skeleton` di-merge; modul ini belum
dipanggil dari mana pun.

| Modul | Fungsi utama | Tahap pipeline | Rujukan |
|---|---|---|---|
| `turns.py` | `build_chunks` | `transcribe` (`chunks.py`), sebelum gerbang VAD dan ASR | R5.3, ADR-002 |
| `glossary.py` | `correct_terms` | `clean` | R5.4 |
| `facts.py` | `extract_facts`, `find_new_facts` | `compose` (cek fakta baru), `clean` opsional LLM | R5.7, R5.4 |
| `evidence.py` | `check_evidence`, `validate_block` | `validate` | R5.8 |
| `fuzzy.py` | `Scorer`, `DifflibScorer` | dipakai `glossary` dan `evidence` | |
| `text.py` | `normalize`, `tokenize` | bersama | |

## `turns.build_chunks(turns, audio_duration_ms, config=None) -> ChunkResult`

Giliran diarisasi (`Turn(start_ms, end_ms, speaker)`) menjadi potongan siap-ASR (`Chunk`).
Setiap `Chunk` punya `parts` (satu atau lebih `Span` audio berurutan) dan `turn_indices` (indeks
giliran asal di daftar masukan). `ChunkResult.dropped_turn_indices` mencatat giliran yang dibuang.

Langkah: potong ke batas audio → gabung giliran berurutan pembicara sama → kebijakan potongan
pendek → padding.

| `ChunkConfig` | Default | Arti |
|---|---|---|
| `merge_gap_ms` | 1000 | Jeda maksimal untuk menggabung giliran berurutan pembicara sama |
| `padding_ms` | 300 | Padding kiri dan kanan setiap bagian audio (ADR-002: 0,3 detik) |
| `min_duration_ms` | 500 | Di bawah ini dianggap potongan pendek |
| `short_segments` | `"drop"` | `drop` membuang potongan pendek; `merge` menempelkannya sebagai bagian terpisah ke potongan pembicara sama terdekat |
| `short_merge_max_gap_ms` | 5000 | Jarak maksimal untuk `merge`; potongan pendek tanpa pasangan dibuang |
| `max_pad_overlap_ms` | 100 | Padding boleh masuk ke giliran pembicara lain paling jauh segini |

Giliran bertumpuk antarpembicara tetap menjadi potongan masing-masing; tumpang tindih asli tidak
membatasi padding. Audio sangat pendek (semua giliran < `min_duration_ms`) menghasilkan
`chunks == ()`, dan pemanggil bertanggung jawab memberi peringatan.

## `glossary.correct_terms(text, glossary, config=None, scorer=None) -> GlossaryResult`

Koreksi istilah pasca-ASR terhadap `GlossaryEntry(term, variants)`. N-gram 1 sampai 3 kata
dicocokkan tanpa peduli huruf besar/kecil, juga tanpa spasi ("bri da" → "Brida"). Kandidat
bertumpuk dipilih menurut skor, lalu panjang, lalu posisi. Hasil: `text` terkoreksi dan
`corrections` (`original`, `replacement`, `start`/`end` di teks masukan, `score`,
`matched_form`) untuk audit.

| `GlossaryConfig` | Default | Arti |
|---|---|---|
| `threshold` | 85.0 | Skor minimal (0 sampai 100) |
| `max_ngram` | 3 | Panjang n-gram maksimal untuk fuzzy |
| `min_length` | 4 | Huruf minimal (tanpa spasi) agar boleh dikoreksi lewat kemiripan |
| `exceptions` | `DEFAULT_EXCEPTIONS` | Kata umum dan partikel logat Makassar (`iye`, `ji`, `mi`, `di`, `toh`, ...) yang tidak dikoreksi |

Varian yang tercantum selalu diganti bila cocok persis, termasuk yang lebih panjang dari
`max_ngram` kata ("es i pe de" → "SIPD").

## `facts.extract_facts(text, config=None)` dan `facts.find_new_facts(text, evidence_texts, config=None)`

`extract_facts` mengembalikan `Fact(kind, text, value, start, end)` dengan `kind`:

- `number`: digit ("174", "1.500.000", "2,5", "1,5 miliar") dan kata ("seratus tujuh puluh
  empat", "satu setengah juta", "dua koma lima"). "salah satu" tidak dihitung.
- `date`: "26 September 2026", "dua puluh enam september", "26/09/2026", "2026-09-26", bulan
  saja ("bulan Oktober" → `????-10-??`).
- `time`: "pukul 09.30 WITA", "jam sembilan", "jam setengah sepuluh" (09:30), "jam 2 siang", "14:00".
- `name`: kata berhuruf kapital, digabung bila berurutan; kecuali kata pertama kalimat, `SPK_n`,
  nama hari/bulan, dan sapaan (`FactConfig.ignore_names`: Bapak, Ibu, Pak, Bu, Saudara, Rp, ...).

`find_new_facts` mengembalikan fakta di `text` yang tidak didukung gabungan `evidence_texts`.
Perbandingan memakai nilai, bukan bentuk tulisan: "Rp174.000.000" didukung "seratus tujuh puluh
empat juta", jam dibandingkan modulo 12, tanggal boleh didukung angka terpisah ("tanggal dua puluh
enam bulan sembilan"), nama boleh berakhiran partikel di bukti ("makassarji").
`FactConfig.kinds` membatasi jenis fakta yang dicek.

## `evidence.check_evidence(...)` dan `evidence.validate_block(text, evidence, segments, config=None, scorer=None)`

Menerima objek apa pun yang punya atribut `segment_id`/`quote` (bukti) dan
`id`/`text_raw`/`text_clean` (segmen), termasuk model pydantic. `index_segments` membuat peta
`id → segmen`. Status per bukti: `exact`, `fuzzy`, `not_found`, `segment_missing`, `empty_quote`.

| `EvidenceConfig` | Default | Arti |
|---|---|---|
| `threshold` | 85.0 | Ambang partial ratio untuk `fuzzy` |
| `allow_fuzzy` | `True` | `False` hanya menerima substring persis (misalnya untuk paragraf narasi) |
| `check_new_facts` | `True` | Jalankan `find_new_facts` terhadap segmen bukti yang valid |
| `facts` | `FactConfig()` | Konfigurasi cek fakta |

Keputusan `validate_block` sesuai enum `flag_reason` di `ai_result.schema.json`:

1. tidak ada bukti valid dan semua kutipan kosong (atau tanpa bukti) → `evidence_empty`;
2. tidak ada bukti valid → `evidence_not_found`;
3. ada bukti valid, tetapi teks memuat fakta di luar segmen bukti valid → `new_fact_in_text`;
4. selain itu `flagged = False`, `flag_reason = None`.

Kutipan yang lebih panjang dari teks segmen dinilai dengan ratio penuh agar tidak lolos hanya
karena segmennya pendek ("iye").

## Mengganti `difflib` dengan rapidfuzz

Semua fungsi yang memakai kemiripan menerima `scorer: Scorer | None`. Cukup buat kelas dengan
`ratio(a, b)` dan `partial_ratio(a, b)` yang memanggil `rapidfuzz.fuzz` (contoh di `fuzzy.py`),
lalu teruskan sebagai `scorer` atau ganti `DEFAULT_SCORER`. Skor `difflib` (Ratcliff/Obershelp)
sedikit berbeda dari rapidfuzz (Indel), jadi ambang perlu dicek ulang dengan data C.
