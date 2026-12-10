from __future__ import annotations

import asyncio
import json
import random
from typing import Any

from sinora_ai.engines.base import Engines, LlmUnavailable
from sinora_ai.engines.bow_embedder import BowEmbedder, content_words, keywords
from sinora_ai.pipeline import stages
from sinora_ai.pipeline.config import SegmentConfig
from sinora_ai.pipeline.segment import (
    MAX_TITLE_WORDS,
    PseudoAgenda,
    SegmentOutcome,
    TitlesOutput,
    _distinct_split_titles,
    _merge_adjacent,
    _similar_keys,
    continued,
    excerpt,
    parse_agenda,
    run_segment,
    short_title,
    split_runs,
    text_windows,
    title_key,
)
from sinora_ai.textproc.merge import TopicSpan
from sinora_ai.textproc.speakers import TranscriptSegment
from tests.fakes import FakeLlm

MIN = 60_000
CFG = SegmentConfig(
    window_s=60, min_topic_min=3, max_topic_min=15, opening_minutes=8, merge_threshold=0.85
)
VERIF = "verifikasi berkas inovasi daerah dokumen proposal kelengkapan persyaratan"
TIM = "pembagian tim verifikator organisasi perangkat daerah jadwal kunjungan lapangan"
ANGG = "anggaran kegiatan belanja pengadaan realisasi triwulan pagu dana"


def transcript(blocks: list[tuple[str, int]]) -> list[TranscriptSegment]:
    """Satu segmen per 30 detik; `blocks` = (kosakata, jumlah menit)."""
    segs: list[TranscriptSegment] = []
    t = 0
    for vocab, minutes in blocks:
        words = vocab.split()
        for k in range(minutes * 2):
            text = " ".join(words[(k + j) % len(words)] for j in range(6))
            segs.append(TranscriptSegment(len(segs) + 1, t, t + 30_000, "SPK_1", text, text))
            t += 30_000
    return segs


def run(segs: list[TranscriptSegment], agenda: str | None = None, llm: Any = None) -> Any:
    duration = segs[-1].end_ms if segs else 0
    return asyncio.run(
        run_segment(segs, duration, "Rapat Koordinasi", agenda, CFG, BowEmbedder(), llm)
    )


def test_parse_agenda() -> None:
    text = (
        "1. Verifikasi berkas inovasi\n2) Pembagian tim verifikator per OPD.\n\n"
        "- lain-lain; a. Penutup"
    )
    assert parse_agenda(text) == [
        "Verifikasi berkas inovasi",
        "Pembagian tim verifikator per OPD",
        "lain-lain",
        "Penutup",
    ]
    assert parse_agenda("1. A\n2. a") == ["A"]
    assert parse_agenda(None) == []
    assert parse_agenda("  \n ") == []


def test_text_windows_menggabung_jendela_kosong() -> None:
    segs = [
        TranscriptSegment(1, 0, 30_000, "A", "satu", "Satu."),
        TranscriptSegment(2, 150_000, 170_000, "A", "dua", ""),
    ]
    ws = text_windows(segs, MIN, 0, 240_000)
    assert [(w.start_ms, w.end_ms, w.text) for w in ws] == [
        (0, 120_000, "Satu."),
        (120_000, 240_000, "dua"),
    ]


def test_short_title_dan_kata_kunci() -> None:
    assert short_title(" Satu dua tiga empat lima enam tujuh delapan sembilan. ", "x") == (
        "Satu dua tiga empat lima enam tujuh delapan"
    )
    assert short_title("  ", "Pembahasan 1") == "Pembahasan 1"
    assert "iye" not in content_words("iye pak anggaran sudah masuk mi")
    assert keywords("anggaran anggaran verifikasi berkas berkas berkas") == [
        "berkas",
        "anggaran",
        "verifikasi",
    ]


def test_dengan_agenda() -> None:
    segs = transcript([(VERIF, 5), (TIM, 7)])
    out = run(segs, "1. Verifikasi berkas inovasi\n2. Pembagian tim verifikator per OPD")
    assert out.method == "agenda"
    assert [(t["id"], t["title"], t["source"]) for t in out.topics] == [
        ("T1", "Verifikasi berkas inovasi", "agenda"),
        ("T2", "Pembagian tim verifikator per OPD", "agenda"),
    ]
    assert out.topics[0]["start_ms"] == 0
    assert out.topics[1]["start_ms"] == 5 * MIN
    assert out.topics[-1]["end_ms"] == 12 * MIN


def test_agenda_satu_butir_satu_topik() -> None:
    out = run(transcript([(VERIF, 5), (TIM, 5)]), "Rapat evaluasi")
    assert [(t["title"], t["source"]) for t in out.topics] == [("Rapat evaluasi", "agenda")]


def test_tanpa_agenda_texttiling_dan_judul_kata_kunci() -> None:
    out = run(transcript([(VERIF, 5), (TIM, 5), (ANGG, 5)]))
    assert out.method == "texttiling"
    assert [t["start_ms"] for t in out.topics] == [0, 5 * MIN, 10 * MIN]
    assert all(t["source"] == "detected" for t in out.topics)
    assert all(t["title"].startswith("Pembahasan ") for t in out.topics)
    assert "anggaran" in out.topics[2]["title"] or "belanja" in out.topics[2]["title"]


def test_topik_dibahas_ulang_diberi_judul_lanjutan() -> None:
    out = run(transcript([(VERIF, 5), (ANGG, 5), (VERIF, 5)]))
    titles = [t["title"] for t in out.topics]
    assert len(titles) == 3
    assert titles[2] == continued(titles[0])
    assert titles[2].endswith("(lanjutan)")


def test_lanjutan_tidak_terpotong_batas_delapan_kata() -> None:
    long8 = "Verifikasi berkas inovasi daerah untuk penilaian indeks tahunan"
    assert len(long8.split()) == MAX_TITLE_WORDS
    llm = FakeLlm(responder_for([], {1: long8, 2: "Anggaran kegiatan", 3: long8}))
    out = run(transcript([(VERIF, 5), (ANGG, 5), (VERIF, 5)]), llm=llm)
    titles = [t["title"] for t in out.topics]
    assert titles[0] == long8
    assert titles[2] == "Verifikasi berkas inovasi daerah untuk penilaian indeks (lanjutan)"
    assert all(len(t.split()) <= MAX_TITLE_WORDS for t in titles)
    assert continued(titles[2]) == titles[2]  # tidak menumpuk "(lanjutan) (lanjutan)"


def test_pseudo_agenda_kembar_dihitung_sekali() -> None:
    llm = FakeLlm(responder_for(["Verifikasi berkas", "verifikasi berkas.", "Verifikasi  Berkas!"]))
    out = run(transcript([(VERIF, 5), (TIM, 5)]), llm=llm)
    # satu butir unik bukan agenda: jatuh ke TextTiling, dua topik berbeda tidak dilebur
    assert out.method == "texttiling"
    assert [t["start_ms"] for t in out.topics] == [0, 5 * MIN]


def test_judul_kembar_bersebelahan_digabung_dan_yang_berjauhan_diberi_lanjutan() -> None:
    same = {1: "Verifikasi berkas", 2: "verifikasi berkas.", 3: "Anggaran", 4: "Verifikasi Berkas"}
    llm = FakeLlm(responder_for([], same))
    out = run(transcript([(VERIF, 4), (TIM, 4), (ANGG, 4), (TIM, 4)]), llm=llm)
    assert [(t["title"], t["start_ms"] // MIN, t["end_ms"] // MIN) for t in out.topics] == [
        ("Verifikasi berkas", 0, 8),
        ("Anggaran", 8, 12),
        ("Verifikasi berkas (lanjutan)", 12, 16),
    ]
    assert [t["id"] for t in out.topics] == ["T1", "T2", "T3"]


def test_penggabungan_bersebelahan_tidak_melewati_batas_panjang() -> None:
    spans = [TopicSpan("T1", 0, 8 * MIN), TopicSpan("T2", 8 * MIN, 16 * MIN)]
    merged, titles = _merge_adjacent(spans, [1, 1], ["A", "A"], 15 * MIN)
    assert merged == spans and titles == ["A", "A"]
    merged, titles = _merge_adjacent(spans, [1, 1], ["A", "B"], 16 * MIN)
    assert merged == [TopicSpan("T1", 0, 16 * MIN)] and titles == ["A"]
    assert _similar_keys([[1.0, 0.0], [0.99, 0.1], [0.0, 1.0]], 0.85) == [0, 0, 2]


def noisy_transcript(plan: list[tuple[str, int]], seed: int = 3) -> list[TranscriptSegment]:
    """Transkrip bergaya percakapan: kalimat topik bercampur sapaan, tiga pembicara, 15 detik."""
    rng = random.Random(seed)
    filler = ["baik pak", "iye", "jadi begini", "ya betul", "oke", "kita lihat dulu"]
    segs: list[TranscriptSegment] = []
    t = 0
    for vocab, minutes in plan:
        words = vocab.split()
        for _ in range(minutes * 4):
            text = " ".join(rng.sample(words, 5)) if rng.random() > 0.3 else rng.choice(filler)
            speaker = f"SPK_{rng.randint(1, 3)}"
            segs.append(TranscriptSegment(len(segs) + 1, t, t + 15_000, speaker, text, text))
            t += 15_000
    return segs


def test_satu_topik_panjang_yang_ramai_tidak_dipecah_berlebihan() -> None:
    out = run(noisy_transcript([(VERIF, 20)]))
    spans = [(t["start_ms"], t["end_ms"]) for t in out.topics]
    assert len(spans) == 2  # 20 menit > batas 15 menit: dua bagian, bukan potongan 3 menit
    assert all(e - s <= 15 * MIN for s, e in spans)
    assert out.topics[1]["title"].endswith("(lanjutan)")


def test_tiga_topik_ramai_tetap_tiga_topik() -> None:
    out = run(noisy_transcript([(VERIF, 6), (ANGG, 6), (TIM, 6)]))
    titles = [t["title"] for t in out.topics]
    assert len(titles) == len(set(titles))  # tidak ada judul kembar tanpa penanda
    starts = [t["start_ms"] // MIN for t in out.topics]
    assert len(starts) == 3 and starts[0] == 0
    assert abs(starts[1] - 6) <= 1 and abs(starts[2] - 12) <= 1


def test_topik_terlalu_panjang_dipecah() -> None:
    out = run(transcript([(VERIF, 40)]))
    assert len(out.topics) == 3
    assert all(t["end_ms"] - t["start_ms"] <= 15 * MIN for t in out.topics)


def test_tanpa_segmen() -> None:
    out = asyncio.run(run_segment([], 60_000, "R", None, CFG, BowEmbedder(), None))
    assert out.topics == [
        {"id": "T1", "title": "Pembahasan", "start_ms": 0, "end_ms": 60_000, "source": "detected"}
    ]


def responder_for(pseudo: list[str], titles: dict[int, str] | None = None) -> Any:
    def respond(system: str, prompt: str, schema: Any) -> Any:
        if schema is PseudoAgenda:
            return {"topics": pseudo}
        assert schema is TitlesOutput
        parts = json.loads(prompt)["parts"]
        return {
            "titles": [{"id": p["id"], "title": (titles or {}).get(p["id"], "")} for p in parts]
        }

    return respond


def test_pseudo_agenda_dari_pembukaan() -> None:
    llm = FakeLlm(responder_for(["Verifikasi berkas inovasi daerah", "Pembagian tim verifikator"]))
    out = run(transcript([(VERIF, 5), (TIM, 7)]), llm=llm)
    assert out.method == "pseudo_agenda"
    assert [(t["title"], t["source"]) for t in out.topics] == [
        ("Verifikasi berkas inovasi daerah", "detected"),
        ("Pembagian tim verifikator", "detected"),
    ]
    assert "Rapat Koordinasi" in llm.calls[0][1]


def test_tanpa_pseudo_agenda_judul_dari_llm() -> None:
    llm = FakeLlm(responder_for([], {1: "Verifikasi berkas inovasi.", 2: ""}))
    out = run(transcript([(VERIF, 5), (TIM, 5)]), llm=llm)
    assert out.method == "texttiling"
    assert out.topics[0]["title"] == "Verifikasi berkas inovasi"
    assert out.topics[1]["title"] == "Pembahasan 2"  # judul kosong dari LLM
    assert [c[0] for c in llm.calls] == ["PseudoAgenda", "TitlesOutput"]


def test_galat_llm_jatuh_ke_jalur_tanpa_llm() -> None:
    llm = FakeLlm(lambda s, p, schema: LlmUnavailable("Ollama mati"))
    out = run(transcript([(VERIF, 5), (TIM, 5)]), llm=llm)
    assert len(out.warnings) == 2
    assert "Pencarian agenda dari pembukaan gagal" in out.warnings[0]
    assert "memakai kata kunci" in out.warnings[1]
    assert all(t["title"].startswith("Pembahasan") for t in out.topics)


# ---------- tahap ----------


class TaggedEmbedder(BowEmbedder):
    name = "tagged"
    calls = 0

    def embed(self, texts: Any) -> list[list[float]]:
        TaggedEmbedder.calls += 1
        return super().embed(texts)


def stage_ctx(tmp_path: Any, engines: Engines) -> Any:
    from tests.unit.test_transcribe_stage import make_ctx

    ctx = make_ctx(tmp_path, engines, wav=False)
    segs = transcript([(VERIF, 5), (TIM, 5)])
    ctx.outputs["normalize"] = {"duration_ms": segs[-1].end_ms}
    ctx.outputs["clean"] = {"segments": [dict(s.__dict__) for s in segs]}
    return ctx


def test_tahap_segment_tanpa_embedding_nyata(tmp_path: Any) -> None:
    ctx = stage_ctx(tmp_path, Engines())
    out = asyncio.run(stages.segment(ctx))
    assert out["method"] == "agenda"  # agenda dari fixture job request
    assert out["warnings"][0].startswith("Segmentasi topik memakai kemiripan kata kunci")


def test_tahap_segment_embedding_nyata_llm_tetap_termuat(tmp_path: Any) -> None:
    llm = FakeLlm(responder_for([]))
    ctx = stage_ctx(tmp_path, Engines(embedder=TaggedEmbedder, llm=llm))
    TaggedEmbedder.calls = 0
    out = asyncio.run(stages.segment(ctx))
    assert TaggedEmbedder.calls >= 1
    assert llm.unloads == 0  # model dibiarkan termuat untuk extract/compose
    assert not any("kata kunci" in w for w in out["warnings"])


def subtitle_responder(
    subtitles: list[str] | LlmUnavailable, title: str = "Verifikasi berkas"
) -> Any:
    """Judul awal sama untuk semua bagian; panggilan judul potongan dijawab `subtitles`."""

    def respond(system: str, prompt: str, schema: Any) -> Any:
        if schema is PseudoAgenda:
            return {"topics": []}
        parts = json.loads(prompt)["parts"]
        if "potongan-potongan berurutan" not in system:
            return {"titles": [{"id": p["id"], "title": title} for p in parts]}
        assert title in system  # pokok pembahasan ikut dikirim
        if isinstance(subtitles, LlmUnavailable):
            return subtitles
        return {
            "titles": [{"id": p["id"], "title": s} for p, s in zip(parts, subtitles, strict=True)]
        }

    return respond


def test_pembahasan_panjang_yang_dipecah_diberi_judul_fokus_tiap_potongan() -> None:
    llm = FakeLlm(
        subtitle_responder(["Kelengkapan berkas inovasi OPD", "Jadwal verifikasi lapangan"])
    )
    out = run(noisy_transcript([(VERIF, 20)]), llm=llm)
    assert [t["title"] for t in out.topics] == [
        "Kelengkapan berkas inovasi OPD",
        "Jadwal verifikasi lapangan",
    ]
    assert out.warnings == []
    # Satu panggilan untuk satu pembahasan; teks potongan berupa cuplikan, bukan teks penuh.
    (sent,) = [p for s, sys, p in llm.calls if "potongan-potongan berurutan" in sys]
    assert len(json.loads(sent)["parts"]) == 2


def test_judul_potongan_kembar_atau_bentrok_kembali_ke_lanjutan() -> None:
    for subtitles in (["Jadwal verifikasi", "jadwal verifikasi."], ["Jadwal verifikasi", ""]):
        out = run(noisy_transcript([(VERIF, 20)]), llm=FakeLlm(subtitle_responder(subtitles)))
        assert [t["title"] for t in out.topics] == [
            "Verifikasi berkas",
            "Verifikasi berkas (lanjutan)",
        ]


def test_judul_potongan_gagal_dicatat_dan_memakai_lanjutan() -> None:
    llm = FakeLlm(subtitle_responder(LlmUnavailable("model tidak siap")))
    out = run(noisy_transcript([(VERIF, 20)]), llm=llm)
    assert out.topics[1]["title"] == "Verifikasi berkas (lanjutan)"
    assert any("potongan topik panjang" in w for w in out.warnings)


def test_judul_potongan_tidak_boleh_sama_dengan_topik_lain() -> None:
    spans_titles = ["Anggaran", "Verifikasi", "Verifikasi (lanjutan)"]
    llm = FakeLlm(
        lambda system, prompt, schema: {
            "titles": [{"id": 1, "title": "Anggaran"}, {"id": 2, "title": "Jadwal"}]
        }
    )
    outcome = SegmentOutcome([])
    out = asyncio.run(_distinct_split_titles(spans_titles, ["a", "b", "c"], "R", llm, outcome))
    assert out == spans_titles


def test_cuplikan_dan_rentang_potongan() -> None:
    text = "a" * 100 + "b" * 100 + "c" * 100
    cut = excerpt(text, 90)
    assert cut.startswith("a" * 30) and "b" * 30 in cut and cut.endswith("c" * 30)
    assert excerpt("pendek", 90) == "pendek"
    titles = ["A", "B", "B (lanjutan)", "b.", "C", "A (lanjutan)"]
    assert split_runs(titles) == [range(1, 4)]


def test_judul_terpotong_tidak_menyisakan_kurung_atau_kata_sambung() -> None:
    agenda = "Pembahasan DIM RUU tentang Satu Data Indonesia (Sesi Penuh 1 Jam 45 Menit)"
    assert short_title(agenda, "x") == "Pembahasan DIM RUU tentang Satu Data Indonesia"
    assert (
        short_title("Evaluasi capaian kinerja inovasi daerah tahun ini dan pembagian tugas", "x")
        == "Evaluasi capaian kinerja inovasi daerah tahun ini"
    )
    assert short_title("Laporan kegiatan bidang inovasi, riset, teknologi, dan", "x") == (
        "Laporan kegiatan bidang inovasi, riset, teknologi"
    )
    # Tidak terpotong: dibiarkan apa adanya, termasuk kurung yang lengkap.
    assert short_title("Verifikasi berkas (tahap 2)", "x") == "Verifikasi berkas (tahap 2)"
    # Seluruh judul di dalam kurung: tetap dipotong biasa, bukan menjadi kosong.
    assert short_title("(Sesi penuh pembahasan anggaran belanja daerah tahun depan kota)", "x") == (
        "(Sesi penuh pembahasan anggaran belanja daerah tahun depan"
    )
    assert continued(agenda) == "Pembahasan DIM RUU tentang Satu Data Indonesia (lanjutan)"
    assert title_key(continued(short_title(agenda, "x"))) == title_key(short_title(agenda, "x"))


AGENDA2 = "1. Verifikasi berkas inovasi\n2. Pembagian tim verifikator per OPD"


def agenda_focus_responder(focus: list[str] | LlmUnavailable) -> Any:
    def respond(system: str, prompt: str, schema: Any) -> Any:
        assert schema is TitlesOutput and "potongan-potongan berurutan" in system
        assert "Verifikasi berkas inovasi" in system and "Paling banyak 5 kata" in system
        if isinstance(focus, LlmUnavailable):
            return focus
        parts = json.loads(prompt)["parts"]
        return {"titles": [{"id": p["id"], "title": f} for p, f in zip(parts, focus, strict=True)]}

    return respond


def test_butir_agenda_panjang_diberi_judul_butir_dan_fokus() -> None:
    llm = FakeLlm(
        agenda_focus_responder(
            ["Kelengkapan dokumen OPD", "Berkas yang ditolak", "Jadwal verifikasi lapangan."]
        )
    )
    out = run(transcript([(VERIF, 40), (TIM, 6)]), AGENDA2, llm=llm)
    assert [(t["title"], t["source"]) for t in out.topics] == [
        ("Verifikasi berkas inovasi: Kelengkapan dokumen OPD", "agenda"),
        ("Verifikasi berkas inovasi: Berkas yang ditolak", "agenda"),
        ("Verifikasi berkas inovasi: Jadwal verifikasi lapangan", "agenda"),
        ("Pembagian tim verifikator per OPD", "agenda"),
    ]
    assert len(llm.calls) == 1  # hanya butir yang dipecah; butir lain tidak memanggil LLM


def test_butir_agenda_panjang_tanpa_llm_atau_gagal_diberi_lanjutan() -> None:
    expected = [
        "Verifikasi berkas inovasi",
        "Verifikasi berkas inovasi (lanjutan)",
        "Verifikasi berkas inovasi (lanjutan)",
        "Pembagian tim verifikator per OPD",
    ]
    out = run(transcript([(VERIF, 40), (TIM, 6)]), AGENDA2)
    assert [t["title"] for t in out.topics] == expected
    llm = FakeLlm(agenda_focus_responder(LlmUnavailable("model tidak siap")))
    out = run(transcript([(VERIF, 40), (TIM, 6)]), AGENDA2, llm=llm)
    assert [t["title"] for t in out.topics] == expected
    assert any("potongan topik panjang" in w for w in out.warnings)
    # Fokus yang hanya mengulang butir agenda ditolak.
    llm = FakeLlm(agenda_focus_responder(["Verifikasi berkas inovasi", "Berkas ditolak", "Jadwal"]))
    out = run(transcript([(VERIF, 40), (TIM, 6)]), AGENDA2, llm=llm)
    assert [t["title"] for t in out.topics] == expected
