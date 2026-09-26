# `sinora_ai.textproc` · algoritme teks murni

Fungsi deterministik untuk pipeline batch: tanpa model, tanpa I/O, tanpa dependensi di luar
pustaka standar Python. Semua tipe lolos `mypy --strict`. Tes: `tests/unit/textproc/`.

Integrasi ke tahap pipeline dilakukan setelah `ai/pipeline-skeleton` di-merge; modul ini belum
dipanggil dari mana pun.

| Modul | Fungsi utama | Tahap pipeline | Rujukan |
|---|---|---|---|
| `turns.py` | `build_chunks` | `transcribe` (`chunks.py`), sebelum gerbang VAD dan ASR | R5.3, ADR-002 |
| `clean.py` | `clean_rules`, `clean_text` | `clean` | R5.4 |
| `makassar.py` | leksikon logat Makassar | `clean`, `glossary`, `facts` | R5.4 |
| `hallucination.py` | `assess_chunk` | `transcribe` (setelah ASR per potongan) | ADR-002, M4 |
| `speakers.py` | `speaker_labels`, `speaker_summaries`, `renumber_segments` | `diarize`, `transcribe` | R5.2, R5.3 |
| `glossary.py` | `correct_terms` | `clean` | R5.4 |
| `windows.py` | `build_windows`, `format_segments`, `clip_quote` | `extract` | R5.6 |
| `dates.py` | `find_spoken_dates`, `guard_item_fields` | `extract`, `validate` | R5.6, B6.4 |
| `topics.py` | `agenda_boundaries`, `texttiling_boundaries`, `enforce_lengths`, `group_revisited`, `topic_spans` | `segment` | R5.5, KF-22 |
| `merge.py` | `dedup_items`, `assign_topics`, `number_items` | `merge` | R5.7 |
| `narrative.py` | `assemble_narrative`, `find_opening`, `find_closing`, `check_narrative` | `compose`, `validate` | R5.7, R5.8 |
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

## `hallucination.assess_chunk(text, duration_ms, standalone=True, ...)`

Filter halusinasi ASR per potongan, pelengkap gerbang VAD dan syarat sebelum
`short_segments: merge` boleh jadi default (ADR-002). Potongan dibuang bila: teks kosong; memuat
frasa khas halusinasi ("terima kasih telah menonton", "subtitle oleh", "jangan lupa subscribe");
`no_speech_prob` > 0,6 dan `avg_logprob` < -1,0; rasio kompresi zlib > 2,4 (pengulangan); lebih
dari 6 kata per detik; atau potongan pendek (< 2 detik) yang berdiri sendiri dan hanya berisi frasa
umum ("terima kasih", "baik", "iya", "oke"). Frasa umum pada potongan panjang atau yang ditempel
ke giliran lain (`standalone=False`) dibiarkan. Semua ambang ada di `HallucinationConfig` dan
perlu dikalibrasi C dengan data berlabel.

## `speakers`: label, waktu bicara, sampel, nomor segmen

- `speaker_labels(turns, prefix="SPK_")`: label mentah pyannote → `SPK_1..n` menurut kemunculan
  pertama; `relabel_turns` menerapkannya.
- `speaker_summaries(turns, config=None)`: per pembicara `talk_time_ms` (gabungan interval, tumpang
  tindih pembicara yang sama tidak dihitung ganda) dan `sample`: wilayah terpanjang tanpa tumpang
  tindih dengan pembicara lain bila ≥ `min_ms` (3000), dipotong ke tengah paling lama `max_ms`
  (5000). Bila tidak ada, wilayah bicara terpanjang dengan `sample_exclusive=False`.
- `renumber_segments(segments)`: urutkan menurut waktu, beri `id` 1..N, dan kembalikan peta id
  lama → baru untuk memperbarui `evidence[].segment_id` (misalnya setelah segmen dipecah).

## `clean.clean_rules(text, config=None)` dan `clean.clean_text(text_raw, glossary=(), ...)`

`clean_rules` menjalankan aturan R5.4 dan mengembalikan `RulesResult(text, edits)`; setiap `Edit`
(`kind` = `filler`/`repeat`/`particle`, `original`, `replacement`, `start`, `end`) memakai posisi
di teks masukan untuk audit. `clean_text` = aturan lalu `correct_terms`, menghasilkan
`CleanResult(text, rules_text, edits, corrections)`; posisi `corrections` mengacu ke `rules_text`.

1. Pengisi (`ee`, `eh`, `em`, `hmm`, dan bentuk panjangnya) dibuang di mana pun.
2. Pengulangan beruntun: n-gram 2 sampai 3 kata dan kata yang diulang ≥ 3 kali menjadi sekali;
   kata fungsi/partikel/seruan yang diulang dua kali menjadi sekali; kata isi yang diulang dua
   kali menjadi bentuk ulang ("baik baik" → "baik-baik").
3. Partikel logat dibuang **hanya bila berdiri sendiri di akhir klausa** dan klausanya berisi kata
   lain: "sudah dikirim mi." → "sudah dikirim.", tetapi "duduk di kursi", "laporan ji sudah
   masuk", "sudahmi", dan "selesaikan, toh?" tidak berubah.
4. Seruan bermakna (iye, iyo, tawwa, kodong, ededeh) dan sapaan (daeng, karaeng, ammak, puang)
   tidak dibuang.

| `CleanConfig` | Default | Arti |
|---|---|---|
| `remove_fillers` | `True` | Buang kata pengisi |
| `collapse_repeats` | `True` | Satukan pengulangan beruntun |
| `reduplicate_pairs` | `True` | Kata isi yang diulang dua kali menjadi bentuk ulang bertanda hubung |
| `strip_clause_particles` | `True` | Buang partikel logat di akhir klausa |
| `particles`, `fillers`, `function_words` | dari `makassar.py` dan `DEFAULT_FUNCTION_WORDS` | Daftar kata |

### Leksikon logat Makassar (`makassar.py`)

| Kelompok | Kata | Perlakuan |
|---|---|---|
| Partikel (`PARTICLES`) | mi, ji, pi, ki, ta, ko, ka, mo, di', toh, kah, pale/ple, jki, jaki, jako, meki, maki, mako, moko, piki, tongji/tonji, tommi | Dibuang hanya di akhir klausa; tidak pernah dikoreksi glosarium |
| Seruan (`INTERJECTIONS`) | iye, iyo, iya, tawwa, kodong, ededeh, ededede, adede | Dipertahankan |
| Sapaan (`ADDRESS_TERMS`) | daeng, karaeng, ammak, puang | Dipertahankan |

Makna tiap partikel ada di `PARTICLE_MEANINGS`. Daftar disusun dari tulisan tentang partikel
dialek Makassar (Terminal Mojok, GNFI, KabarMakassar, Kompasiana, kajian partikel mi/ji/pi) dan
perlu dikonfirmasi penutur asli di tim sebelum ditambah.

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
| `exceptions` | `DEFAULT_EXCEPTIONS` | Kata umum ditambah seluruh leksikon logat Makassar (`makassar.ALL_DIALECT_WORDS`) yang tidak dikoreksi |

Varian yang tercantum selalu diganti bila cocok persis, termasuk yang lebih panjang dari
`max_ngram` kata ("es i pe de" → "SIPD").

## `windows`: jendela untuk `extract`

- `build_windows(segments, config=None)`: jendela `window_ms` (6 menit) dengan tumpang tindih
  `overlap_ms` (1 menit). Segmen masuk ke setiap jendela yang beririsan; jendela tanpa segmen
  dilewati. Hasil `Window(index, start_ms, end_ms, segment_ids)`.
- `format_segments(segments, use_clean=True)`: baris `[id] SPK_n: teks` untuk prompt (spasi
  dirapatkan, `SPK_?` bila pembicara tidak diketahui, `text_raw` bila `text_clean` kosong).
- `clip_quote(quote, max_words=20)`: potong kutipan dari depan tanpa mengubah isi, sehingga tetap
  substring persis dari segmen.

## `dates`: tanggal yang diucapkan dan penjaga `assignee`/`due_date`

`find_spoken_dates(text, meeting_date)` mengubah ungkapan ("besok", "Jumat depan", "Jumat minggu
depan", "dua hari lagi", "akhir bulan depan", "tanggal dua Oktober", "tanggal lima") menjadi
tanggal kalender dari `meeting.date`; tabel lengkap di docstring `dates.py`. "Minggu" hanya dibaca
sebagai hari bila didahului "hari". Ungkapan kabur ("secepatnya", "bulan depan") diabaikan.

`guard_item_fields(assignee, due_date, evidence_texts, meeting_date, evidence_speakers=())`
mengosongkan nilai yang tidak diucapkan (B6.4) dan mengembalikan peringatan untuk `warnings[]`:
`due_date` harus sama dengan salah satu tanggal yang diucapkan di bukti; `assignee` berupa
`SPK_n` harus pembicara segmen bukti, selain itu setiap katanya harus ada di teks bukti.

## `topics`: segmentasi topik tanpa model

Masukan berupa vektor embedding per jendela 60 detik (dihitung pipeline); modul ini hanya
berhitung dengan pustaka standar.

- `agenda_boundaries(windows, agenda, window_starts_ms, min_run=2)`: tiap jendela diberi butir
  agenda paling mirip (kosinus); batas di tempat butir dominan berganti. Pergantian yang bertahan
  kurang dari `min_run` jendela dianggap derau.
- `texttiling_boundaries(windows, window_starts_ms, block=2, min_depth=0.1)`: kemiripan rata-rata
  `block` jendela kiri vs kanan di setiap celah, skor kedalaman lembah, batas di lembah dengan
  kedalaman > rata-rata - ½ simpangan baku (R5.5) **dan** ≥ `min_depth`. Lantai `min_depth`
  ditambahkan karena ambang R5.5 saja menjadikan riak kecil pada rapat satu topik sebagai batas.
- `enforce_lengths(boundaries, start_ms, end_ms, config)`: topik < 3 menit digabung dengan
  membuang batas terlemah di sisinya; topik > 15 menit dipecah sama rata.
- `group_revisited(summaries, threshold=0.85)`: nomor kelompok topik yang dibahas ulang.
- `topic_spans(boundaries, start_ms, end_ms)`: `TopicSpan` berid `T1..Tn`.

## `merge`: deduplikasi, topik, nomor butir

- `dedup_items(items, threshold=0.9, scorer=None)`: butir `DraftItem` dengan `section` sama dan
  kemiripan teks ≥ `threshold` disatukan; bukti digabung tanpa duplikat, pembicara digabung.
  `assignee`/`due_date` diambil dari butir pertama yang mengisinya; bila dua butir mengisi nilai
  berbeda, nilai dikosongkan dan dicatat di `warnings`. `merged_from` mencatat asal tiap butir.
- `assign_topics(items, topics, segment_starts)`: `topic_id` dari topik yang memuat waktu segmen
  bukti paling awal (di luar semua topik: topik terakhir yang sudah dimulai; tanpa bukti: `None`).
- `number_items(items, segment_starts)`: urut kronologis (tanpa bukti di akhir) lalu id `I1..In`.

## `narrative`: perakitan dan pemeriksaan `narrative[]`

- `assemble_narrative(parts, segment_starts, valid_item_ids)`: gabungkan paragraf per topik,
  urutkan kronologis menurut segmen bukti paling awal (paragraf tanpa bukti ikut paragraf
  sebelumnya di bagiannya), nomori 1..n, buang `item_ids` yang tidak ada (dengan peringatan).
- `find_opening(segments, within_ms=8 menit)` / `find_closing(segments, within_ms=5 menit)`: id
  segmen yang benar-benar berisi pembukaan ("rapat ini saya buka", "assalamualaikum",
  "bismillah") atau penutupan ("rapat kita tutup", "kita cukupkan", "wassalamualaikum",
  "terima kasih atas kehadiran"). Dipakai compose untuk memutuskan boleh tidaknya paragraf
  "Rapat dibuka ..." dan "Rapat ditutup ...".
- `check_narrative(...)`: daftar masalah untuk `validate`: nomor tidak 1..n, tidak kronologis,
  `item_ids` tidak valid, paragraf pembuka/penutup tanpa rekaman.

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
