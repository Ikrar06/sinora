from __future__ import annotations

import asyncio
from pathlib import Path
from typing import Any, cast

import pytest

from sinora_ai.config import DEFAULT_CONFIG_DIR
from sinora_ai.engines.base import Engines
from sinora_ai.engines.pyannote_diarizer import annotation_turns
from sinora_ai.jobs.store import JobStore
from sinora_ai.pipeline import stages
from sinora_ai.pipeline.audio import AudioFormatError, WavReader, to_absolute_ms
from sinora_ai.pipeline.config import ChunksConfig, VadConfig, load_pipeline_config
from sinora_ai.pipeline.stages import RunContext, StageError
from sinora_ai.pipeline.transcribe import chunk_config, transcribe_chunks
from sinora_ai.schemas import AiJobRequest
from sinora_ai.textproc.turns import Span, Turn
from sinora_ai.uploads.media import Media
from tests.conftest import CONTRACTS, job_request
from tests.fakes import FakeAsr, FakeDiarizer, FakeProbe, silence_pcm, tone_pcm, write_wav

CHUNKS = ChunksConfig(pad_s=0.0, min_chunk_s=0.5, short_segments="drop", merge_max_gap_s=5.0)
VAD = VadConfig(engine="silero", min_speech_ratio=0.2, min_rms_dbfs=-45)


def meeting_wav(tmp_path: Path) -> Path:
    # 0-3 s ucapan A, 3-4 s hening, 4-7 s ucapan B, 7-9 s hening (tapi didiarisasi sebagai A)
    pcm = tone_pcm(3000) + silence_pcm(1000) + tone_pcm(3000, freq=330) + silence_pcm(2000)
    path = tmp_path / "normalized.wav"
    write_wav(path, pcm)
    return path


TURNS = [Turn(0, 3000, "A"), Turn(4000, 7000, "B"), Turn(7200, 9000, "A")]


def test_wav_reader_rentang_dan_format(tmp_path: Path) -> None:
    reader = WavReader(meeting_wav(tmp_path))
    assert reader.duration_ms == 9000
    assert len(reader.read(1000, 1500)) == 500 * 32
    assert reader.read(8900, 99_999) == silence_pcm(100)
    assert len(reader.read_parts([Span(0, 100), Span(200, 300)])) == 200 * 32
    stereo = tmp_path / "stereo.wav"
    write_wav(stereo, silence_pcm(100) * 2, channels=2)
    with pytest.raises(AudioFormatError, match="mono 16000"):
        WavReader(stereo)


def test_to_absolute_ms() -> None:
    parts = [Span(1000, 2000), Span(5000, 5500)]
    assert to_absolute_ms(0, parts) == 1000
    assert to_absolute_ms(1000, parts) == 2000
    assert to_absolute_ms(1200, parts) == 5200
    assert to_absolute_ms(9999, parts) == 5500
    assert to_absolute_ms(-5, parts) == 1000
    assert to_absolute_ms(10, []) == 0


def test_chunk_config_dari_yaml() -> None:
    cfg = chunk_config(
        ChunksConfig(pad_s=0.3, min_chunk_s=0.5, short_segments="merge", merge_max_gap_s=5.0)
    )
    assert (
        cfg.padding_ms,
        cfg.min_duration_ms,
        cfg.short_segments,
        cfg.short_merge_max_gap_ms,
    ) == (300, 500, "merge", 5000)


def test_transkripsi_per_potongan_tanpa_konteks_dan_gerbang_hening(tmp_path: Path) -> None:
    asr = FakeAsr()
    out = transcribe_chunks(WavReader(meeting_wav(tmp_path)), TURNS, CHUNKS, VAD, asr, None)
    # potongan A kedua (7,2-9 s) hanya hening → tidak dikirim ke ASR
    assert asr.calls == [3000 * 32, 3000 * 32]
    assert out.stats.silent_dropped == 1
    assert [(s.id, s.speaker, s.start_ms, s.end_ms) for s in out.segments] == [
        (1, "A", 0, 1500),
        (2, "A", 1500, 3000),
        (3, "B", 4000, 5500),
        (4, "B", 5500, 7000),
    ]
    assert all(s.text_raw and s.text_clean == "" for s in out.segments)
    assert out.warnings == ["1 potongan dilewati karena hening atau derau"]


def test_vad_nyata_menolak_potongan_dengan_sedikit_ucapan(tmp_path: Path) -> None:
    asr = FakeAsr()
    out = transcribe_chunks(
        WavReader(meeting_wav(tmp_path)), TURNS[:2], CHUNKS, VAD, asr, FakeProbe(ratio=0.1)
    )
    assert asr.calls == []
    assert out.segments == []
    assert out.stats.silent_dropped == 2


def test_halusinasi_dibuang(tmp_path: Path) -> None:
    asr = FakeAsr(script=["Terima kasih telah menonton!", "iye, anggaran sudah masuk"])
    out = transcribe_chunks(WavReader(meeting_wav(tmp_path)), TURNS[:2], CHUNKS, VAD, asr, None)
    assert [s.text_raw for s in out.segments] == ["iye, anggaran sudah masuk"]
    assert out.stats.pieces_dropped == 1
    assert "1 teks ASR dibuang karena terdeteksi halusinasi" in out.warnings


def test_skor_asr_tanpa_ucapan_dibuang(tmp_path: Path) -> None:
    asr = FakeAsr(no_speech_prob=0.9, avg_logprob=-1.5)
    out = transcribe_chunks(WavReader(meeting_wav(tmp_path)), TURNS[:1], CHUNKS, VAD, asr, None)
    assert out.segments == []
    assert out.stats.hallucination_dropped == 1


def test_bagian_ditempel_dipetakan_ke_waktu_asli(tmp_path: Path) -> None:
    # A bicara 0-3 s, lalu "iye" 300 ms dari A di 4,2 s (ditempel sebagai bagian terpisah)
    pcm = tone_pcm(3000) + silence_pcm(1200) + tone_pcm(300) + silence_pcm(500)
    wav = tmp_path / "n.wav"
    write_wav(wav, pcm)
    turns = [Turn(0, 3000, "A"), Turn(4200, 4500, "A")]
    cfg = ChunksConfig(
        pad_s=0.0, min_chunk_s=0.5, short_segments="merge", merge_max_gap_s=5.0, merge_gap_s=1.0
    )
    asr = FakeAsr(script=["anggaran sudah masuk iye"])
    out = transcribe_chunks(
        WavReader(wav),
        turns,
        cfg,
        VAD,
        asr,
        None,
    )
    assert asr.calls == [3300 * 32]
    (seg,) = out.segments
    assert (seg.start_ms, seg.end_ms) == (0, 4500)


def test_teks_kosong_dan_potongan_teks_halusinasi(tmp_path: Path) -> None:
    from sinora_ai.engines.base import AsrOutput, AsrPiece

    class Asr:
        name = "x"

        def transcribe(self, pcm: bytes, *, hotwords: str | None = None) -> AsrOutput:
            return AsrOutput(
                (
                    AsrPiece(0, 1000, "  "),
                    AsrPiece(1000, 2500, "anggaran verifikasi berkas sudah masuk ke bidang"),
                    AsrPiece(2500, 2600, "terima kasih telah menonton"),
                )
            )

    out = transcribe_chunks(WavReader(meeting_wav(tmp_path)), TURNS[:1], CHUNKS, VAD, Asr(), None)
    assert [s.text_raw for s in out.segments] == [
        "anggaran verifikasi berkas sudah masuk ke bidang"
    ]
    assert out.stats.pieces_dropped == 1


# ---------- tahap ----------


class _NoMedia:
    pass


def make_ctx(tmp_path: Path, engines: Engines, wav: bool = True, **request: Any) -> RunContext:
    store = JobStore(tmp_path / "data")
    req = AiJobRequest.model_validate(job_request("upl_uji", **request))
    state = store.create(req)
    if wav:
        store.dir(state.job_id).mkdir(parents=True, exist_ok=True)
        pcm = tone_pcm(3000) + silence_pcm(1000) + tone_pcm(3000, freq=330)
        write_wav(store.normalized_path(state.job_id), pcm)
    ctx = RunContext(
        job_id=state.job_id,
        request=req,
        config=load_pipeline_config(DEFAULT_CONFIG_DIR, environ={}),
        store=store,
        media=cast(Media, _NoMedia()),
        contracts_dir=CONTRACTS,
        resolve_sources=lambda: [],
        engines=engines,
    )
    ctx.outputs["normalize"] = {"duration_ms": 7000}
    return ctx


def test_tahap_diarize_nyata_dan_opsi_pembicara(tmp_path: Path) -> None:
    diarizer = FakeDiarizer([Turn(4000, 7000, "SPEAKER_07"), Turn(0, 3000, "SPEAKER_02")])
    ctx = make_ctx(
        tmp_path,
        Engines(diarizer=lambda: diarizer),
        options={"min_speakers": 2, "max_speakers": None},
    )
    out = asyncio.run(stages.diarize(ctx))
    assert diarizer.calls[0][1:] == (2, None)
    assert out["raw_labels"] == {"SPEAKER_02": "SPK_1", "SPEAKER_07": "SPK_2"}
    assert [t["speaker"] for t in out["turns"]] == ["SPK_2", "SPK_1"]
    assert [s["label"] for s in out["speakers"]] == ["SPK_1", "SPK_2"]
    assert out["warnings"] == []


def test_tahap_diarize_tanpa_ucapan_gagal(tmp_path: Path) -> None:
    ctx = make_ctx(tmp_path, Engines(diarizer=lambda: FakeDiarizer([])))
    with pytest.raises(StageError) as exc:
        asyncio.run(stages.diarize(ctx))
    assert exc.value.code == "DIARIZATION_FAILED"


def test_tahap_transcribe_nyata(tmp_path: Path) -> None:
    ctx = make_ctx(tmp_path, Engines(asr=lambda: FakeAsr(), speech_probe=lambda: FakeProbe()))
    ctx.outputs["diarize"] = {
        "turns": [
            {"start_ms": 0, "end_ms": 3000, "speaker": "SPK_1"},
            {"start_ms": 4000, "end_ms": 7000, "speaker": "SPK_2"},
        ]
    }
    out = asyncio.run(stages.transcribe(ctx))
    assert [s["id"] for s in out["segments"]] == [1, 2, 3, 4]
    assert out["stats"]["chunks"] == 2
    assert "Tahap transcribe masih stub" not in out["warnings"]


def test_tahap_transcribe_tanpa_teks_gagal(tmp_path: Path) -> None:
    ctx = make_ctx(tmp_path, Engines(asr=lambda: FakeAsr(script=["", ""])))
    ctx.outputs["diarize"] = {"turns": [{"start_ms": 0, "end_ms": 3000, "speaker": "SPK_1"}]}
    with pytest.raises(StageError) as exc:
        asyncio.run(stages.transcribe(ctx))
    assert exc.value.code == "STT_FAILED"


def test_tahap_transcribe_audio_rusak(tmp_path: Path) -> None:
    ctx = make_ctx(tmp_path, Engines(asr=lambda: FakeAsr()), wav=False)
    path = ctx.store.normalized_path(ctx.job_id)
    path.parent.mkdir(parents=True, exist_ok=True)
    path.write_bytes(b"bukan wav")
    ctx.outputs["diarize"] = {"turns": [{"start_ms": 0, "end_ms": 3000, "speaker": "SPK_1"}]}
    with pytest.raises(StageError) as exc:
        asyncio.run(stages.transcribe(ctx))
    assert exc.value.code == "STT_FAILED"


def test_tahap_stub_tetap_bila_mesin_tidak_dipilih(tmp_path: Path) -> None:
    ctx = make_ctx(tmp_path, Engines())
    out = asyncio.run(stages.diarize(ctx))
    assert out["warnings"] == ["Tahap diarize masih stub"]


# ---------- adaptor pyannote (tanpa pyannote) ----------


class _Seg:
    def __init__(self, start: float, end: float) -> None:
        self.start, self.end = start, end


class _Annotation:
    def __init__(self, tracks: list[tuple[float, float, str]]) -> None:
        self.tracks = tracks

    def __bool__(self) -> bool:
        return bool(self.tracks)

    def itertracks(self, yield_label: bool = False) -> Any:
        return ((_Seg(s, e), "_", lab) for s, e, lab in self.tracks)


def test_annotation_turns_pyannote_3_dan_4() -> None:
    ann = _Annotation([(2.0, 3.5, "SPEAKER_01"), (0.0, 1.0, "SPEAKER_00"), (4.0, 4.0, "X")])
    expected = [Turn(0, 1000, "SPEAKER_00"), Turn(2000, 3500, "SPEAKER_01")]
    assert annotation_turns(ann) == expected

    class Out4:
        exclusive_speaker_diarization = ann
        speaker_diarization = _Annotation([(0.0, 9.0, "SALAH")])

    assert annotation_turns(Out4()) == expected

    class Out4Empty:
        exclusive_speaker_diarization = _Annotation([])
        speaker_diarization = _Annotation([(0.0, 9.0, "SALAH")])

    assert annotation_turns(Out4Empty()) == []


def test_wav_rusak_jadi_audio_format_error(tmp_path: Path) -> None:
    bad = tmp_path / "rusak.wav"
    bad.write_bytes(b"bukan wav")
    with pytest.raises(AudioFormatError, match="bukan berkas WAV"):
        WavReader(bad)


# ---------- jeda gabung dari konfigurasi dan audit potongan dibuang ----------


def test_merge_gap_dari_konfigurasi_benar_benar_dipakai() -> None:
    from sinora_ai.textproc.turns import build_chunks

    assert load_pipeline_config(DEFAULT_CONFIG_DIR, environ={}).chunks.merge_gap_s == 3.0
    turns = [Turn(0, 2000, "A"), Turn(4500, 6000, "A")]  # jeda 2,5 detik, pembicara sama
    base = {"pad_s": 0.0, "min_chunk_s": 0.5, "short_segments": "drop", "merge_max_gap_s": 5.0}
    lebar = chunk_config(ChunksConfig(**base, merge_gap_s=3.0))
    sempit = chunk_config(ChunksConfig(**base, merge_gap_s=1.0))
    assert (lebar.merge_gap_ms, sempit.merge_gap_ms) == (3000, 1000)
    assert len(build_chunks(turns, 6000, lebar).chunks) == 1
    assert len(build_chunks(turns, 6000, sempit).chunks) == 2
    assert ChunksConfig(**base).merge_gap_s == 3.0  # bawaan tanpa kunci di YAML


def test_audit_mencatat_potongan_dibuang_dan_alasannya(tmp_path: Path) -> None:
    asr = FakeAsr(script=["Terima kasih telah menonton!"])
    turns = [Turn(0, 3000, "A"), Turn(3100, 3300, "B"), Turn(7200, 9000, "A")]
    out = transcribe_chunks(WavReader(meeting_wav(tmp_path)), turns, CHUNKS, VAD, asr, None)
    steps = {(a["step"], a["action"]) for a in out.audit}
    assert steps == {
        ("short_turn", "dropped"),
        ("gate", "dropped"),
        ("hallucination_piece", "dropped"),
    }
    for entry in out.audit:
        assert entry["reasons"] and entry["end_ms"] > entry["start_ms"]
    short = next(a for a in out.audit if a["step"] == "short_turn")
    assert (short["start_ms"], short["end_ms"], short["speaker"]) == (3100, 3300, "B")
    gate = next(a for a in out.audit if a["step"] == "gate")
    assert (gate["start_ms"], gate["end_ms"]) == (7200, 9000)
    assert gate["rms_dbfs"] is None  # hening penuh (-inf) tidak ditulis ke JSON


def test_tahap_transcribe_menyimpan_audit_di_checkpoint(tmp_path: Path) -> None:
    import json

    ctx = make_ctx(tmp_path, Engines(asr=lambda: FakeAsr(), speech_probe=lambda: FakeProbe()))
    ctx.outputs["diarize"] = {
        "turns": [
            {"start_ms": 0, "end_ms": 3000, "speaker": "SPK_1"},
            {"start_ms": 3300, "end_ms": 3600, "speaker": "SPK_2"},  # < min_chunk_s → dibuang
        ]
    }
    out = asyncio.run(stages.transcribe(ctx))
    assert [a["step"] for a in out["audit"]] == ["short_turn"]
    json.dumps(out, allow_nan=False)  # checkpoint JSON ketat


# ---------- low_confidence (kontrak 2.2) ----------


def _two_turns() -> dict[str, Any]:
    return {
        "turns": [
            {"start_ms": 0, "end_ms": 3000, "speaker": "SPK_1"},
            {"start_ms": 4000, "end_ms": 7000, "speaker": "SPK_2"},
        ]
    }


def test_low_confidence_mati_secara_bawaan(tmp_path: Path) -> None:
    asr = FakeAsr(word_scores={"kata2": 0.2})
    ctx = make_ctx(tmp_path, Engines(asr=lambda: asr))
    assert ctx.config.asr.low_confidence_threshold is None
    ctx.outputs["diarize"] = _two_turns()
    out = asyncio.run(stages.transcribe(ctx))
    assert all("low_confidence" not in s for s in out["segments"])


def test_low_confidence_menandai_kata_di_bawah_ambang(tmp_path: Path) -> None:
    reader = WavReader(meeting_wav(tmp_path))
    asr = FakeAsr(script=["Sistem di Kemendagri, ditutup.", "Oke tiga tim."])
    asr.word_scores = {"Kemendagri": 0.41, "tim": 0.6}
    out = transcribe_chunks(reader, TURNS[:2], CHUNKS, VAD, asr, None, low_confidence_threshold=0.5)
    first, second = out.segments
    assert first.low_confidence == ((10, 20, 0.41),)
    assert first.text_raw[10:20] == "Kemendagri"
    assert second.low_confidence == ()  # diperiksa, tidak ada kata kurang yakin
    assert second.to_dict()["low_confidence"] == []


def test_low_confidence_tidak_dikirim_bila_mesin_tanpa_probabilitas_kata(
    tmp_path: Path,
) -> None:
    reader = WavReader(meeting_wav(tmp_path))
    out = transcribe_chunks(
        reader, TURNS[:1], CHUNKS, VAD, FakeAsr(), None, low_confidence_threshold=0.5
    )
    assert out.segments and all(s.low_confidence is None for s in out.segments)


def test_low_confidence_sampai_ke_ai_result_yang_lolos_skema(tmp_path: Path) -> None:
    import json

    asr = FakeAsr(script=["Sistem di Kemendagri ditutup.", "Tanggal dua lima sudah terbagi."])
    asr.word_scores = {"Kemendagri": 0.41, "lima": 0.29}
    ctx = make_ctx(tmp_path, Engines(asr=lambda: asr, diarizer=lambda: FakeDiarizer(TURNS[:2])))
    asr_cfg = ctx.config.asr.model_copy(update={"low_confidence_threshold": 0.5})
    ctx.config = ctx.config.model_copy(update={"asr": asr_cfg})
    for name in ("diarize", "transcribe", "clean", "segment", "extract", "compose", "validate"):
        ctx.outputs[name] = asyncio.run(getattr(stages, name)(ctx))
        # checkpoint ditulis sebagai JSON lalu dibaca ulang oleh tahap berikutnya
        ctx.outputs[name] = json.loads(json.dumps(ctx.outputs[name]))
    segments = ctx.outputs["validate"]["result"]["segments"]
    marked = {s["text_raw"]: s["low_confidence"] for s in segments}
    assert marked["Sistem di Kemendagri ditutup."] == [{"start": 10, "end": 20, "score": 0.41}]
    assert marked["Tanggal dua lima sudah terbagi."] == [{"start": 12, "end": 16, "score": 0.29}]
    for seg in segments:
        for span in seg["low_confidence"]:
            assert 0 <= span["start"] < span["end"] <= len(seg["text_raw"])


# ---------- opsi uji M4: potongan pendek berdiri sendiri dan hotwords ----------

SHORT_TURNS = [Turn(0, 3000, "A"), Turn(4020, 4470, "B")]  # B 450 ms di wilayah ucapan


def test_potongan_pendek_berdiri_sendiri_disaring_filter_halusinasi(tmp_path: Path) -> None:
    reader = WavReader(meeting_wav(tmp_path))
    merge = CHUNKS.model_copy(update={"short_segments": "merge", "short_standalone": "transcribe"})
    script = ["kalimat pertama", "Terima kasih."]
    # sinyal audio lemah (no_speech_prob tinggi): frasa sopan pada potongan pendek dibuang
    weak = transcribe_chunks(
        reader, SHORT_TURNS, merge, VAD, FakeAsr(script=script, no_speech_prob=0.9), None
    )
    assert [s.text_raw for s in weak.segments] == ["kalimat pertama"]
    assert weak.stats.hallucination_dropped == 1
    # tanpa sinyal lemah: dibiarkan tetapi ditandai untuk ditinjau
    kept = transcribe_chunks(reader, SHORT_TURNS, merge, VAD, FakeAsr(script=script), None)
    assert [(s.speaker, s.text_raw) for s in kept.segments] == [
        ("A", "kalimat pertama"),
        ("B", "Terima kasih."),
    ]
    assert kept.stats.flagged == 1
    # jawaban singkat yang bukan frasa sopan tetap menjadi segmen
    agree = transcribe_chunks(
        reader, SHORT_TURNS, merge, VAD, FakeAsr(script=["kalimat pertama", "Setuju."]), None
    )
    assert [s.text_raw for s in agree.segments] == ["kalimat pertama", "Setuju."]
    default = transcribe_chunks(reader, SHORT_TURNS, CHUNKS, VAD, FakeAsr(script=["x"]), None)
    assert default.stats.short_turns_dropped == 1


def test_hotword_text_tanpa_duplikat_dan_dibatasi() -> None:
    from sinora_ai.pipeline.transcribe import MAX_HOTWORDS_CHARS, hotword_text

    assert hotword_text(None, []) is None
    assert hotword_text(" Brida ", ["brida", "SIGAP", "  daftar  hadir "]) == (
        "Brida SIGAP daftar hadir"
    )
    long = hotword_text(None, [f"istilah{i:03d}" for i in range(200)])
    assert long is not None and len(long) <= MAX_HOTWORDS_CHARS


def test_hotwords_dari_glosarium_bawaan_dan_bisa_dimatikan(tmp_path: Path) -> None:
    asr = FakeAsr()
    ctx = make_ctx(tmp_path, Engines(asr=lambda: asr), glossary=[{"term": "Kemendagri"}])
    ctx.outputs["diarize"] = {"turns": [{"start_ms": 0, "end_ms": 3000, "speaker": "SPK_1"}]}
    assert ctx.config.asr.hotwords_from_glossary  # bawaan sejak 0.3.0 (ADR-002)
    asyncio.run(stages.transcribe(ctx))
    sent = asr.hotwords[0]
    assert sent is not None
    assert sent.startswith("Brida SIGAP")  # glosarium dasar dulu, lalu glosarium job
    assert sent.split()[-1] == "Kemendagri"

    asr.hotwords.clear()
    off = ctx.config.asr.model_copy(update={"hotwords_from_glossary": False})
    ctx.config = ctx.config.model_copy(update={"asr": off})  # candidates/asr_tanpa_hotwords.yaml
    asyncio.run(stages.transcribe(ctx))
    assert asr.hotwords == [None]
