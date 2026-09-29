@props(['followUp' => false, 'isNew' => false, 'label' => 'Isi'])

{{-- Isian sunting satu bagian (KF-12). Disimpan otomatis tiap 30 detik bila berubah dan saat fokus meninggalkan
     isian (KNF-17); peramban memperingatkan sebelum halaman ditutup bila ada ketikan yang belum terkirim.
     x-on:click.stop agar klik di dalam isian tidak memicu sorotan kartu. --}}
<form wire:submit="finishEdit" novalidate class="space-y-3" x-on:click.stop x-on:keydown.enter.stop
    x-data="{
        dirty: false,
        timer: null,
        init() {
            this.timer = setInterval(() => this.autosave(), 30000);
            this.$nextTick(() => {
                const area = this.$el.querySelector('textarea');
                area?.focus();
                area?.setSelectionRange(area.value.length, area.value.length);
            });
        },
        destroy() { clearInterval(this.timer); },
        autosave() {
            if (! this.dirty) { return; }
            this.dirty = false;
            this.$wire.saveDraft();
        },
    }"
    x-on:submit="dirty = false"
    x-on:input="dirty = true"
    x-on:change="dirty = true"
    x-on:focusout="if (! $el.contains($event.relatedTarget)) { autosave(); }"
    x-on:beforeunload.window="if (dirty) { $event.preventDefault(); $event.returnValue = ''; }">
    <flux:textarea wire:model="draft" :label="$label" rows="auto" required badge="Wajib" />

    @if ($followUp)
        <div class="grid gap-3 sm:grid-cols-2">
            <flux:input wire:model="draftAssignee" label="Penanggung jawab" />
            <flux:input wire:model="draftDueDate" type="date" label="Tenggat" />
        </div>
    @endif

    <div class="flex flex-wrap items-center gap-2">
        <flux:button type="submit" variant="primary" size="sm">Selesai</flux:button>
        @if ($isNew)
            <flux:button size="sm" x-on:click="dirty = false; $wire.cancelNew()">Batal</flux:button>
        @endif
        <span class="text-xs text-zinc-500 dark:text-zinc-400" wire:loading wire:target="saveDraft,finishEdit">Menyimpan...</span>
    </div>
</form>
