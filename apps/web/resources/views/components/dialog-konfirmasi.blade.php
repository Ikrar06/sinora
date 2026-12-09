{{-- Dialog konfirmasi SINORA, menggantikan confirm() bawaan peramban ("localhost says", OK/Cancel) untuk
     wire:confirm dan konfirmasi dari JavaScript (resources/js/konfirmasi.js). Isi teks diisi skrip. --}}
<dialog id="dialog-konfirmasi" aria-labelledby="dialog-konfirmasi-judul" aria-describedby="dialog-konfirmasi-isi"
    class="m-auto w-[min(28rem,calc(100vw-2rem))] rounded-2xl border border-zinc-200 bg-white p-0 text-zinc-900 shadow-2xl backdrop:bg-zinc-950/55 open:animate-[muncul_.14s_ease-out] motion-reduce:open:animate-none dark:border-zinc-700 dark:bg-zinc-900 dark:text-white">
    <form method="dialog" class="p-6">
        <h2 id="dialog-konfirmasi-judul" class="text-base font-semibold leading-snug text-pretty"></h2>
        <p id="dialog-konfirmasi-isi" class="mt-2 text-sm leading-relaxed text-pretty text-zinc-600 empty:hidden dark:text-zinc-300"></p>
        <div class="mt-6 flex flex-wrap justify-end gap-2">
            <button type="submit" value="batal" data-batal
                class="rounded-lg border border-zinc-200 bg-white px-4 py-2 text-sm font-medium text-zinc-800 hover:bg-zinc-50 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-accent dark:border-zinc-600 dark:bg-zinc-800 dark:text-zinc-100 dark:hover:bg-zinc-700">Batal</button>
            <button type="submit" value="ya" data-ya
                class="rounded-lg px-4 py-2 text-sm font-semibold text-white focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-accent data-[bahaya]:bg-red-600 data-[bahaya]:hover:bg-red-700 [&:not([data-bahaya])]:bg-accent [&:not([data-bahaya])]:hover:bg-maroon-800"></button>
        </div>
    </form>
</dialog>
