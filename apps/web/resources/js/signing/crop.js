// Pemotongan gambar tanda tangan ke batas coretan (UC-08). Kanvas di layar lebar dan
// sebagian besar kosong; tanpa dipotong, coretan tampak kecil di PDF karena seluruh
// kanvas diperkecil agar muat ruang tanda tangan (5 x 2 cm). Fungsi murni agar teruji.

// Batas piksel yang bukan latar putih. `gambar` berbentuk ImageData ({data, width, height}).
// Mengembalikan null bila tidak ada coretan.
export function batasCoretan(gambar, ambang = 245) {
    const { data, width, height } = gambar;
    let minX = width;
    let minY = height;
    let maxX = -1;
    let maxY = -1;

    for (let y = 0; y < height; y++) {
        for (let x = 0; x < width; x++) {
            const i = (y * width + x) * 4;
            if (data[i + 3] > 0 && (data[i] < ambang || data[i + 1] < ambang || data[i + 2] < ambang)) {
                if (x < minX) minX = x;
                if (x > maxX) maxX = x;
                if (y < minY) minY = y;
                if (y > maxY) maxY = y;
            }
        }
    }

    return maxX < 0 ? null : { x: minX, y: minY, lebar: maxX - minX + 1, tinggi: maxY - minY + 1 };
}

// Area potong: batas coretan ditambah bingkai, dijaga di dalam kanvas dan tidak lebih
// kecil dari ukuran minimum yang diterima server (50 x 20 piksel).
export function areaPotong(batas, lebarKanvas, tinggiKanvas, { bingkai = 0.12, minLebar = 50, minTinggi = 20 } = {}) {
    const tepi = Math.max(4, Math.round(Math.max(batas.lebar, batas.tinggi) * bingkai));
    let x0 = batas.x - tepi;
    let y0 = batas.y - tepi;
    let x1 = batas.x + batas.lebar + tepi;
    let y1 = batas.y + batas.tinggi + tepi;

    const lebarkan = (a, b, min, maks) => {
        const kurang = min - (b - a);
        if (kurang > 0) {
            a -= Math.ceil(kurang / 2);
            b += Math.floor(kurang / 2);
        }
        if (a < 0) {
            b -= a;
            a = 0;
        }
        if (b > maks) {
            a = Math.max(0, a - (b - maks));
            b = maks;
        }

        return [a, b];
    };

    [x0, x1] = lebarkan(x0, x1, minLebar, lebarKanvas);
    [y0, y1] = lebarkan(y0, y1, minTinggi, tinggiKanvas);

    return { x: x0, y: y0, lebar: x1 - x0, tinggi: y1 - y0 };
}

// PNG data URI berlatar putih yang hanya memuat area coretan. Bila tidak ada coretan,
// seluruh kanvas dikirim apa adanya.
export function dataUriTerpotong(kanvas) {
    const konteks = kanvas.getContext('2d');
    const batas = batasCoretan(konteks.getImageData(0, 0, kanvas.width, kanvas.height));
    if (batas === null) {
        return kanvas.toDataURL('image/png');
    }

    const area = areaPotong(batas, kanvas.width, kanvas.height);
    const hasil = document.createElement('canvas');
    hasil.width = area.lebar;
    hasil.height = area.tinggi;
    const tujuan = hasil.getContext('2d');
    tujuan.fillStyle = '#ffffff';
    tujuan.fillRect(0, 0, area.lebar, area.tinggi);
    tujuan.drawImage(kanvas, area.x, area.y, area.lebar, area.tinggi, 0, 0, area.lebar, area.tinggi);

    return hasil.toDataURL('image/png');
}
