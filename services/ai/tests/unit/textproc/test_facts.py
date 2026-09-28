from __future__ import annotations

import pytest

from sinora_ai.textproc.facts import Fact, FactConfig, extract_facts, find_new_facts


def kv(text: str, config: FactConfig | None = None) -> list[tuple[str, str]]:
    return [(f.kind, f.value) for f in extract_facts(text, config)]


# ---------- angka ----------


@pytest.mark.parametrize(
    ("text", "value"),
    [
        ("seratus tujuh puluh empat", "174"),
        ("dua ribu dua puluh enam", "2026"),
        ("sebelas", "11"),
        ("sembilan belas", "19"),
        ("sepuluh", "10"),
        ("dua belas ribu", "12000"),
        ("seribu dua ratus", "1200"),
        ("seratus ribu", "100000"),
        ("dua juta tiga ratus ribu", "2300000"),
        ("sejuta", "1000000"),
        ("tiga miliar", "3000000000"),
        ("satu setengah juta", "1500000"),
        ("setengah juta", "500000"),
        ("satu setengah", "1.5"),
        ("dua koma lima", "2.5"),
        ("nol koma nol lima", "0.05"),
        ("nol", "0"),
        ("delapan ratus empat puluh", "840"),
    ],
)
def test_angka_dalam_kata(text: str, value: str) -> None:
    assert kv(f"jumlahnya {text} saja") == [("number", value)]


@pytest.mark.parametrize(
    ("text", "value"),
    [
        ("174", "174"),
        ("1.500.000", "1500000"),
        ("1.500.000,50", "1500000.5"),
        ("1,500,000.50", "1500000.5"),
        ("2,5", "2.5"),
        ("2.5", "2.5"),
        ("12,500,000", "12500000"),
        ("1,5 miliar", "1500000000"),
        ("25 juta", "25000000"),
    ],
)
def test_angka_digit(text: str, value: str) -> None:
    assert kv(f"jumlahnya {text} saja") == [("number", value)]


def test_digit_tak_terbaca_dilewati() -> None:
    assert kv("versi 1.2.3 dipakai") == []


def test_angka_dipisah_tanda_baca_tidak_digabung() -> None:
    assert kv("dua, tiga, dan seratus") == [
        ("number", "2"),
        ("number", "3"),
        ("number", "100"),
    ]


def test_urutan_satuan_tidak_sah_jadi_dua_angka() -> None:
    assert kv("nomor dua tiga") == [("number", "2"), ("number", "3")]
    assert kv("sepuluh dua") == [("number", "10"), ("number", "2")]
    assert kv("seratus seratus") == [("number", "100"), ("number", "100")]
    assert kv("seribu seribu") == [("number", "1000"), ("number", "1000")]
    assert kv("dua ratus seribu") == [("number", "200"), ("number", "1000")]
    assert kv("satu nol") == [("number", "1"), ("number", "0")]


def test_salah_satu_bukan_angka() -> None:
    assert kv("salah satu kegiatan") == []
    assert kv("Salah satu kegiatan") == []


def test_skala_tanpa_angka_bukan_angka() -> None:
    assert kv("ribuan orang, juta rupiah") == []
    assert kv("setengah hari") == []


def test_posisi_dan_teks_asli() -> None:
    text = "Anggaran seratus tujuh puluh empat juta."
    (f,) = extract_facts(text)
    assert f == Fact("number", "seratus tujuh puluh empat juta", "174000000", 9, 39)
    assert text[f.start : f.end] == f.text


# ---------- tanggal ----------


@pytest.mark.parametrize(
    ("text", "value"),
    [
        ("26 September 2026", "2026-09-26"),
        ("26 september", "????-09-26"),
        ("26 Sept 2026", "2026-09-26"),
        ("26 Agt", "????-08-26"),
        ("dua puluh enam september dua ribu dua puluh enam", "2026-09-26"),
        ("1 Mei tahun 2026", "2026-05-01"),
        ("26/09/2026", "2026-09-26"),
        ("26-9-26", "2026-09-26"),
        ("2026-09-26", "2026-09-26"),
        ("26/9", "????-09-26"),
        ("bulan Oktober", "????-10-??"),
    ],
)
def test_tanggal(text: str, value: str) -> None:
    assert kv(f"rapat {text}.") == [("date", value)]


def test_tanggal_tidak_sah_jadi_angka() -> None:
    assert kv("halaman 10-15") == [("number", "10"), ("number", "15")]
    assert kv("skor 40/50") == [("number", "40"), ("number", "50")]
    assert kv("kode 1/2/345") == [("number", "1"), ("number", "2"), ("number", "345")]
    assert kv("32 September") == [("number", "32"), ("date", "????-09-??")]


def test_singkatan_bulan_tidak_berdiri_sendiri() -> None:
    assert kv("kode des dan mar") == []


def test_tahun_di_luar_rentang_tidak_ikut_tanggal() -> None:
    assert kv("26 September 50") == [("date", "????-09-26"), ("number", "50")]


# ---------- jam ----------


@pytest.mark.parametrize(
    ("text", "value"),
    [
        ("pukul 09.30", "09:30"),
        ("pukul 09.30 WITA", "09:30"),
        ("jam 9", "09:00"),
        ("jam 9:05", "09:05"),
        ("jam sembilan", "09:00"),
        ("jam sembilan tiga puluh", "09:30"),
        ("jam sembilan lewat lima belas menit", "09:15"),
        ("jam sembilan lewat 15 menit", "09:15"),
        ("jam setengah sepuluh", "09:30"),
        ("jam 2 siang", "14:00"),
        ("jam empat sore", "16:00"),
        ("jam delapan malam", "20:00"),
        ("jam dua malam", "02:00"),
        ("jam 10 pagi", "10:00"),
        ("14:00", "14:00"),
        ("10.00 WITA", "10:00"),
    ],
)
def test_jam(text: str, value: str) -> None:
    assert kv(f"dimulai {text}.") == [("time", value)]


def test_jam_tidak_sah() -> None:
    assert kv("selama dua jam rapat") == [("number", "2")]
    assert kv("jam kerja") == []
    assert kv("jam 25") == [("number", "25")]
    assert kv("jam 9.5") == [("number", "9.5")]
    assert kv("jam setengah hari") == []
    assert kv("jam tiga puluh lima") == [("number", "35")]
    assert kv("skor 25:99") == [("number", "25"), ("number", "99")]
    assert kv("jam 9 lewat 5.5") == [("time", "09:00"), ("number", "5.5")]
    assert kv("jam 9 lewat seratus") == [("time", "09:00"), ("number", "100")]


def test_jam_menit_tidak_sah() -> None:
    assert kv("jam sembilan lewat 5.5") == [("time", "09:00"), ("number", "5.5")]
    assert kv("jam sembilan enam puluh") == [("time", "09:00"), ("number", "60")]
    assert kv("jam 9:30:15") == [("number", "9"), ("number", "30"), ("number", "15")]


def test_tanggal_diikuti_jam_dan_tahun_tak_terbaca() -> None:
    assert kv("26 September 10:00") == [("date", "????-09-26"), ("time", "10:00")]
    assert kv("26 September tahun lalu") == [("date", "????-09-26")]
    assert kv("kode 1/2/3/4") == [("number", n) for n in ("1", "2", "3", "4")]


def test_nama_di_bukti_ikut_kumpulan_kata() -> None:
    assert find_new_facts("Laporan untuk Andi", ["diserahkan ke Pak Andi"]) == []


def test_jam_dipisah_koma_tidak_digabung() -> None:
    assert kv("jam, sembilan") == [("number", "9")]


# ---------- nama ----------


def test_nama_diri_digabung_dan_awal_kalimat_diabaikan() -> None:
    text = "Rapat dipimpin Kepala Brida. Kota Makassar hadir, juga Dinas Kominfo."
    assert kv(text) == [
        ("name", "kepala brida"),
        ("name", "makassar"),
        ("name", "dinas kominfo"),
    ]


def test_nama_setelah_baris_baru_dan_kutip() -> None:
    assert kv("catatan:\nBrida hadir") == []
    assert kv('ia berkata. "Brida hadir"') == []
    assert kv("ia berkata: Brida hadir") == [("name", "brida")]


def test_label_pembicara_sapaan_hari_bulan_bukan_nama() -> None:
    text = "Rapat hari Senin, SPK_1 dan Bapak Andi serta Ibu Sari hadir. Rp 5 juta."
    assert kv(text) == [("name", "andi"), ("name", "sari"), ("number", "5000000")]


def test_nama_akronim() -> None:
    assert kv("laporan ke BRIDA dan APBD") == [("name", "brida"), ("name", "apbd")]


def test_konfigurasi_jenis_dan_abaikan_nama() -> None:
    text = "SPK_1 menyebut Andi dan 174 juta."
    assert kv(text, FactConfig(kinds=frozenset({"number"}))) == [("number", "174000000")]
    cfg = FactConfig(ignore_names=frozenset({"Andi"}))
    assert kv(text, cfg) == [("number", "174000000")]


def test_teks_kosong() -> None:
    assert extract_facts("") == []
    assert find_new_facts("", ["apa saja"]) == []


# ---------- fakta baru ----------

BUKTI = [
    "iye pak, anggaranta seratus tujuh puluh empat juta ji untuk kota makassar",
    "rapat berikutnya jam sembilan malam tanggal dua puluh enam september",
    "sudah mi dikirim ke brida, andi yang urus",
]


def values(facts: list[Fact]) -> list[str]:
    return [f.value for f in facts]


def test_fakta_didukung_bukti_dengan_bentuk_berbeda() -> None:
    text = (
        "SPK_1 menyampaikan anggaran Rp174.000.000 untuk Kota Makassar. "
        "Rapat berikutnya pukul 21.00 WITA pada 26 September. Dokumen dikirim ke Brida oleh Andi."
    )
    assert find_new_facts(text, BUKTI) == []


def test_fakta_baru_dilaporkan() -> None:
    text = "Anggaran 175 juta untuk Kabupaten Gowa disepakati pada 27 September 2025 pukul 10.00."
    new = find_new_facts(text, BUKTI)
    assert [(f.kind, f.value) for f in new] == [
        ("number", "175000000"),
        ("name", "kabupaten gowa"),
        ("date", "2025-09-27"),
        ("time", "10:00"),
    ]


def test_tahun_harus_didukung() -> None:
    assert values(find_new_facts("pada 26 September 2026", BUKTI)) == ["2026-09-26"]
    assert find_new_facts("pada 26 September 2026", ["tanggal 26/09/2026"]) == []
    assert find_new_facts("pada 26 September 2026", ["26 september tahun 2026"]) == []


def test_tanggal_dari_angka_terpisah_di_bukti() -> None:
    assert find_new_facts("pada 26 September", ["tanggal dua puluh enam bulan sembilan"]) == []
    assert find_new_facts("pada 26 September", ["tanggal 26 dan bulan september"]) == []
    assert values(find_new_facts("pada 27 September", ["tanggal 26 september"])) == ["????-09-27"]


def test_bulan_saja() -> None:
    assert find_new_facts("dilaksanakan bulan Oktober", ["iye bulan oktober ji"]) == []
    assert find_new_facts("dilaksanakan bulan Oktober", ["tanggal 3 oktober"]) == []
    assert values(find_new_facts("dilaksanakan bulan Oktober", ["bulan depan"])) == ["????-10-??"]


def test_jam_dibanding_modulo_dua_belas() -> None:
    assert find_new_facts("pukul 21.00", ["jam sembilan"]) == []
    assert find_new_facts("pukul 09.30", ["jam setengah sepuluh"]) == []
    assert find_new_facts("pukul 09.00", ["mulai sembilan tepat"]) == []
    assert values(find_new_facts("pukul 09.30", ["mulai sembilan tepat"])) == ["09:30"]
    assert find_new_facts("pukul 09.30", ["mulai sembilan, tiga puluh menit"]) == []


def test_angka_dari_tanggal_dan_jam_bukti_ikut_dihitung() -> None:
    assert find_new_facts("hadir 26 orang", ["tanggal 26 september"]) == []
    assert find_new_facts("sekitar 9 orang", ["jam 9 pagi"]) == []


def test_nama_dengan_partikel_logat_di_bukti() -> None:
    assert find_new_facts("Laporan untuk Makassar", ["untuk makassarji"]) == []
    assert values(find_new_facts("Laporan untuk Gowa", ["untuk makassarji"])) == ["gowa"]


def test_salah_satu_tidak_dianggap_fakta_baru() -> None:
    assert find_new_facts("Salah satu kegiatan ditunda.", ["kegiatan ditunda"]) == []


def test_nama_dengan_partikel_logat_lain_di_bukti() -> None:
    assert find_new_facts("Rapat di Gowa", ["nanti di gowapi"]) == []
    assert find_new_facts("Rapat di Gowa", ["di gowamo saja"]) == []


# ---------- istilah glosarium, akronim umum, dan "satu" sebagai kata sandang ----------

KNOWN = FactConfig(known_terms=frozenset({"sigap", "laravel", "brida", "tanda tangan"}))


def new(text: str, evidence: str, config: FactConfig | None = KNOWN) -> list[tuple[str, str]]:
    return [(f.kind, f.value) for f in find_new_facts(text, [evidence], config)]


@pytest.mark.parametrize(
    "text",
    [
        "Notula diisi lewat aplikasi SIGAP milik Brida.",  # istilah glosarium
        "Sistem memakai AI untuk merangkum pembicaraan.",  # akronim umum
        "Hasilnya diekspor menjadi PDF lalu diunggah.",  # akronim umum
        "Tim menyarankan kerangka kerja Laravel.",  # glosarium dasar
        "Semua lampiran digabung jadi satu PDF.",  # "satu" sebagai kata sandang
        "Laporan disusun menjadi satu dokumen yang utuh.",
        "Peserta menyiapkan kanvas Tanda Tangan.",  # frasa glosarium
    ],
)
def test_istilah_dikenal_dan_satu_sandang_bukan_fakta_baru(text: str) -> None:
    assert new(text, "pembahasan tentang aplikasi dan laporan") == []


@pytest.mark.parametrize(
    ("text", "fact"),
    [
        ("Laporan dikumpulkan dalam satu minggu.", ("number", "1")),  # satu + satuan waktu
        ("Laporan dikumpulkan dalam 1 minggu.", ("number", "1")),
        ("Pembahasan dimulai dari poin nomor satu.", ("number", "1")),  # penanda urutan
        ("Anggaran yang diusulkan satu juta.", ("number", "1000000")),  # satu + skala
        ("Rapat dihadiri tiga orang.", ("number", "3")),
        ("Laporan dikirim ke Dinas Kominfo.", ("name", "dinas kominfo")),  # nama di luar glosarium
    ],
)
def test_angka_dan_nama_nyata_tetap_ditandai(text: str, fact: tuple[str, str]) -> None:
    assert fact in new(text, "pembahasan tentang aplikasi dan laporan")


def test_satu_sandang_bisa_dimatikan_dan_akronim_bisa_diatur() -> None:
    evidence = "pembahasan tentang laporan"
    strict = FactConfig(article_satu=False)
    assert ("number", "1") in new("Semua digabung jadi satu PDF.", evidence, strict)
    no_acronyms = FactConfig(acronyms=frozenset())
    assert new("Sistem memakai AI.", evidence, no_acronyms) == [("name", "ai")]


def test_satu_di_bukti_tetap_mendukung_angka_satu() -> None:
    # bukti "satu" (walau sandang) tetap menjadi pendukung angka 1 di teks
    assert new("Laporan dikumpulkan dalam 1 minggu.", "kumpulkan dalam satu minggu") == []
