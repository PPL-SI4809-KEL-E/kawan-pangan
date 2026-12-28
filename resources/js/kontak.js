// PBI-26 · Pencarian kontak bertingkat Provinsi, Kab/Kota, Kecamatan, Desa (PSKE-151).
// Penyaringan tetap di server; skrip ini hanya mengisi dropdown berikutnya tanpa memuat ulang halaman.

const grup = document.getElementById('kontak-wilayah');

if (grup) {
    const pilihan = [...grup.querySelectorAll('select')];
    const status = document.getElementById('kontak-wilayah-status');
    let permintaan = 0;

    const kosongkan = (select) => {
        select.replaceChildren(new Option(select.dataset.label, ''));
        select.disabled = true;
    };

    const muat = async (select, induk) => {
        const nomor = ++permintaan;
        status.textContent = 'Memuat pilihan wilayah…';
        try {
            const url = new URL(grup.dataset.url, location.origin);
            url.searchParams.set('induk', induk);
            const res = await fetch(url, { headers: { Accept: 'application/json' } });
            if (!res.ok) throw new Error(`HTTP ${res.status}`);
            const { data } = await res.json();
            // Abaikan jawaban lama bila pengguna sudah mengganti pilihan.
            if (nomor !== permintaan) return;
            select.replaceChildren(new Option(select.dataset.label, ''), ...data.map((d) => new Option(d.nama, d.kode)));
            select.disabled = data.length === 0;
            status.textContent = data.length === 0 ? 'Belum ada data wilayah di bawah pilihan ini.' : '';
        } catch {
            if (nomor === permintaan) status.textContent = 'Pilihan wilayah gagal dimuat. Periksa koneksi, lalu pilih ulang.';
        }
    };

    pilihan.forEach((select, i) => {
        select.addEventListener('change', () => {
            permintaan++;
            status.textContent = '';
            pilihan.slice(i + 1).forEach(kosongkan);
            if (select.value && pilihan[i + 1]) muat(pilihan[i + 1], select.value);
        });
    });
}
