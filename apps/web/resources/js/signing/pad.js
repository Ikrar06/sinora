// Komponen Alpine kanvas tanda tangan (livewire/signing/sign-minute, UC-08).
// PNG berlatar putih, dipotong ke batas coretan, dikirim ke SignMinute::sign sebagai data URI.
import SignaturePad from 'signature_pad';
import { dataUriTerpotong } from './crop.js';

document.addEventListener('alpine:init', () => {
    window.Alpine.data('kanvasTandaTangan', () => ({
        pad: null,
        kosong: true,
        galat: '',
        sibuk: false,

        init() {
            this.pad = new SignaturePad(this.$refs.kanvas, {
                backgroundColor: 'rgb(255, 255, 255)',
                penColor: 'rgb(17, 24, 39)',
                minWidth: 0.8,
                maxWidth: 2.6,
            });
            this.pad.addEventListener('endStroke', () => {
                this.kosong = this.pad.isEmpty();
                this.galat = '';
            });

            this.sesuaikan = this.sesuaikan.bind(this);
            window.addEventListener('resize', this.sesuaikan);
            this.sesuaikan();
        },

        destroy() {
            window.removeEventListener('resize', this.sesuaikan);
            this.pad?.off();
        },

        // Ukuran kanvas mengikuti lebar tampilan dan kepadatan piksel layar.
        sesuaikan() {
            const kanvas = this.$refs.kanvas;
            const rasio = Math.max(window.devicePixelRatio || 1, 1);
            const data = this.pad.toData();

            kanvas.width = kanvas.offsetWidth * rasio;
            kanvas.height = kanvas.offsetHeight * rasio;
            kanvas.getContext('2d').scale(rasio, rasio);
            this.pad.clear();
            this.pad.fromData(data);
            this.kosong = this.pad.isEmpty();
        },

        hapus() {
            this.pad.clear();
            this.kosong = true;
            this.galat = '';
        },

        async simpan() {
            if (this.sibuk) {
                return;
            }
            if (this.pad.isEmpty()) {
                this.galat = 'Tanda tangan masih kosong.';

                return;
            }

            this.sibuk = true;
            try {
                await this.$wire.sign(dataUriTerpotong(this.$refs.kanvas));
            } finally {
                this.sibuk = false;
            }
        },
    }));
});
