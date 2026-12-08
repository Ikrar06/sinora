{{-- Tanda SINORA: ikon aplikasi (PNG transparan, squircle kaca maroon, gelombang suara menjadi
     baris teks bercentang). Ukuran lewat class, mis. size-8. --}}
@props(['decorative' => false])
<img src="/icon-192.png" srcset="/icon-192.png 192w, /icon-512.png 512w" sizes="64px" width="192" height="192"
    alt="{{ $decorative ? '' : 'SINORA' }}" @if ($decorative) aria-hidden="true" @endif draggable="false"
    {{ $attributes->merge(['class' => 'shrink-0 select-none object-contain']) }}>
