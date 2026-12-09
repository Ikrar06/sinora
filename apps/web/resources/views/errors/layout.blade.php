{{--
    Halaman galat bermerek SINORA. Sengaja berdiri sendiri: CSS ditanam (tanpa Vite) dan tanpa
    kueri basis data, supaya tetap tampil saat aset, basis data, atau sesi bermasalah (500, 503).
--}}
@php
    $masuk = false;
    try {
        $masuk = auth()->check();
    } catch (\Throwable) {
        // Sesi atau basis data tidak tersedia; anggap belum masuk.
    }
    $tujuan = $masuk ? url('/dashboard') : url('/login');
    $labelTujuan = $masuk ? 'Ke dasbor' : 'Ke halaman masuk';
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>{{ $kode }} {{ $judul }} - {{ config('app.name', 'SINORA') }}</title>
    <link rel="icon" href="/favicon.ico" sizes="any">
    <link rel="icon" href="/favicon.svg" type="image/svg+xml">
    <style>
        :root { --bg:#f4f5f7; --card:#fff; --ink:#1f2933; --muted:#616e7c; --line:#e4e7eb; --accent:#7a2222; --accent-ink:#7a2222; --on-accent:#fff; }
        @media (prefers-color-scheme: dark) {
            :root { --bg:#111418; --card:#1b1f24; --ink:#e6e8eb; --muted:#9aa5b1; --line:#2c323a; --accent:#a64040; --accent-ink:#f0a8a8; --on-accent:#fff; }
        }
        :root { color-scheme: light dark; }
        * { box-sizing: border-box; }
        body { margin:0; min-height:100vh; display:flex; align-items:center; justify-content:center; padding:24px 16px; background:var(--bg); color:var(--ink);
            font:16px/1.55 Inter, system-ui, -apple-system, "Segoe UI", Roboto, sans-serif; -webkit-font-smoothing:antialiased; }
        main { width:100%; max-width:520px; background:var(--card); border:1px solid var(--line); border-radius:20px; overflow:hidden;
            box-shadow:0 24px 48px -28px rgb(31 41 51 / .35); }
        /* Kepala bergradasi seperti halaman verifikasi dan ikon SINORA. */
        header { position:relative; overflow:hidden; display:flex; align-items:center; justify-content:space-between; gap:16px; padding:22px 24px; color:#fff;
            background: radial-gradient(120% 90% at 100% 100%, rgb(194 72 76 / .55), transparent 60%), linear-gradient(135deg, #1f0505 0%, #4a0f12 50%, #7a2222 100%); }
        header::before { content:""; position:absolute; inset:0 0 auto; height:50%; background:linear-gradient(180deg, rgb(255 255 255 / .10), transparent); pointer-events:none; }
        .merek { position:relative; display:flex; align-items:center; gap:12px; font-weight:700; letter-spacing:.04em; }
        .merek img { width:40px; height:40px; filter: drop-shadow(0 6px 16px rgb(255 106 111 / .35)); }
        .kode { position:relative; font-size:56px; line-height:1; font-weight:800; letter-spacing:-.04em; color:rgb(255 255 255 / .9); font-variant-numeric:tabular-nums; }
        .isi { padding:28px 24px 24px; }
        h1 { font-size:22px; line-height:1.3; margin:0 0 8px; letter-spacing:-.01em; text-wrap:balance; }
        p { margin:0; color:var(--muted); text-wrap:pretty; }
        .aksi { display:flex; flex-wrap:wrap; gap:10px; margin-top:24px; }
        .tombol { display:inline-flex; align-items:center; justify-content:center; min-height:44px; padding:0 18px; border-radius:10px; font-weight:600; font-size:15px;
            text-decoration:none; border:1px solid var(--line); color:var(--ink); background:transparent; cursor:pointer; font-family:inherit; }
        .tombol:hover { border-color:var(--accent); color:var(--accent-ink); }
        .tombol.utama { background:linear-gradient(135deg, #661b1b, var(--accent) 60%, #8f2f2f); border-color:transparent; color:var(--on-accent); }
        .tombol.utama:hover { color:var(--on-accent); filter:brightness(1.08); }
        .tombol:focus-visible { outline:2px solid var(--accent); outline-offset:2px; }
        .sr-only { position:absolute; width:1px; height:1px; overflow:hidden; clip:rect(0 0 0 0); white-space:nowrap; }
        footer { padding:14px 24px; border-top:1px solid var(--line); color:var(--muted); font-size:13px; }
    </style>
</head>
<body>
    <main>
        <header>
            <span class="merek"><img src="/favicon.svg" alt="" width="40" height="40">{{ config('app.name', 'SINORA') }}</span>
            <span class="kode" aria-hidden="true">{{ $kode }}</span>
        </header>
        <div class="isi">
            <h1><span class="sr-only">Galat {{ $kode }}: </span>{{ $judul }}</h1>
            <p>{{ $pesan }}</p>
            <div class="aksi">
                @if ($muatUlang ?? false)
                    <a class="tombol utama" href="{{ url()->current() }}">Muat ulang halaman</a>
                    <a class="tombol" href="{{ $tujuan }}">{{ $labelTujuan }}</a>
                @else
                    <a class="tombol utama" href="{{ $tujuan }}">{{ $labelTujuan }}</a>
                    <button type="button" class="tombol" onclick="history.length > 1 ? history.back() : (location.href = '{{ $tujuan }}')">Kembali</button>
                @endif
            </div>
        </div>
        <footer>{{ $catatan ?? 'Bila masalah berlanjut, hubungi administrator SINORA di instansi Anda.' }}</footer>
    </main>
</body>
</html>
