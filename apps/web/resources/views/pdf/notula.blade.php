{{--
    Templat PDF notula SINORA (KF-15, BT-05, ROLE_C_PLATFORM.md C7).
    Meniru halaman notula SIGAP (docs/mitra/2026-09-25_rapat-mitra-2.md bagian 5) dengan kop mandiri.
    Data: $doc bertipe App\Domain\Notulensi\Pdf\NotulaPdfData 2.0 (B6.5).
    Kompatibel DomPDF: tata letak tabel, tanpa flex/grid, semua gambar data URI, nomor halaman lewat counter(page).
--}}
@php
    /** @var \App\Domain\Notulensi\Pdf\NotulaPdfData $doc */
    // IS-11: "PELAKSANA KEGIATAN" (seperti PDF SIGAP) atau "PELAKSANAAN KEGIATAN"; ganti di satu tempat ini.
    $judulBagianB = 'B. PELAKSANAAN KEGIATAN';
    $ttd = collect($doc->tanda_tangan)->keyBy('peran');
    $notulis = $ttd->get('notulis');
    $pimpinan = $ttd->get('pimpinan');
    $kosong = fn (?string $v): string => ($v === null || trim($v) === '') ? '-' : $v;
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>Notula Rapat {{ $doc->rapat['judul'] }}</title>
    <style>
        @page { size: A4 portrait; margin: 2cm 2cm 3.2cm 2.5cm; }
        body { font-family: "Times New Roman", Times, "DejaVu Serif", serif; font-size: 12pt; line-height: 1.35; color: #000; }
        table { border-collapse: collapse; width: 100%; }
        td { vertical-align: top; padding: 0; }

        .kop td { vertical-align: middle; }
        .kop .logo { width: 2.2cm; text-align: center; }
        .kop .logo img { width: 2cm; height: 2cm; }
        .kop .tengah { text-align: center; }
        .kop .baris { font-weight: bold; font-size: 13pt; letter-spacing: 0.3pt; }
        .kop .baris-utama { font-size: 15pt; }
        .kop .alamat { font-size: 9.5pt; margin-top: 2pt; }
        .garis-kop { border-top: 3pt double #000; margin: 6pt 0 14pt 0; height: 0; }

        .judul { text-align: center; font-weight: bold; font-size: 14pt; text-decoration: underline; margin: 0; }
        .acara { text-align: center; font-weight: bold; text-transform: uppercase; margin: 4pt 0 16pt 0; }

        .bagian { font-weight: bold; margin: 12pt 0 6pt 0; }
        .identitas td { padding: 1.5pt 0; }
        .identitas .label { width: 4.6cm; padding-left: 0.6cm; }
        .identitas .titik { width: 0.4cm; }

        .narasi td { padding: 0 0 6pt 0; }
        .narasi .no { width: 0.9cm; padding-left: 0.6cm; }
        .narasi .isi { text-align: justify; }

        .sub { margin: 6pt 0 4pt 0.6cm; font-weight: bold; }
        .tl { margin-left: 0.6cm; width: auto; }
        .tl th, .tl td { border: 0.6pt solid #000; padding: 3pt 4pt; font-size: 11pt; }
        .tl th { background: #e6e6e6; text-align: center; }
        .tl .no { width: 0.8cm; text-align: center; }
        .tl .pj { width: 4cm; }
        .tl .tenggat { width: 3.2cm; }

        .ttd { margin-top: 22pt; page-break-inside: avoid; }
        .ttd td { width: 50%; text-align: center; }
        .ttd .gambar { height: 2.1cm; }
        .ttd .gambar img { max-height: 2cm; max-width: 5cm; }
        .ttd .nama { font-weight: bold; text-decoration: underline; text-transform: uppercase; }
        .ttd .kecil { font-size: 11pt; }

        #kaki { position: fixed; bottom: -2.5cm; left: 0; right: 0; height: 2.1cm; border-top: 0.8pt solid #000; font-size: 8.5pt; color: #333; }
        #kaki td { vertical-align: top; padding-top: 4pt; }
        #kaki .qr { width: 2cm; text-align: right; }
        #kaki .qr img { width: 1.8cm; height: 1.8cm; }
        #kaki .merek { font-weight: bold; color: #000; }
        .halaman:after { content: counter(page); }
    </style>
</head>
<body>
    {{-- Kaki halaman: identitas SINORA (bukan lencana SIGAP), ID dokumen, waktu cetak, QR verifikasi. --}}
    <div id="kaki">
        <table>
            <tr>
                <td>
                    <div class="merek">SINORA · Sistem Notulensi Rapat Otomatis</div>
                    <div>Notula disusun dari rekaman rapat, ditinjau, dan ditandatangani secara digital oleh notulis.</div>
                    @if ($doc->verifikasi)
                        <div>Keaslian dokumen dapat diperiksa di {{ $doc->verifikasi['url'] }} (kode {{ $doc->verifikasi['kode'] }}).</div>
                    @endif
                    <div>ID Dokumen: {{ $doc->meta['id_dokumen'] }} · Versi {{ $doc->meta['versi'] }} · Dicetak pada: {{ $doc->meta['dicetak_pada'] }} · Halaman <span class="halaman"></span></div>
                </td>
                @if ($doc->verifikasi)
                    <td class="qr"><img src="{{ $doc->verifikasi['qr_png_data_uri'] }}" alt="Kode QR verifikasi"></td>
                @endif
            </tr>
        </table>
    </div>

    {{-- Kop: logo pemerintah kota (kiri), baris kop, logo instansi (kanan). --}}
    <table class="kop">
        <tr>
            <td class="logo">
                @if ($doc->instansi['logo_kiri_data_uri'])
                    <img src="{{ $doc->instansi['logo_kiri_data_uri'] }}" alt="Logo pemerintah kota">
                @endif
            </td>
            <td class="tengah">
                @foreach ($doc->instansi['kop_baris'] as $i => $baris)
                    <div class="baris {{ $loop->last ? 'baris-utama' : '' }}">{{ $baris }}</div>
                @endforeach
                @if (trim($doc->instansi['alamat']) !== '')
                    <div class="alamat">{{ $doc->instansi['alamat'] }}</div>
                @endif
            </td>
            <td class="logo">
                @if ($doc->instansi['logo_kanan_data_uri'])
                    <img src="{{ $doc->instansi['logo_kanan_data_uri'] }}" alt="Logo instansi">
                @endif
            </td>
        </tr>
    </table>
    <div class="garis-kop"></div>

    <p class="judul">NOTULA RAPAT</p>
    <p class="acara">{{ $doc->rapat['judul'] }}</p>

    <div class="bagian">A. KEGIATAN RAPAT</div>
    <table class="identitas">
        @foreach ([
            'Hari / Tanggal' => $doc->rapat['hari_tanggal'],
            'Waktu' => $doc->rapat['waktu'],
            'Tempat' => $doc->rapat['tempat'],
            'Acara / Pembahasan' => $doc->rapat['judul'],
            'Pimpinan Rapat' => $doc->rapat['pimpinan'],
            'Peserta Rapat' => $doc->rapat['peserta'],
            'Notulis' => $doc->rapat['notulis'],
        ] as $label => $isi)
            <tr>
                <td class="label">{{ $label }}</td>
                <td class="titik">:</td>
                <td>{{ $kosong($isi) }}</td>
            </tr>
        @endforeach
    </table>

    <div class="bagian">{{ $judulBagianB }}</div>
    <table class="narasi">
        @foreach ($doc->jalannya_rapat as $paragraf)
            <tr>
                <td class="no">{{ $loop->iteration }}.</td>
                <td class="isi">{{ $paragraf }}</td>
            </tr>
        @endforeach
    </table>

    @if (! empty($doc->tindak_lanjut))
        <div class="sub">Tindak lanjut:</div>
        <table class="tl">
            <thead>
                <tr>
                    <th class="no">No</th>
                    <th>Uraian</th>
                    <th class="pj">Penanggung Jawab</th>
                    <th class="tenggat">Tenggat</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($doc->tindak_lanjut as $butir)
                    <tr>
                        <td class="no">{{ $loop->iteration }}</td>
                        <td>{{ $butir['teks'] }}</td>
                        <td>{{ $kosong($butir['penanggung_jawab']) }}</td>
                        <td>{{ $kosong($butir['tenggat']) }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif

    {{-- Tanda tangan: notulis di kanan (wajib), pimpinan di kiri bila ada. --}}
    <table class="ttd">
        <tr>
            <td></td>
            <td>{{ $doc->tempat_tanggal_ttd }}</td>
        </tr>
        <tr>
            @foreach ([$pimpinan, $notulis] as $penanda)
                <td>
                    @if ($penanda)
                        <div>{{ $penanda['label'] }}</div>
                        <div class="gambar"><img src="{{ $penanda['gambar_data_uri'] }}" alt="Tanda tangan {{ $penanda['nama'] }}"></div>
                        <div class="nama">{{ $penanda['nama'] }}</div>
                        @if ($penanda['jabatan'])
                            <div class="kecil">{{ $penanda['jabatan'] }}</div>
                        @endif
                        @if ($penanda['nip'])
                            <div class="kecil">NIP {{ $penanda['nip'] }}</div>
                        @endif
                    @endif
                </td>
            @endforeach
        </tr>
    </table>
</body>
</html>
