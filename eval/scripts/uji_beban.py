"""Uji beban web (KNF-15, dengan ambang KNF-11): N pengguna aktif bersamaan.

Setiap pengguna maya masuk dengan sesinya sendiri, lalu berulang membuka halaman acak dari
daftar sesuai perannya dengan jeda berpikir. Waktu diukur dari permintaan dikirim sampai seluruh
badan respons diterima. Jalankan saat layanan AI sedang memproses rekaman agar sesuai KNF-15.

Pemakaian (butuh httpx dari eval/requirements.txt, atau dari services/ai: `uv run python ../../eval/scripts/uji_beban.py`):
  uji_beban.py --base http://127.0.0.1:8000 --rapat ID1,ID2 --rapat-admin ID3 \
      --akun notulis@sinora.test,admin@sinora.test,pimpinan@sinora.test --detik 600 --out hasil.json
Kata sandi akun dibaca dari variabel SINORA_UJI_PASSWORD (bawaan akun demo: "password").
"""

from __future__ import annotations

import argparse
import json
import os
import random
import re
import statistics
import threading
import time
from typing import Any

AMBANG_DETIK = 2.0


def halaman_per_peran(rapat: list[str], rapat_admin: list[str]) -> dict[str, list[str]]:
    notulis = ["/dashboard", "/pemberitahuan"]
    for r in rapat:
        notulis += [
            f"/meetings/{r}",
            f"/meetings/{r}/editor",
            f"/meetings/{r}/versi",
            f"/meetings/{r}/speakers",
        ]
    admin = [
        "/dashboard",
        "/admin/users",
        "/admin/glossary",
        "/admin/settings",
        "/admin/api-tokens",
    ]
    admin += [f"/meetings/{r}" for r in rapat_admin]
    return {
        "notulis": notulis,
        "admin": admin,
        "pimpinan": ["/dashboard", "/pemberitahuan"],
    }


def kelompok(url: str) -> str:
    """Nama halaman tanpa ID rapat, misalnya /meetings/X/editor -> rapat/editor."""
    bagian = url.strip("/").split("/")
    if bagian[0] == "meetings":
        return "rapat" if len(bagian) == 2 else f"rapat/{bagian[2]}"
    return url


def persentil(nilai: list[float], p: float) -> float:
    urut = sorted(nilai)
    return urut[round(p * (len(urut) - 1))]


def ringkas(
    hasil: list[dict[str, Any]], ambang: float = AMBANG_DETIK
) -> dict[str, Any]:
    if not hasil:
        raise ValueError("tidak ada permintaan yang tercatat")
    detik = [h["detik"] for h in hasil]
    gagal = [h for h in hasil if h["status"] != 200]
    per_halaman: dict[str, list[float]] = {}
    for h in hasil:
        per_halaman.setdefault(kelompok(h["url"]), []).append(h["detik"])
    return {
        # Utas yang gagal login mati tanpa mencatat apa pun; jumlah ini membuktikan berapa
        # pengguna yang benar-benar aktif.
        "vu_aktif": len({h["vu"] for h in hasil}),
        "permintaan": len(hasil),
        "gagal": len(gagal),
        "status_gagal": sorted({h["status"] for h in gagal}),
        "p50": round(statistics.median(detik), 3),
        "p95": round(persentil(detik, 0.95), 3),
        "maks": round(max(detik), 3),
        "persen_dalam_ambang": round(
            100 * sum(d <= ambang for d in detik) / len(detik), 2
        ),
        "p95_per_halaman": {
            k: round(persentil(v, 0.95), 3) for k, v in sorted(per_halaman.items())
        },
    }


def main() -> None:
    import httpx  # hanya untuk menjalankan uji; ringkasan dan tes tidak membutuhkannya

    ap = argparse.ArgumentParser()
    ap.add_argument("--base", default="http://127.0.0.1:8000")
    ap.add_argument(
        "--rapat", required=True, help="ID rapat milik notulis, dipisah koma"
    )
    ap.add_argument(
        "--rapat-admin", default="", help="ID rapat yang dibuka admin, dipisah koma"
    )
    ap.add_argument(
        "--akun", default="notulis@sinora.test,admin@sinora.test,pimpinan@sinora.test"
    )
    ap.add_argument("--vu", type=int, default=10)
    ap.add_argument("--detik", type=int, default=600)
    ap.add_argument("--jeda", default="1,3", help="jeda berpikir min,maks dalam detik")
    ap.add_argument("--out", required=True)
    a = ap.parse_args()

    jmin, jmax = (float(x) for x in a.jeda.split(","))
    halaman = halaman_per_peran(
        a.rapat.split(","), [r for r in a.rapat_admin.split(",") if r]
    )
    notulis, admin, pimpinan = a.akun.split(",")
    # Komposisi 10 pengguna: 4 notulis, 3 admin, 3 pimpinan (sesi terpisah).
    akun = (
        [(notulis, "notulis")] * 4
        + [(admin, "admin")] * 3
        + [(pimpinan, "pimpinan")] * 3
    )
    sandi = os.environ.get("SINORA_UJI_PASSWORD", "password")

    hasil: list[dict[str, Any]] = []
    kunci = threading.Lock()
    mulai = time.time() + 5

    def pengguna(i: int) -> None:
        email, peran = akun[i % len(akun)]
        with httpx.Client(base_url=a.base, follow_redirects=False, timeout=30) as c:
            r = c.get("/login")
            cocok = re.search(r'name="_token" value="([^"]+)"', r.text)
            assert cocok, "token CSRF tidak ditemukan di halaman login"
            r = c.post(
                "/login",
                data={"_token": cocok.group(1), "email": email, "password": sandi},
            )
            assert r.status_code in (302, 303) and "/login" not in r.headers.get(
                "location", ""
            ), email
            time.sleep(max(0.0, mulai - time.time()))
            while time.time() < mulai + a.detik:
                url = random.choice(halaman[peran])
                t0 = time.perf_counter()
                r = c.get(url)
                dt = time.perf_counter() - t0
                with kunci:
                    hasil.append(
                        {"vu": i, "url": url, "status": r.status_code, "detik": dt}
                    )
                time.sleep(random.uniform(jmin, jmax))

    utas = [threading.Thread(target=pengguna, args=(i,)) for i in range(a.vu)]
    for t in utas:
        t.start()
        time.sleep(0.3)  # login berurutan agar tidak terkena batas percobaan masuk
    for t in utas:
        t.join()

    r = ringkas(hasil)
    with open(a.out, "w", encoding="utf-8") as f:
        json.dump({"ringkas": r, "hasil": hasil}, f, indent=1)
    print(json.dumps(r, indent=1))
    if r["vu_aktif"] < a.vu:
        raise SystemExit(
            f"Hanya {r['vu_aktif']} dari {a.vu} pengguna aktif (login gagal atau kena "
            "batas percobaan masuk); hasil tidak sah untuk KNF-15."
        )


if __name__ == "__main__":
    main()
