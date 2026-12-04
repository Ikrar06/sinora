// AudioWorklet transkrip live: meneruskan sampel kanal pertama ke thread utama, yang mengubahnya
// menjadi frame PCM16 16 kHz 250 ms (pcm.js). Tanpa impor: worklet berjalan di konteks terpisah.
class PenerusPcm extends AudioWorkletProcessor {
    process(inputs) {
        const channel = inputs[0]?.[0];
        if (channel && channel.length > 0) {
            this.port.postMessage(channel.slice(0));
        }

        return true;
    }
}

registerProcessor('penerus-pcm', PenerusPcm);
