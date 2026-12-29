// Baca angka gaya Indonesia di formulir (PSKE-167), sama dengan App\Support\AngkaIndonesia::baca.
// Titik dibaca sebagai pemisah ribuan dan koma sebagai desimal; hasilnya NaN bila bukan angka.
export function bacaAngka(teks) {
    let nilai = String(teks).trim();
    if (/^[1-9]\d{0,2}(\.\d{3})+(,\d+)?$/.test(nilai)) nilai = nilai.replaceAll('.', '');
    return nilai === '' ? NaN : Number(nilai.replace(',', '.'));
}

window.bacaAngka = bacaAngka;
