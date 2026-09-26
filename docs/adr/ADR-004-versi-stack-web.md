# ADR-004: Versi stack web (Laravel 13, Livewire 4, starter kit resmi)

- **Status:** Diusulkan (scaffold PR #11); disahkan di rapat mingguan
- **Tanggal:** 26 September 2026
- **Pengambil keputusan:** A (usulan), B, C
- **Kebutuhan terkait:** BT-01, KF-01, KF-02, KNF-02, KNF-05, KNF-23, KNF-28; IS-09, IS-13
- **Mengganti sebagian:** ADR-001 (baris "Laravel + Livewire 3 + Alpine.js + Tailwind") dan B4 panduan peran

> Disusun C dari commit scaffold `3ce4467` dan `apps/web/composer.json`. Draf ADR-004 milik A belum di-commit; bagian bertanda **[A]** dilengkapi atau diselaraskan dengan draf tersebut sebelum status menjadi Diterima.

## Konteks

ADR-001 dan B4 menulis "Laravel versi stabil terbaru, Livewire 3". Saat scaffold (Pekan 2), starter kit resmi Laravel untuk Livewire memasang **Laravel 13 dan Livewire 4** beserta Flux dan Fortify. Web juga harus kompatibel shared hosting (ADR-003): PHP dan MySQL saja, tanpa Node di server, dan versi PHP hosting Brida belum dipastikan (IS-09). Mitra ingin dapat mengintegrasikan sendiri modul SINORA ke SIGAP yang juga berbasis Laravel (IS-13).

## Pilihan yang dipertimbangkan

1. **Starter kit resmi Livewire terbaru** (Laravel 13, Livewire 4, Flux, Fortify).
2. **Laravel 12 + Livewire 3** sesuai tulisan ADR-001, dirakit manual tanpa starter kit terbaru.
3. **Laravel + Blade polos** tanpa Livewire.

[A] Alasan menolak pilihan 2 dan 3 (misalnya dukungan jangka panjang, kesesuaian dengan SIGAP, biaya menurunkan versi starter kit).

## Keputusan

Pilihan 1.

| Komponen | Versi / pilihan | Catatan |
|---|---|---|
| PHP | `^8.3`, `config.platform.php` dikunci `8.3.99` | Dependensi tidak boleh menuntut PHP > 8.3 sampai IS-09 terjawab |
| Framework | `laravel/framework ^13.17` | |
| UI | `livewire/livewire ^4.1`, `livewire/flux ^2.13` (tier gratis), `livewire/blaze ^1.0`, Alpine.js (bawaan Livewire) | Komponen Flux Pro tidak dipakai |
| Aset | Tailwind CSS 4, Vite 8, `laravel-vite-plugin ^3.1` | Dibangun sebelum rilis; tidak ada Node di host (ADR-003) |
| Autentikasi | `laravel/fortify ^1.37` | Registrasi mandiri, verifikasi email, dan passkey **dimatikan**; akun dibuat Administrator (KF-19); 2FA tetap tersedia |
| Kualitas | Pest 4, Pint, Larastan 3 level 6 | KNF-28 |
| Driver | Queue, cache, dan sesi `database`; `SESSION_LIFETIME=30`; `APP_LOCALE=id` | ADR-003, KNF-05, KNF-23 |

Keputusan ADR-001 lain tetap berlaku sejauh tidak diganti ADR-002 dan ADR-003.

## Konsekuensi

**Positif**
- Scaffold resmi yang terawat: auth, pengaturan profil, dan 2FA siap pakai dengan tes bawaan.
- Seluruh dependensi berjalan di PHP 8.3 tanpa ekstensi khusus, sesuai profil `shared-hosting-like`.

**Negatif dan risiko**
- Livewire 4 dan Flux 2 lebih baru daripada sebagian besar contoh dan dokumentasi komunitas; panduan dan aturan Claude harus menulis versi yang benar agar kode yang dihasilkan tidak memakai API Livewire 3.
- SIGAP mungkin memakai Laravel atau Livewire versi lebih lama (IS-13); pemindahan modul ke SIGAP bisa butuh penyesuaian. Logika domain dijaga di `app/Domain/Notulensi/` agar tidak bergantung pada Livewire.
- Bila hosting Brida hanya menyediakan PHP < 8.3, keputusan ini harus ditinjau ulang (IS-09).

**Dipantau**
- `ci-web` dan profil `shared-hosting-like` lulus dengan PHP 8.3.
- Jawaban IS-09 (versi PHP hosting) dan IS-13 (versi Laravel SIGAP).
