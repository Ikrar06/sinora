@extends('verify.layout')

@section('content')
    <section class="card">
        <div class="notice bad" role="alert" style="margin-bottom:12px">Dokumen tidak terdaftar</div>
        <p style="margin:0">Kode <code>{{ \Illuminate\Support\Str::limit($code, 20) }}</code> tidak cocok dengan dokumen notula mana pun yang diterbitkan.</p>
        <p class="muted">Periksa kembali kode pada PDF atau pindai ulang kode QR. Bila dokumen berasal dari {{ config('app.name', 'SINORA') }}, hubungi penerbit dokumen.</p>
    </section>
@endsection
