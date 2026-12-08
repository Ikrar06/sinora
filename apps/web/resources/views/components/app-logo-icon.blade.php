{{-- Tanda SINORA: squircle maroon dengan tiga batang gelombang dan tiga baris teks (suara menjadi
     notula). Satu berkas vektor untuk semua ukuran (juga favicon); ukuran lewat class, mis. size-8. --}}
@props(['decorative' => false])
<img src="/favicon.svg" width="64" height="64" alt="{{ $decorative ? '' : 'SINORA' }}" @if ($decorative) aria-hidden="true" @endif draggable="false"
    {{ $attributes->merge(['class' => 'shrink-0 select-none object-contain']) }}>
