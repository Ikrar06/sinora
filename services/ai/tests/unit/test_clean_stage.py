from __future__ import annotations

import asyncio
import json
from typing import Any

from sinora_ai.engines.base import LlmUnavailable
from sinora_ai.pipeline import clean as step
from sinora_ai.pipeline import prompts
from sinora_ai.schemas import GlossaryTerm
from sinora_ai.textproc.glossary import GlossaryEntry
from tests.fakes import FakeLlm


def seg(i: int, raw: str) -> dict[str, Any]:
    return {
        "id": i,
        "start_ms": i * 1000,
        "end_ms": i * 1000 + 900,
        "speaker": "SPK_1",
        "text_raw": raw,
        "text_clean": "",
    }


GLOS = [GlossaryEntry("Brida"), GlossaryEntry("Bappeda")]


def test_glossary_entries_dari_permintaan() -> None:
    terms = [GlossaryTerm(term=" Brida ", note="Badan Riset"), GlossaryTerm(term="  ")]
    assert step.glossary_entries(terms) == [GlossaryEntry("Brida")]


def test_aturan_dan_glosarium() -> None:
    out = step.apply_rules(
        [seg(1, "ee iye pak, laporan dari berida sudah masuk mi."), seg(2, "bapeda bapeda juga")],
        GLOS,
        90,
    )
    assert [s["text_clean"] for s in out.segments] == [
        "iye pak, laporan dari Brida sudah masuk.",
        "Bappeda juga",
    ]
    assert out.segments[0]["text_raw"].startswith("ee iye")
    assert out.stats.edits >= 3
    assert out.stats.corrections == 2


def polish_outcome(responder: Any, raws: list[str]) -> tuple[step.CleanOutcome, FakeLlm]:
    llm = FakeLlm(responder)
    base = step.apply_rules([seg(i + 1, r) for i, r in enumerate(raws)], GLOS, 90)
    return asyncio.run(step.polish(llm, base, GLOS, block_size=2)), llm


def test_perapian_llm_diterima_bila_tidak_menambah_fakta() -> None:
    def responder(system: str, prompt: str, schema: Any) -> dict[str, Any]:
        data = json.loads(prompt)["segments"]
        return {"segments": [{"id": s["id"], "text": s["text"].capitalize()} for s in data]}

    out, llm = polish_outcome(
        responder, ["anggaran seratus juta sudah masuk", "tinggal verifikasi"]
    )
    assert [s["text_clean"] for s in out.segments] == [
        "Anggaran seratus juta sudah masuk",
        "Tinggal verifikasi",
    ]
    assert out.stats.polished == 2
    assert out.warnings == []
    system = llm.calls[0][1]
    assert "- Brida" in system and "JANGAN menambah" in system


def test_perapian_yang_menambah_fakta_atau_mengarang_ditolak() -> None:
    def responder(system: str, prompt: str, schema: Any) -> dict[str, Any]:
        return {
            "segments": [
                {
                    "id": 1,
                    "text": "Anggaran seratus lima puluh juta sudah masuk ke Bank Sulselbar.",
                },
                {"id": 2, "text": "Semua peserta sepakat menunda kegiatan sampai tahun depan."},
                {"id": 99, "text": "segmen tak dikenal"},
            ]
        }

    out, _ = polish_outcome(responder, ["anggaran seratus juta sudah masuk", "tinggal verifikasi"])
    assert [s["text_clean"] for s in out.segments] == [
        "anggaran seratus juta sudah masuk",
        "tinggal verifikasi",
    ]
    assert out.stats.polish_rejected == 2
    assert "2 perapian LLM ditolak" in out.warnings[-1]


def test_perapian_kosong_ditolak_dan_segmen_hilang_tetap() -> None:
    def responder(system: str, prompt: str, schema: Any) -> dict[str, Any]:
        return {"segments": [{"id": 1, "text": "  "}]}

    out, _ = polish_outcome(responder, ["sudah masuk", "tinggal verifikasi"])
    assert [s["text_clean"] for s in out.segments] == ["sudah masuk", "tinggal verifikasi"]


def test_galat_llm_tidak_menggagalkan_dan_blok_berikutnya_tetap_diproses() -> None:
    calls = 0

    def responder(system: str, prompt: str, schema: Any) -> Any:
        nonlocal calls
        calls += 1
        if calls == 1:
            return LlmUnavailable("Ollama mati")
        data = json.loads(prompt)["segments"]
        return {"segments": [{"id": s["id"], "text": s["text"] + "."} for s in data]}

    out, _ = polish_outcome(responder, ["satu dua", "tiga empat", "lima enam"])
    assert out.stats.polish_failed_blocks == 1
    assert "Perapian LLM segmen 1-2 gagal" in out.warnings[0]
    assert [s["text_clean"] for s in out.segments] == ["satu dua", "tiga empat", "lima enam."]


def test_segmen_kosong_tidak_dikirim() -> None:
    def responder(system: str, prompt: str, schema: Any) -> dict[str, Any]:
        return {"segments": []}

    out, llm = polish_outcome(responder, ["ee", "hmm"])
    assert llm.calls == []
    assert [s["text_clean"] for s in out.segments] == ["", ""]


def test_accept_polish() -> None:
    assert step.accept_polish("iye sudah masuk mi", "iye sudah masuk", "Iye, sudah masuk.")
    assert not step.accept_polish("sudah masuk", "sudah masuk", "Sudah masuk 5 berkas.")
    assert not step.accept_polish("x", "x", "")


def test_prompt_dirender_tanpa_placeholder_tersisa() -> None:
    text = prompts.render("clean_v1", glossary="- Brida")
    assert "$" not in text
    assert "- Brida" in text


# ---------- glosarium dasar dan perapian LLM mati bawaan ----------


def test_glosarium_dasar_digabung_tanpa_duplikat() -> None:
    from sinora_ai.pipeline.config import GlossaryTermConfig

    base = [
        GlossaryTermConfig(term="SIGAP"),
        GlossaryTermConfig(term="tanda tangan", variants=["tanah tangan"]),
    ]
    requested = [GlossaryTerm(term="sigap"), GlossaryTerm(term="Brida"), GlossaryTerm(term=" ")]
    merged = step.merged_glossary(base, requested)
    assert merged == [
        GlossaryEntry("sigap"),  # bentuk permintaan job menimpa
        GlossaryEntry("tanda tangan", ("tanah tangan",)),
        GlossaryEntry("Brida"),
    ]
    assert step.known_terms(merged) == {"sigap", "tanda tangan", "Brida"}


def test_glosarium_dasar_bawaan_memperbaiki_salah_dengar() -> None:
    from sinora_ai.config import DEFAULT_CONFIG_DIR
    from sinora_ai.pipeline.config import load_pipeline_config

    cfg = load_pipeline_config(DEFAULT_CONFIG_DIR, environ={})
    terms = {g.term for g in cfg.glossary}
    for term in ("Brida", "SIGAP", "OPD", "notulensi", "notula", "notulen", "dokumentasi"):
        assert term in terms
    for term in ("tanda tangan", "daftar hadir", "undangan", "PDF", "Laravel"):
        assert term in terms
    glossary = step.merged_glossary(cfg.glossary, [GlossaryTerm(term="Brida")])
    assert len(glossary) == len(cfg.glossary)
    out = step.apply_rules(
        [seg(1, "silakan isi kanvas tanah tangan lalu cek dokulensi di sigap.")], glossary, 90
    )
    assert out.segments[0]["text_clean"] == (
        "silakan isi kanvas tanda tangan lalu cek notulensi di SIGAP."
    )


def test_tahap_clean_tanpa_perapian_llm_secara_bawaan(tmp_path: Any) -> None:
    from sinora_ai.engines.base import Engines
    from sinora_ai.pipeline import stages
    from tests.unit.test_transcribe_stage import make_ctx

    llm = FakeLlm(lambda s, p, schema: AssertionError("LLM tidak boleh dipanggil"))
    ctx = make_ctx(tmp_path, Engines(llm=llm), wav=False)
    ctx.outputs["transcribe"] = {"segments": [seg(1, "laporan dari berida sudah masuk")]}
    out = asyncio.run(stages.clean(ctx))
    assert ctx.config.clean.llm is False
    assert out["prompt"] is None and llm.calls == []
    assert out["glossary_terms"] >= 15
    assert out["segments"][0]["text_clean"] == "laporan dari Brida sudah masuk"

    ctx.config = ctx.config.model_copy(
        update={"clean": ctx.config.clean.model_copy(update={"llm": True})}
    )
    llm.responder = lambda s, p, schema: {"segments": [{"id": 1, "text": "Laporan dari Brida."}]}
    out = asyncio.run(stages.clean(ctx))
    assert out["prompt"] == step.PROMPT and len(llm.calls) == 1
