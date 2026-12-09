import sys
from pathlib import Path

import pytest

sys.path.insert(0, str(Path(__file__).resolve().parents[1] / "scripts"))

from uji_beban import halaman_per_peran, kelompok, ringkas


def h(url: str, detik: float, status: int = 200) -> dict:
    return {"vu": 0, "url": url, "status": status, "detik": detik}


def test_kelompok_menghapus_id_rapat():
    assert kelompok("/meetings/01ABC") == "rapat"
    assert kelompok("/meetings/01ABC/editor") == "rapat/editor"
    assert kelompok("/admin/users") == "/admin/users"


def test_ringkas_menghitung_persentil_gagal_dan_ambang():
    hasil = [h("/dashboard", 0.1)] * 18 + [
        h("/meetings/X/editor", 2.5),
        h("/dashboard", 0.2, status=500),
    ]
    r = ringkas(hasil)
    assert r["permintaan"] == 20
    assert r["gagal"] == 1 and r["status_gagal"] == [500]
    assert r["p50"] == 0.1
    assert r["maks"] == 2.5
    assert r["persen_dalam_ambang"] == 95.0
    assert r["p95_per_halaman"]["rapat/editor"] == 2.5


def test_ringkas_menolak_hasil_kosong():
    with pytest.raises(ValueError):
        ringkas([])


def test_halaman_per_peran_memuat_halaman_rapat():
    hal = halaman_per_peran(["R1"], ["R2"])
    assert "/meetings/R1/editor" in hal["notulis"]
    assert "/meetings/R2" in hal["admin"]
    assert hal["pimpinan"] == ["/dashboard", "/pemberitahuan"]


def test_ringkas_menghitung_vu_aktif():
    hasil = [
        {"vu": 0, "url": "/dashboard", "status": 200, "detik": 0.1},
        {"vu": 0, "url": "/dashboard", "status": 200, "detik": 0.1},
        {"vu": 2, "url": "/dashboard", "status": 200, "detik": 0.1},
    ]
    assert ringkas(hasil)["vu_aktif"] == 2
