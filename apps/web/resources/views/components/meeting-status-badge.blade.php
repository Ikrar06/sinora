@props(['status'])

{{-- Lencana status rapat (B6.7); label dan warna dari App\Enums\MeetingStatus. Titik berdenyut
     menandai proses yang sedang berjalan (merekam, diproses AI). --}}
@php($berjalan = in_array($status, [\App\Enums\MeetingStatus::Recording, \App\Enums\MeetingStatus::Processing], true))
<flux:badge size="sm" :color="$status->badgeColor()" {{ $attributes }}>
    <span aria-hidden="true" class="relative me-1.5 flex size-1.5">
        @if ($berjalan)
            <span class="absolute inline-flex size-full animate-ping rounded-full bg-current opacity-60 motion-reduce:animate-none"></span>
        @endif
        <span class="relative inline-flex size-1.5 rounded-full bg-current"></span>
    </span>{{ $status->label() }}
</flux:badge>
