{{-- Tanda SINORA: dokumen notula berisi gelombang suara (rekaman → notula). Mengikuti currentColor. --}}
@props(['decorative' => false])
<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 40 42" @if ($decorative) aria-hidden="true" focusable="false" @else role="img" aria-label="SINORA" @endif {{ $attributes }}>
    <path fill="currentColor" fill-rule="evenodd" clip-rule="evenodd" d="M9 2h16.2L34 10.8V38a2 2 0 0 1-2 2H9a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2Zm16.6 2.2V9a2 2 0 0 0 2 2h4.8ZM11.6 22.4a1.2 1.2 0 0 1 2.4 0v5.2a1.2 1.2 0 0 1-2.4 0Zm4.3-3.4a1.2 1.2 0 0 1 2.4 0v12a1.2 1.2 0 0 1-2.4 0Zm4.3 2.2a1.2 1.2 0 0 1 2.4 0v7.6a1.2 1.2 0 0 1-2.4 0Zm4.3-4a1.2 1.2 0 0 1 2.4 0v15.6a1.2 1.2 0 0 1-2.4 0Zm4.3 4.8a1.2 1.2 0 0 1 2.4 0v6a1.2 1.2 0 0 1-2.4 0Z" />
</svg>
