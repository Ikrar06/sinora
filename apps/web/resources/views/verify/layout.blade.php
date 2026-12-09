@php($instansi = \App\Support\Settings::get('instansi.nama'))
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>Verifikasi Dokumen - {{ config('app.name', 'SINORA') }}</title>
    <link rel="icon" href="/favicon.ico" sizes="any">
    <link rel="icon" href="/favicon.svg" type="image/svg+xml">
    <link rel="icon" href="/favicon-32.png" type="image/png" sizes="32x32">
    <link rel="apple-touch-icon" href="/apple-touch-icon.png">
    <style>
        :root { --bg:#f4f5f7; --card:#fff; --ink:#1f2933; --muted:#616e7c; --line:#e4e7eb; --ok:#0f7b45; --ok-bg:#e3f6ec; --bad:#b42318; --bad-bg:#fdecea; --warn:#8a5a00; --warn-bg:#fff4d6; --accent:#7a2222; --on-accent:#fff; }
        @media (prefers-color-scheme: dark) {
            :root { --bg:#111418; --card:#1b1f24; --ink:#e6e8eb; --muted:#9aa5b1; --line:#2c323a; --ok:#5fd39a; --ok-bg:#12321f; --bad:#ff8a80; --bad-bg:#3a1714; --warn:#f5c451; --warn-bg:#362a0c; --accent:#a64040; --on-accent:#fff; }
        }
        :root { color-scheme: light dark; }
        * { box-sizing: border-box; }
        body { margin:0; background:var(--bg); color:var(--ink); font:16px/1.5 system-ui, -apple-system, "Segoe UI", Roboto, sans-serif; }
        main { max-width:560px; margin:0 auto; padding:24px 16px 48px; }
        /* Kepala bergradasi mengikuti ikon SINORA (maroon gelap, kilau kaca, glow merah muda). */
        header { position:relative; overflow:hidden; display:flex; align-items:center; gap:14px; margin-bottom:20px; padding:20px; border-radius:16px; color:#fff;
            background: radial-gradient(120% 90% at 100% 100%, rgb(194 72 76 / .55), transparent 60%), linear-gradient(135deg, #1f0505 0%, #4a0f12 50%, #7a2222 100%);
            box-shadow: inset 0 1px 0 rgb(255 255 255 / .14), 0 12px 30px -14px rgb(74 15 18 / .7); }
        header::before { content:""; position:absolute; inset:0 0 auto; height:50%; background:linear-gradient(180deg, rgb(255 255 255 / .10), transparent); pointer-events:none; }
        header img { width:52px; height:52px; flex:none; filter: drop-shadow(0 6px 16px rgb(255 106 111 / .35)); }
        header .app { font-weight:700; letter-spacing:.04em; font-size:18px; }
        header .org { color:#f0d1d1; font-size:14px; }
        header .judul { color:#fff; opacity:.85; font-size:13px; margin-top:2px; }
        .card { background:var(--card); border:1px solid var(--line); border-radius:12px; padding:20px; margin-bottom:16px; }
        h1 { font-size:22px; font-weight:700; letter-spacing:-.01em; margin:0 0 4px; }
        /* Lambang terdaftar: perisai bercentang di samping judul. */
        .terdaftar { display:flex; align-items:center; gap:14px; }
        .terdaftar svg { flex:none; width:52px; height:52px; padding:12px; border-radius:14px; color:var(--ok); background:var(--ok-bg); }
        .terdaftar h1 { margin:6px 0 0; }
        .kode { margin-top:14px; padding:10px 12px; border-radius:10px; background:var(--bg); color:var(--muted); font-size:14px; }
        .kode code { color:var(--ink); font-size:15px; font-weight:700; }
        h2 { font-size:16px; margin:0 0 12px; }
        .muted { color:var(--muted); font-size:14px; }
        dl { margin:16px 0 0; display:grid; grid-template-columns:1fr; gap:12px; }
        dt { color:var(--muted); font-size:13px; }
        dd { margin:2px 0 0; font-weight:600; overflow-wrap:anywhere; }
        ul.signers { list-style:none; padding:0; margin:4px 0 0; }
        ul.signers li { padding:6px 0; border-top:1px solid var(--line); }
        ul.signers li:first-child { border-top:0; }
        .badge { display:inline-block; padding:4px 10px; border-radius:999px; font-size:13px; font-weight:600; background:var(--ok-bg); color:var(--ok); }
        .notice { position:relative; border-radius:12px; padding:14px 16px 14px 58px; margin-bottom:16px; font-weight:700; font-size:17px; }
        .notice::before { position:absolute; left:16px; top:14px; width:28px; height:28px; border-radius:999px; display:grid; place-items:center; font-size:16px; color:#fff; }
        .notice.ok::before { content:"\2713"; background:var(--ok); }
        .notice.bad::before { content:"\2715"; background:var(--bad); }
        .notice.warn { padding-left:16px; }
        .notice.ok { background:var(--ok-bg); color:var(--ok); }
        .notice.bad { background:var(--bad-bg); color:var(--bad); }
        .notice.warn { background:var(--warn-bg); color:var(--warn); font-weight:500; }
        .notice small { display:block; font-weight:400; margin-top:2px; }
        .pilih-berkas { position:relative; display:flex; align-items:center; gap:12px; margin-top:6px; padding:14px; border:1.5px dashed var(--line); border-radius:10px; cursor:pointer; color:var(--accent); }
        .pilih-berkas:hover, .pilih-berkas:focus-within { border-color:var(--accent); background:color-mix(in srgb, var(--accent) 6%, transparent); }
        .pilih-berkas:focus-within { outline:2px solid var(--accent); outline-offset:2px; }
        .pilih-berkas svg { flex:none; }
        .pilih-berkas > span { display:flex; flex-direction:column; min-width:0; }
        .pilih-berkas strong { color:var(--ink); font-size:15px; }
        .pilih-berkas .muted { overflow:hidden; text-overflow:ellipsis; white-space:nowrap; }
        /* Input asli disembunyikan secara visual, tetap bisa difokus dan tetap divalidasi `required`. */
        .pilih-berkas input[type=file] { position:absolute; inset:0; width:100%; height:100%; opacity:0; cursor:pointer; }
        button { margin-top:12px; width:100%; padding:12px; border:0; border-radius:8px; background:linear-gradient(180deg, rgb(255 255 255 / .12), transparent 55%), linear-gradient(135deg, #661b1b, var(--accent) 60%, #8f2f2f); color:var(--on-accent); font-size:16px; font-weight:600; cursor:pointer; }
        button:hover { filter: brightness(1.1); }
        button:focus-visible, input:focus-visible { outline: 2px solid var(--accent); outline-offset: 2px; }
        p { text-wrap: pretty; }
        .error { color:var(--bad); font-size:14px; margin-top:6px; }
        footer { text-align:center; color:var(--muted); font-size:12px; }
        code { font-family:ui-monospace, SFMono-Regular, Menlo, monospace; letter-spacing:.08em; }
    </style>
</head>
<body>
<main>
    <header>
        <img src="/favicon.svg" alt="" width="52" height="52">
        <div>
            <div class="app">{{ config('app.name', 'SINORA') }}</div>
            @if (filled($instansi))
                <div class="org">{{ $instansi }}</div>
            @endif
            <div class="judul">Verifikasi keaslian dokumen</div>
        </div>
    </header>

    @yield('content')

    <footer>Halaman ini hanya menampilkan data pendaftaran dokumen, bukan isi notula.</footer>
</main>
</body>
</html>
