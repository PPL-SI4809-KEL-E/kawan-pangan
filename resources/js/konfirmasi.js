// Pop-up konfirmasi sebelum aksi penting (PSKE-174).
// Pasang di <form>, atau di tombol submit bila satu form punya beberapa aksi:
//   data-confirm         pertanyaan, misalnya "Hapus kontak Budi?"
//   data-confirm-pesan   akibat dari aksi
//   data-confirm-tombol  tulisan tombol setuju (bawaan: "Ya, lanjutkan")
//   data-confirm-bahaya  tombol setuju berwarna merah
const disetujui = new WeakSet();
let dialog;

function elemen(tag, kelas, id) {
    const hasil = document.createElement(tag);
    hasil.className = kelas;
    if (id) hasil.id = id;
    return hasil;
}

function buatDialog() {
    const kotak = elemen('dialog', 'dialog');
    const isi = elemen('div', 'dialog-isi');
    const judul = elemen('h2', 'dialog-judul', 'konfirmasi-judul');
    const pesan = elemen('p', 'dialog-pesan', 'konfirmasi-pesan');
    const aksi = elemen('div', 'dialog-aksi');
    const batal = elemen('button', 'btn btn-secondary');
    const setuju = elemen('button', 'btn');

    batal.type = 'button';
    batal.textContent = 'Tidak jadi';
    batal.addEventListener('click', () => kotak.close(''));
    setuju.type = 'button';
    setuju.addEventListener('click', () => kotak.close('ya'));
    // Klik di luar kotak dianggap tidak jadi.
    kotak.addEventListener('click', (event) => {
        if (event.target === kotak) kotak.close('');
    });

    kotak.setAttribute('role', 'alertdialog');
    kotak.setAttribute('aria-labelledby', judul.id);
    kotak.setAttribute('aria-describedby', pesan.id);
    aksi.append(batal, setuju);
    isi.append(judul, pesan, aksi);
    kotak.append(isi);
    document.body.append(kotak);

    return { kotak, judul, pesan, batal, setuju };
}

function tanya(data) {
    dialog ??= buatDialog();
    const { kotak, judul, pesan, batal, setuju } = dialog;

    judul.textContent = data.confirm;
    pesan.textContent = data.confirmPesan ?? '';
    pesan.hidden = !data.confirmPesan;
    setuju.textContent = data.confirmTombol ?? 'Ya, lanjutkan';
    setuju.classList.toggle('btn-danger', 'confirmBahaya' in data);
    setuju.classList.toggle('btn-primary', !('confirmBahaya' in data));

    return new Promise((selesai) => {
        kotak.returnValue = '';
        kotak.addEventListener('close', () => selesai(kotak.returnValue === 'ya'), { once: true });
        kotak.showModal();
        // Fokus awal di "Tidak jadi" supaya Enter yang tertekan dua kali tidak menjalankan aksi.
        batal.focus();
    });
}

// Fase capture: berjalan sebelum penangan submit lain, misalnya yang menonaktifkan tombol.
document.addEventListener('submit', async (event) => {
    const form = event.target;
    const tombol = event.submitter;
    const sumber = [tombol, form].find((item) => item?.dataset.confirm);
    if (!sumber || disetujui.has(form)) return;

    event.preventDefault();
    event.stopImmediatePropagation();
    if (dialog?.kotak.open) return;

    if (await tanya(sumber.dataset)) {
        disetujui.add(form);
        form.requestSubmit(tombol);
        disetujui.delete(form);
    }
}, true);
