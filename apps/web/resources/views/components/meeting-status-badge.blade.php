@props(['status'])

{{-- Lencana status rapat (B6.7); label dan warna dari App\Enums\MeetingStatus. --}}
<flux:badge size="sm" :color="$status->badgeColor()">{{ $status->label() }}</flux:badge>
