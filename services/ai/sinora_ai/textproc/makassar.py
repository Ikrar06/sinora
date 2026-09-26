"""Leksikon logat Makassar (bahasa Indonesia dialek Makassar) untuk tahap `clean` dan glosarium.

Sumber: tulisan populer dan kajian tentang partikel dialek Makassar (lihat README). Daftar ini
sengaja konservatif; tambahkan kata hanya bila sudah dipastikan penutur asli di tim.

Kelompok:

- `PARTICLES`: partikel yang boleh dibuang tahap `clean` bila **berdiri sendiri di akhir klausa**
  ("sudah mi.", "iya toh?"), tidak pernah bila menempel ("sudahmi") atau di tengah klausa.
  Penanda 'ya' di akhir kalimat hanya dikenali dalam bentuk `di'` (dengan apostrof), sehingga kata
  depan "di" tidak pernah dibuang, termasuk "di, eh, ruang rapat".
- `KEPT_PARTICLES`: partikel yang **tidak dibuang** karena bisa berfungsi sebagai penanya atau
  sapaan (ka, ko, ta) atau partikel baku (kah). Keputusan penutur asli di tim (B).
- `CLITICS`: semua partikel tanpa apostrof, untuk mengenali akhiran yang menempel pada kata
  ("Makassarji", "Gowapi") di `facts` dan `dates`.
- `INTERJECTIONS`: seruan dan jawaban bermakna (iye, iyo, tawwa, kodong, ededeh). Tidak dibuang
  karena membawa makna (setuju, kagum, iba, mengeluh) dan bisa dikutip sebagai bukti.
- `ADDRESS_TERMS`: sapaan khas (daeng, ammak) yang tidak boleh dikoreksi menjadi istilah glosarium.
"""

from __future__ import annotations

# partikel -> makna singkat (untuk dokumentasi dan audit)
PARTICLE_MEANINGS: dict[str, str] = {
    "mi": "penegas; 'sudah' (perfektif); perintah atau izin",
    "ji": "penegas; 'saja', 'hanya', 'kok'",
    "pi": "'nanti', 'belum' (futur, syarat)",
    "ki": "penegas sopan (dari 'kita'); pertanyaan halus",
    "ta": "penegas/kepemilikan sopan (dari 'kita')",
    "ko": "sapaan akrab 'kamu'; perintah",
    "ka": "penegas diri 'saya'; penanya",
    "mo": "'saja', '-lah'",
    "di'": "penegas 'ya' di akhir kalimat; hanya dengan apostrof, bukan kata depan di",
    "toh": "'kan'",
    "kah": "penanya",
    "pale": "'kalau begitu'",
    "ple": "'kalau begitu' (bentuk singkat pale)",
    "jki": "penegas sopan 'kan', 'ya' (ji + ki)",
    "jaki": "ji + ki",
    "jako": "ji + ko",
    "meki": "ajakan atau perintah sopan (mi + ki)",
    "maki": "ajakan atau perintah sopan (mi + ki)",
    "mako": "perintah akrab (mi + ko)",
    "moko": "perintah akrab (mo + ko)",
    "piki": "pi + ki",
    "tongji": "'juga kok'",
    "tonji": "'juga kok'",
    "tommi": "'juga sudah'",
    "mami": "'saja sudah', penegas (mi + penegas)",
}
# Tidak dibuang: bisa berfungsi sebagai penanya atau sapaan ("ka?" = "apa?"), atau partikel baku.
KEPT_PARTICLES: frozenset[str] = frozenset({"ka", "ko", "ta", "kah"})
PARTICLES: frozenset[str] = frozenset(PARTICLE_MEANINGS) - KEPT_PARTICLES
CLITICS: frozenset[str] = frozenset(p.rstrip("'") for p in PARTICLE_MEANINGS)

INTERJECTIONS: frozenset[str] = frozenset(
    {"iye", "iyo", "iya", "tawwa", "kodong", "ededeh", "ededede", "adede", "adedeh"}
)

ADDRESS_TERMS: frozenset[str] = frozenset({"daeng", "karaeng", "ammak", "puang"})

# Kata pengisi (bukan logat) yang dibuang di mana pun posisinya. "anu" sengaja tidak termasuk
# karena kadang menggantikan kata yang dimaksud.
FILLERS: frozenset[str] = frozenset(
    {
        "e", "ee", "eee", "eh", "ehm", "em", "emm", "hm", "hmm", "hmmm", "mm", "mmm",
        "um", "umm", "uh", "uhm",
    }
)  # fmt: skip

ALL_DIALECT_WORDS: frozenset[str] = CLITICS | INTERJECTIONS | ADDRESS_TERMS
