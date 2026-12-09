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
        <div class="terdaftar">
            <svg aria-hidden="true" width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 3 4.5 6v5.5c0 4.6 3.2 8.4 7.5 9.5 4.3-1.1 7.5-4.9 7.5-9.5V6z"/><path d="m8.8 12.2 2.2 2.2 4.3-4.6"/></svg>
            <div>
                <span class="badge">Dokumen terdaftar</span>
                <h1>Notula rapat</h1>
            </div>
        </div>
        <div class="kode">Kode verifikasi <code>{{ $document->verification_code }}</code></div>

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
            <span class="muted" id="pdf-ket">Berkas PDF (maks. {{ $maxMb }} MB)</span>
            {{-- Input asli tetap dapat difokus dan dibaca pembaca layar; tampilannya diganti kotak pilih berkas
                 berbahasa Indonesia (teks bawaan peramban bisa berbahasa Inggris). --}}
            <label class="pilih-berkas" for="pdf">
                <input id="pdf" name="pdf" type="file" accept="application/pdf" required aria-describedby="pdf-ket"
                    onchange="document.getElementById('pdf-nama').textContent = this.files.length ? this.files[0].name : 'Belum ada berkas dipilih'">
                <svg aria-hidden="true" width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M14 3H7a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V8z"/><path d="M14 3v5h5"/><path d="M12 17v-6"/><path d="m9.5 13.5 2.5-2.5 2.5 2.5"/></svg>
                <span><strong>Pilih berkas PDF</strong><span id="pdf-nama" class="muted">Belum ada berkas dipilih</span></span>
            </label>
            @error('pdf')
                <div class="error" role="alert">{{ $message }}</div>
            @enderror
            <button type="submit">Periksa</button>
        </form>
    </section>
@endsection
