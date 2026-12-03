"""Pra-anotasi (C9.3): draf dari AiResult, lalu dikonversi balik menjadi berkas yang dibaca metrik."""

import json
import sys
from pathlib import Path

import pytest

sys.path.insert(0, str(Path(__file__).resolve().parent.parent / "scripts"))

import pra_anotasi
from metrics import der, seg, wer

FIXTURE = Path(__file__).resolve().parents[2] / "contracts" / "fixtures" / "ai_result.example.json"


@pytest.fixture
def result():
    return json.loads(FIXTURE.read_text(encoding="utf-8"))


def test_waktu():
    assert pra_anotasi.parse_waktu("05:00") == 300_000
    assert pra_anotasi.parse_waktu("1:02:03") == 3_723_000
    assert pra_anotasi.parse_waktu("90.5") == 90_500
    with pytest.raises(ValueError):
        pra_anotasi.parse_waktu("5 menit")


def test_buat_menulis_draf_bukan_berkas_final(result, tmp_path):
    draf = pra_anotasi.buat(result, tmp_path, 0, 10)
    assert {p.name for p in draf.iterdir()} == {"transkrip.txt", "pembicara.txt", "topik.txt", "notula.json", "BACA_DULU.md"}
    assert not any((tmp_path / f).exists() for f in pra_anotasi.FINAL)
    baris = (draf / "pembicara.txt").read_text(encoding="utf-8").splitlines()
    assert len(baris) == sum(1 for s in result["segments"] if s.get("speaker"))
    assert all(len(b.split("\t")) == 3 for b in baris)


def test_pulang_pergi_tanpa_koreksi_cocok_sempurna_dengan_metrik(result, tmp_path):
    pra_anotasi.buat(result, tmp_path, 0, 10)
    pra_anotasi.selesai(tmp_path, "uji_01")

    excerpt = json.loads((tmp_path / "transcript_excerpt.json").read_text(encoding="utf-8"))
    assert wer.evaluate(result, excerpt)["wer"] == pytest.approx(0.0)
    assert der.evaluate(result, tmp_path / "diarization.rttm")["der"] == pytest.approx(0.0)
    topics = json.loads((tmp_path / "topics_ref.json").read_text(encoding="utf-8"))
    hasil = seg.evaluate(result, topics)
    assert hasil["pk"] == pytest.approx(0.0) and hasil["windowdiff"] == pytest.approx(0.0)
    notula = json.loads((tmp_path / "reference_notula.json").read_text(encoding="utf-8"))
    assert [i["id"] for i in notula["items"]] == [i["id"] for i in result["items"]]
    assert len(notula["narrative"]) == len(result["narrative"])


def test_koreksi_audacity_terbaca(result, tmp_path):
    draf = pra_anotasi.buat(result, tmp_path, 0, 10)
    # Ekspor Audacity bisa memuat baris spektral (diawali backslash) dan baris kosong.
    (draf / "transkrip.txt").write_text("0.000\t2.500\tselamat pagi bapak ibu\n\\\t0\t0\n\n3.000\t5.000\tkita mulai\n", encoding="utf-8")
    (draf / "pembicara.txt").write_text("0\t2.5\tKETUA\n3\t5\tSEKRETARIS\n", encoding="utf-8")
    (draf / "topik.txt").write_text("0\t5\tPembukaan\n", encoding="utf-8")
    pra_anotasi.selesai(tmp_path, "uji_02")

    excerpt = json.loads((tmp_path / "transcript_excerpt.json").read_text(encoding="utf-8"))
    assert excerpt == {"start_ms": 0, "end_ms": 5000, "text": "selamat pagi bapak ibu kita mulai"}
    rttm = (tmp_path / "diarization.rttm").read_text(encoding="utf-8").splitlines()
    assert rttm[1] == "SPEAKER uji_02 1 3.000 2.000 <NA> <NA> SEKRETARIS <NA> <NA>"


def test_tidak_menimpa_berkas_final_tanpa_izin(result, tmp_path):
    pra_anotasi.buat(result, tmp_path, 0, 10)
    pra_anotasi.selesai(tmp_path, "uji_03")
    with pytest.raises(FileExistsError):
        pra_anotasi.selesai(tmp_path, "uji_03")
    pra_anotasi.selesai(tmp_path, "uji_03", timpa=True)


def test_label_pembicara_berspasi_ditolak(result, tmp_path):
    draf = pra_anotasi.buat(result, tmp_path, 0, 10)
    (draf / "pembicara.txt").write_text("0\t2\tPak Kabid\n", encoding="utf-8")
    with pytest.raises(ValueError, match="berspasi"):
        pra_anotasi.selesai(tmp_path, "uji_04")


def test_jendela_tanpa_segmen_ditolak(result, tmp_path):
    with pytest.raises(ValueError, match="jendela"):
        pra_anotasi.buat(result, tmp_path, 99 * 3_600_000, 10)


def test_cli(result, tmp_path, capsys):
    src = tmp_path / "hasil.json"
    src.write_text(json.dumps(result), encoding="utf-8")
    ann = tmp_path / "ann"
    assert pra_anotasi.main(["buat", "--result", str(src), "--out", str(ann), "--mulai", "00:00"]) == 0
    assert pra_anotasi.main(["selesai", "--anotasi", str(ann), "--id", "uji 05"]) == 2
    assert "Galat" in capsys.readouterr().err


def test_cli_menerima_checkpoint_stage_validate(result, tmp_path):
    src = tmp_path / "stage_validate.json"
    src.write_text(json.dumps({"stage": "validate", "output": {"result": result, "warnings": []}}), encoding="utf-8")
    assert pra_anotasi.main(["buat", "--result", str(src), "--out", str(tmp_path / "ann")]) == 0
