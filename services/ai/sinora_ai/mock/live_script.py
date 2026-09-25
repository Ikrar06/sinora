"""Naskah tetap untuk WebSocket live mock: (teks final, durasi ms)."""

from __future__ import annotations

SCRIPT: tuple[tuple[str, int], ...] = (
    ("Baik, bapak ibu sekalian, rapat kita mulai.", 4000),
    ("Agenda pertama verifikasi berkas inovasi yang sudah masuk.", 5000),
    ("Berkas yang masuk sudah seratus tujuh puluh empat.", 4500),
    ("Bagaimana kalau tenggatnya diperpanjang seminggu, Pak?", 5000),
    ("Kita tetap Jumat tanggal dua Oktober.", 3500),
    ("Baik, terima kasih, rapat kita tutup.", 3000),
)


def partial_of(text: str) -> str:
    """Potongan awal kalimat sebagai pratinjau partial."""
    words = text.split()
    return " ".join(words[: max(1, len(words) // 2)])
