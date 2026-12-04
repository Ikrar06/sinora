@extends('verify.layout')

@section('content')
    @if (session('hasil') === 'cocok')
        <div class="notice ok" role="status">Asli dan belum diubah
            <small>PDF yang Anda unggah sama persis dengan dokumen yang terdaftar.</small></div>
    @elseif (session('hasil') === 'tidak_cocok')
        <div class="notice bad" role="alert">Tidak cocok dengan dokumen terdaftar
            <small>PDF yang Anda unggah berbeda dari dokumen yang diterbitkan. Dokumen mungkin telah diubah atau bukan dokumen ini.</small></div>
    @endif

    @if ($penggantiNo)
        <div class="notice warn" role="note">Dokumen ini telah digantikan oleh versi yang lebih baru (nomor {{ $penggantiNo }}).</div>
    @endif

    <section class="card">
        <span class="badge">Dokumen terdaftar</span>
        <h1 style="margin-top:12px">Notula rapat</h1>
        <div class="muted">Kode verifikasi <code>{{ $document->verification_code }}</code></div>

        <dl>
            <div><dt>Acara</dt><dd>{{ $acara }}</dd></div>
            <div><dt>Tanggal rapat</dt><dd>{{ $tanggalRapat }}</dd></div>
            <div><dt>Nomor dokumen</dt><dd>{{ $document->document_no }} (versi {{ $versi }})</dd></div>
            <div><dt>Diterbitkan</dt><dd>{{ $terbit }}</dd></div>
            <div>
                <dt>Ditandatangani oleh</dt>
                <dd>
                    <ul class="signers">
                        @foreach ($penandaTangan as $penanda)
                            <li>{{ $penanda['nama'] }}<br><span class="muted">{{ $penanda['peran'] }}, {{ $penanda['waktu'] }}</span></li>
                        @endforeach
                    </ul>
                </dd>
            </div>
        </dl>
    </section>

    <section class="card">
        <h2>Periksa keaslian PDF</h2>
        <p class="muted" style="margin-top:0">Unggah PDF notula yang Anda terima. Sistem membandingkan sidik digitalnya (SHA-256) dengan dokumen terdaftar. Berkas tidak disimpan.</p>
        <form method="POST" action="{{ route('verify.check', ['code' => $document->verification_code]) }}" enctype="multipart/form-data">
            @csrf
            <label for="pdf" class="muted">Berkas PDF (maks. {{ $maxMb }} MB)</label>
            <input id="pdf" name="pdf" type="file" accept="application/pdf" required>
            @error('pdf')
                <div class="error" role="alert">{{ $message }}</div>
            @enderror
            <button type="submit">Periksa</button>
        </form>
    </section>
@endsection
