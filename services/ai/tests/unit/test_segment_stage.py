from __future__ import annotations

import asyncio
import json
from typing import Any

from sinora_ai.engines.base import Engines, LlmUnavailable
from sinora_ai.engines.bow_embedder import BowEmbedder, content_words, keywords
from sinora_ai.pipeline import stages
from sinora_ai.pipeline.config import SegmentConfig
from sinora_ai.pipeline.segment import (
    PseudoAgenda,
    TitlesOutput,
    parse_agenda,
    run_segment,
    short_title,
    text_windows,
)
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
    assert titles[2] == short_title(f"{titles[0]} (lanjutan)", "")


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
