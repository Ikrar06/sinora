@php($instansi = \App\Support\Settings::get('instansi.nama'))
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>Verifikasi Dokumen - {{ config('app.name', 'SINORA') }}</title>
    <link rel="icon" href="/favicon.svg" type="image/svg+xml">
    <style>
        :root { --bg:#f4f5f7; --card:#fff; --ink:#1f2933; --muted:#616e7c; --line:#e4e7eb; --ok:#0f7b45; --ok-bg:#e3f6ec; --bad:#b42318; --bad-bg:#fdecea; --warn:#8a5a00; --warn-bg:#fff4d6; --accent:#7a2222; --on-accent:#fff; }
        @media (prefers-color-scheme: dark) {
            :root { --bg:#111418; --card:#1b1f24; --ink:#e6e8eb; --muted:#9aa5b1; --line:#2c323a; --ok:#5fd39a; --ok-bg:#12321f; --bad:#ff8a80; --bad-bg:#3a1714; --warn:#f5c451; --warn-bg:#362a0c; --accent:#e2a8a8; --on-accent:#2e0b0b; }
        }
        :root { color-scheme: light dark; }
        * { box-sizing: border-box; }
        body { margin:0; background:var(--bg); color:var(--ink); font:16px/1.5 system-ui, -apple-system, "Segoe UI", Roboto, sans-serif; }
        main { max-width:560px; margin:0 auto; padding:24px 16px 48px; }
        header { text-align:center; margin-bottom:20px; }
        header .app { font-weight:700; letter-spacing:.04em; }
        header .org { color:var(--muted); font-size:14px; }
        .card { background:var(--card); border:1px solid var(--line); border-radius:12px; padding:20px; margin-bottom:16px; }
        h1 { font-size:20px; margin:0 0 4px; }
        h2 { font-size:16px; margin:0 0 12px; }
        .muted { color:var(--muted); font-size:14px; }
        dl { margin:16px 0 0; display:grid; grid-template-columns:1fr; gap:12px; }
        dt { color:var(--muted); font-size:13px; }
        dd { margin:2px 0 0; font-weight:600; overflow-wrap:anywhere; }
        ul.signers { list-style:none; padding:0; margin:4px 0 0; }
        ul.signers li { padding:6px 0; border-top:1px solid var(--line); }
        ul.signers li:first-child { border-top:0; }
        .badge { display:inline-block; padding:4px 10px; border-radius:999px; font-size:13px; font-weight:600; background:var(--ok-bg); color:var(--ok); }
        .notice { border-radius:10px; padding:12px 14px; margin-bottom:16px; font-weight:600; }
        .notice.ok { background:var(--ok-bg); color:var(--ok); }
        .notice.bad { background:var(--bad-bg); color:var(--bad); }
        .notice.warn { background:var(--warn-bg); color:var(--warn); font-weight:500; }
        .notice small { display:block; font-weight:400; margin-top:2px; }
        input[type=file] { width:100%; padding:10px; border:1px dashed var(--line); border-radius:8px; background:transparent; color:var(--ink); }
        button { margin-top:12px; width:100%; padding:12px; border:0; border-radius:8px; background:var(--accent); color:var(--on-accent); font-size:16px; font-weight:600; cursor:pointer; }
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
        <div class="app">{{ config('app.name', 'SINORA') }}</div>
        @if (filled($instansi))
            <div class="org">{{ $instansi }}</div>
        @endif
    </header>

    @yield('content')

    <footer>Halaman ini hanya menampilkan data pendaftaran dokumen, bukan isi notula.</footer>
</main>
</body>
</html>
