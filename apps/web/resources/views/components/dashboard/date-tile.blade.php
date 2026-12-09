@props(['date'])

@php($tanggal = \Illuminate\Support\Carbon::parse($date)->locale('id'))

{{-- Blok tanggal kecil di daftar rapat: tanggal besar dan bulan singkat. Tanggal lengkap tetap
     ditulis di kolom waktu, jadi blok ini disembunyikan dari pembaca layar. --}}
<div aria-hidden="true" class="flex h-12 w-11 shrink-0 flex-col items-center justify-center overflow-hidden rounded-lg bg-maroon-50 ring-1 ring-inset ring-maroon-200/70 dark:bg-maroon-500/10 dark:ring-maroon-500/25">
    <span class="text-[10px] font-semibold uppercase leading-none tracking-wider text-maroon-700 dark:text-red-300">{{ $tanggal->translatedFormat('M') }}</span>
    <span class="mt-0.5 text-lg font-semibold leading-none tabular-nums text-zinc-900 dark:text-white">{{ $tanggal->format('j') }}</span>
</div>
