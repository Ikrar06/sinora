import json
import math
import sys
from pathlib import Path

import pytest

sys.path.insert(0, str(Path(__file__).resolve().parent.parent / "scripts"))

import report
from metrics import der, items, quality, seg, wer
from metrics.text import normalize

ROOT = Path(__file__).resolve().parents[2]
AI_RESULT = ROOT / "contracts" / "fixtures" / "ai_result.example.json"


def seg_(i, start, end, text, speaker="SPK_1", clean=None):
    return {"id": i, "start_ms": start, "end_ms": end, "speaker": speaker, "text_raw": text, "text_clean": clean or text}


def test_normalize():
    assert normalize("  Rapat DIBUKA, pukul 09.00!  E-mail ") == "rapat dibuka pukul 09 00 e mail"


def test_wer_cer_and_window():
    result = {"segments": [seg_(1, 0, 1000, "selamat pagi semua"), seg_(2, 1000, 2000, "rapat kita mulai"),
                           seg_(3, 9000, 9500, "di luar potongan")]}
    hyp = wer.hypothesis_text(result, 0, 2500)
    assert hyp == "selamat pagi semua rapat kita mulai"
    scores = wer.wer_cer("Selamat pagi semua, rapat kita mulai.", hyp)
    assert scores["wer"] == 0 and scores["cer"] == 0
    scores = wer.wer_cer("selamat pagi semua rapat kita mulai", "selamat pagi rapat kita mulai sekarang")
    assert scores["deletions"] == 1 and scores["insertions"] == 1
    assert scores["wer"] == pytest.approx(2 / 6)
    with pytest.raises(ValueError):
        wer.wer_cer("...", "apa saja")


def test_der_perfect_and_confused(tmp_path):
    rttm = tmp_path / "ref.rttm"
    rttm.write_text("SPEAKER r 1 0.0 10.0 <NA> <NA> A <NA> <NA>\nSPEAKER r 1 10.0 10.0 <NA> <NA> B <NA> <NA>\n")
    same = {"segments": [seg_(1, 0, 10000, "x", "SPK_1"), seg_(2, 10000, 20000, "y", "SPK_2")]}
    assert der.evaluate(same, rttm)["der"] == pytest.approx(0.0)
    one_speaker = {"segments": [seg_(1, 0, 20000, "x", "SPK_1")]}
    assert der.evaluate(one_speaker, rttm)["confusion"] > 0.4


def test_segmentation_pk_windowdiff():
    result = {"segments": [seg_(i, i * 1000, i * 1000 + 900, "t") for i in range(1, 21)],
              "topics": [{"start_ms": 1000}, {"start_ms": 11000}]}
    exact = seg.evaluate(result, [{"start_ms": 0}, {"start_ms": 11000}])
    assert exact["pk"] == 0 and exact["windowdiff"] == 0 and exact["topik_acuan"] == 2
    shifted = seg.evaluate(result, [{"start_ms": 0}, {"start_ms": 16000}])
    assert shifted["pk"] > 0


def test_items_matching_csv_and_recall(tmp_path):
    reference = [
        {"id": "R1", "section": "keputusan", "text": "Verifikasi selesai paling lambat Jumat 9 Oktober 2026"},
        {"id": "R2", "section": "tindak_lanjut", "text": "Staf verifikasi menyiapkan daftar 31 berkas belum lengkap"},
        {"id": "R3", "section": "usulan", "text": "Perpanjangan tenggat satu minggu"},
    ]
    hypothesis = [
        {"id": "I1", "section": "keputusan", "text": "Verifikasi berkas diselesaikan paling lambat Jumat, 9 Oktober 2026."},
        {"id": "I2", "section": "pokok_pembahasan", "text": "Pembahasan jumlah berkas"},
    ]
    rows = items.match(reference, hypothesis)
    assert [r["ref_id"] for r in rows] == ["R1", "R2"]  # usulan tidak dihitung recall KNF-20
    assert rows[0]["hyp_id"] == "I1" and rows[0]["kandidat"] == "ya"
    assert rows[1]["kandidat"] == "tidak"
    provisional = items.recall(rows)
    assert provisional["final"] == 0 and provisional["recall_total"] == 0.5

    path = tmp_path / "items.csv"
    items.write_csv(rows, path)
    saved = items.read_csv(path)
    saved[0]["konfirmasi"], saved[1]["konfirmasi"] = "ya", "ya"
    final = items.recall(saved)
    assert final["final"] == 1 and final["recall_total"] == 1.0 and final["recall_tindak_lanjut"] == 1.0


def test_similarity_bounds():
    assert items.similarity("rapat ditutup", "Rapat ditutup.") == pytest.approx(1.0)
    assert items.similarity("", "apa") == 0.0


def test_evidence_and_narrative_quality():
    segments = [seg_(1, 0, 1000, "rapat dibuka oleh kepala bidang"), seg_(2, 2000, 3000, "berkas yang masuk seratus tujuh puluh empat"),
                seg_(3, 4000, 5000, "rapat ditutup")]
    result = {
        "segments": segments,
        "items": [
            {"id": "I1", "evidence": [{"segment_id": 2, "quote": "berkas yang masuk"}], "flagged": False},
            {"id": "I2", "evidence": [{"segment_id": 99, "quote": "tidak ada"}], "flagged": True},
            {"id": "I3", "evidence": [{"segment_id": 1, "quote": "kutipan karangan"}], "flagged": False},
        ],
        "narrative": [
            {"no": 1, "text": "Rapat dibuka oleh Kepala Bidang.", "evidence": [{"segment_id": 1, "quote": "rapat dibuka"}], "flagged": False},
            {"no": 2, "text": "SPK_1 menyampaikan berkas berjumlah 174 dari Dinas Kesehatan.", "evidence": [{"segment_id": 2, "quote": "berkas yang masuk"}], "flagged": False},
        ],
        "timings_ms": {"transcribe": 60000, "extract": 60000},
        "audio": {"duration_ms": 600000},
    }
    ev = quality.evidence_stats(result)
    assert ev["entri"] == 5 and ev["pelanggaran_bukti"] == 1 and ev["bertanda"] == pytest.approx(0.2)
    nar = quality.narrative_stats(result)
    assert nar["kronologis"] == 1.0 and nar["cakupan_segmen"] == pytest.approx(2 / 3)
    candidates = quality.new_fact_candidates(result["narrative"][1], {s["id"]: s for s in segments})
    assert "174" in candidates and "Dinas Kesehatan" in candidates
    perf = quality.performance(result)
    assert perf["proses_per_60_menit"] == pytest.approx(12.0)


def test_report_end_to_end_with_contract_fixture(tmp_path):
    result = json.loads(AI_RESULT.read_text(encoding="utf-8"))
    ann = tmp_path / "sim01"
    ann.mkdir()
    first, last = result["segments"][0], result["segments"][4]
    text = " ".join(s["text_raw"] for s in result["segments"][:5])
    (ann / "transcript_excerpt.json").write_text(json.dumps({"start_ms": first["start_ms"], "end_ms": last["end_ms"], "text": text}))
    (ann / "topics_ref.json").write_text(json.dumps([{"start_ms": t["start_ms"]} for t in result["topics"]]))
    (ann / "reference_notula.json").write_text(json.dumps({"items": [
        {"id": f"R{i}", "section": it["section"], "text": it["text"]} for i, it in enumerate(result["items"])
        if it["section"] in ("keputusan", "tindak_lanjut")]}))
    res_path = tmp_path / "hasil.json"
    res_path.write_text(json.dumps(result))
    out_dir = tmp_path / "results"

    assert report.main(["--result", str(res_path), "--annotations", str(ann), "--config", "uji", "--out-dir", str(out_dir)]) == 0

    md = next(out_dir.glob("*_sim01_uji.md")).read_text(encoding="utf-8")
    assert "Transkripsi (KNF-19)" in md and "| wer | 0 | <= 0,20 ✅ |" in md
    assert "Keputusan dan tindak lanjut (KNF-20)" in md and "sementara" in md
    assert (out_dir / "sim01_items.csv").exists()
    sections = report.compute(result, ann, "sim01", out_dir / "sim01_items.csv", out_dir)
    assert not math.isnan(sections["Segmentasi topik"]["pk"])
