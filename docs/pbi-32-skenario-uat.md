# PBI-32 · Skenario UAT dan naskah demo

Rujukan: NF-13, NF-14 · UC10, UC11, UC22, UC39. Epic EP-08 Kualitas dan UAT. Dipakai juga sebagai naskah demo PSKE-147.

Dokumen ini berisi skenario uji untuk setiap peran, formulir responden, dan log temuan. UAT tanggal 29 Desember 2026 sudah diikuti 5 responden, dan hasilnya ada di bagian 4 sampai 6. Kolom **Hasil** di bagian 3 masih kosong karena responden memakai lembar ringkas berisi delapan tugas, bukan skenario per ID.

## 1. Persiapan

### Lingkungan

| Hal | Nilai |
| --- | --- |
| Alamat | Laptop fasilitator (`http://localhost`), karena data demo belum diisi di https://si4809-kawan-pangan.laravel.cloud |
| Zona waktu | WIB (Asia/Jakarta) |
| Perangkat | 1 laptop (Chrome atau Edge) dan 1 HP (lebar layar 360–414px) |
| Data | Data simulasi dari `php artisan kawan:data-demo --force` |

Langkah sebelum UAT kalau memakai alamat live (dikerjakan Scrum Master):

1. Pastikan PR data demo (PSKE-147) sudah masuk `main` dan sudah ter-deploy.
2. Isi `DEMO_PASSWORD` di environment Laravel Cloud. Kata sandi dibagikan langsung ke penguji, tidak ditulis di repo atau dokumen ini.
3. Jalankan `php artisan kawan:data-demo --force` sekali di Laravel Cloud.
4. Login sebagai Superadmin dan pastikan beranda, daftar stok, dan daftar akun sudah berisi data.

### Akun penguji

| Peran | Email | Penugasan |
| --- | --- | --- |
| Superadmin | `admin@demo.kawanpangan.test` | Seluruh data |
| Kepala Wilayah | `kepala.wilayah@demo.kawanpangan.test` | Kec. Lembang (32.17.01) |
| Badan Resmi · Pengelola | `pengelola.bulog@demo.kawanpangan.test` | Perum Bulog Kanwil Jawa Barat |
| Badan Resmi · Petugas | `petugas.lapangan@demo.kawanpangan.test` | Perum Bulog Kanwil Jawa Barat |
| Pengunjung | tanpa akun | Halaman publik |

Semua akun demo bertanda data contoh. Jangan pakai akun demo untuk data sungguhan.

## 2. Status fitur per 28 Desember 2026

Semua fitur di tabel ini sudah masuk `main` dan lolos tes otomatis.

| Alur | Tiket | PIC | Status |
| --- | --- | --- | --- |
| Peta, stok, dan estimasi hari aman di beranda | PBI-15, PBI-16 | Tim | Siap |
| Registrasi dan verifikasi akun | PBI-05, PBI-06 | Tim | Siap |
| Data master: wilayah, komoditas, instansi, gudang, ambang status | PBI-08, PBI-09 | Tim | Siap |
| Cakupan gudang | PBI-10 | Naufan | Siap |
| Daftar stok dan catat mutasi | PBI-12, PBI-13 | Tim | Siap |
| Buat dan ajukan laporan kebutuhan | PBI-18 (PSKE-94) | Calista | Siap |
| Ubah, hapus, dan pantau laporan | PBI-19 (PSKE-108) | Hafizh | Siap |
| Verifikasi, tolak, dan tutup laporan | PBI-20 (PSKE-109) | Calista | Siap |
| Rencana pengiriman dan rekomendasi gudang | PBI-21 (PSKE-110) | Rizky | Siap |
| Persetujuan dan pembatalan pengiriman | PBI-22 (PSKE-111) | Rizky | Siap |
| Berangkatkan pengiriman dan checkpoint | PBI-24 (PSKE-113) | Naufan | Siap |
| Konfirmasi penerimaan per item | PBI-23 (PSKE-112) | Syamsul | Siap |
| Lacak pengiriman publik | PBI-25 (PSKE-143) | Hafizh | Siap |
| Artikel dan kontak | PBI-27 (PSKE-144) | Yudha | Siap |
| Sebaran gudang di peta | PBI-28 (PSKE-145) | Naufan | Siap |
| Dashboard ringkasan | PBI-30 (PSKE-142, PSKE-146) | Hadid | Siap |
| Halaman error 403, 404, 419, 429, 500 | PSKE-141 | Hadid | Siap |

## 3. Skenario uji

Isi kolom **Hasil** dengan `Lulus`, `Gagal`, atau `Dilewati`. Kalau gagal, catat di log temuan (bagian 5) dan tulis ID temuannya di kolom **Catatan**.

### A. Pengunjung (tanpa akun)

| ID | Langkah | Hasil yang diharapkan | Status fitur | Hasil | Catatan |
| --- | --- | --- | --- | --- | --- |
| UAT-A1 | Buka beranda. | Peta tampil, wilayah berwarna sesuai status stok, legenda terbaca. | Siap | | |
| UAT-A2 | Ketuk salah satu kecamatan di peta. | Detail wilayah muncul: stok per komoditas, estimasi hari aman, waktu pembaruan dalam WIB. Di HP detail muncul sebagai panel bawah. | Siap | | |
| UAT-A3 | Buka Jawa Barat, lalu Kab. Bandung, lalu cari "Dayeuhkolot" di kolom **Cari kecamatan** dan pilih hasilnya. | Daftar tersaring dan detail Dayeuhkolot terbuka. Pencarian hanya berlaku untuk level yang sedang dibuka. | Siap | | |
| UAT-A4 | Buka alamat yang tidak ada, misalnya `/halaman-tidak-ada`. | Halaman 404 berbahasa Indonesia dengan tombol kembali ke beranda. | Siap | | |
| UAT-A5 | Buka `/lacak`, masukkan nomor resi (juga coba resi salah). | Status, asal, tujuan, muatan, dan riwayat checkpoint tampil tanpa nama, foto, catatan, atau koordinat petugas. Resi salah memunculkan pesan "tidak ditemukan". | Siap | | |
| UAT-A6 | Buka artikel dan kontak. | Artikel terbit dan kontak instansi tampil. | Siap | | |

### B. Registrasi dan Superadmin

| ID | Langkah | Hasil yang diharapkan | Status fitur | Hasil | Catatan |
| --- | --- | --- | --- | --- | --- |
| UAT-B1 | Daftar sebagai Kepala Wilayah: isi data, pilih wilayah sampai kecamatan, unggah surat tugas PDF. | Halaman "Pendaftaran terkirim" tampil. Login dengan akun itu ditolak dengan pesan menunggu verifikasi. | Siap | | |
| UAT-B2 | Kirim formulir registrasi dengan kata sandi tanpa angka. | Formulir tidak terkirim, pesan galat muncul di bawah kolom kata sandi, isian lain tidak hilang. | Siap | | |
| UAT-B3 | Login Superadmin, buka **Verifikasi akun**, buka pendaftar UAT-B1, unduh surat tugas. | Rincian pendaftar dan surat tugas bisa dibuka. | Siap | | |
| UAT-B4 | Aktifkan pendaftar UAT-B1 dengan penugasan Kec. Dayeuhkolot. | Status menjadi Aktif. Pendaftar bisa login dan masuk Panel Kepala Wilayah. | Siap | | |
| UAT-B5 | Daftarkan akun lain lalu tolak dengan alasan. | Status Ditolak. Saat login, pendaftar melihat alasan penolakan. | Siap | | |
| UAT-B6 | Nonaktifkan akun UAT-B4. | Akun tidak bisa login, riwayatnya tetap ada di daftar akun. | Siap | | |
| UAT-B7 | Ubah ambang status stok, lalu buka beranda. | Warna wilayah di peta mengikuti ambang baru. | Siap | | |
| UAT-B8 | Tambah komoditas, instansi, dan gudang baru. | Data baru muncul di daftar dan bisa dipilih di formulir terkait. | Siap | | |
| UAT-B9 | Buka dashboard Superadmin. | Angka akun menunggu, wilayah terdaftar, dan gudang aktif sesuai data. Bagian **Prioritas hari ini** menampilkan stok kritis, laporan menunggu verifikasi, dan pengiriman aktif, masing-masing dengan waktu pembaruan. | Siap | | |

### C. Badan Resmi

| ID | Langkah | Hasil yang diharapkan | Status fitur | Hasil | Catatan |
| --- | --- | --- | --- | --- | --- |
| UAT-C1 | Login sebagai Pengelola. | Panel Badan Resmi menampilkan nama instansi dan daftar gudangnya. | Siap | | |
| UAT-C2 | Buka **Atur cakupan** salah satu gudang, tambah satu kecamatan, jadikan gudang utama. | Kecamatan masuk daftar. Kalau kecamatan itu sudah punya gudang utama lain, sistem menolak dengan pesan jelas. | Siap | | |
| UAT-C3 | Buka **Daftar stok**, saring per gudang dan komoditas. | Tabel hanya berisi stok instansi sendiri, sesuai saringan. | Siap | | |
| UAT-C4 | Catat mutasi **Barang masuk** 500 kg beras. | Saldo stok bertambah 500 kg dan waktu "terakhir diperbarui" berganti ke jam sekarang (WIB). | Siap | | |
| UAT-C5 | Catat mutasi **Penyaluran** melebihi saldo. | Ditolak dengan pesan stok tidak cukup. Saldo tidak berubah. | Siap | | |
| UAT-C6 | Login sebagai Petugas, coba buka halaman catat mutasi. | Akses ditolak (403) karena hanya Pengelola yang boleh mencatat mutasi. | Siap | | |
| UAT-C7 | Verifikasi laporan kebutuhan yang masuk, tolak satu dengan alasan. | Status laporan berubah dan Kepala Wilayah melihat alasannya. | Siap | | |
| UAT-C8 | Buat rencana pengiriman dari laporan terverifikasi, pilih gudang rekomendasi. | Rencana tersimpan dengan nomor resi. | Siap | | |
| UAT-C9 | Setujui pengiriman, lalu berangkatkan dan isi checkpoint. | Stok gudang berkurang saat berangkat. Checkpoint tercatat berurutan. | Siap | | |
| UAT-C10 | Login sebagai Petugas, buka **Pengiriman**, buka `RESI-SIM-BDG-001` yang sudah disetujui, tekan **Berangkatkan**, lalu isi checkpoint dengan foto dari kamera. | Status jadi Dikirim dan stok gudang asal berkurang. Checkpoint muncul berurutan di riwayat dengan waktu WIB. | Siap | | |
| UAT-C11 | Login sebagai Pengelola, buka dashboard. | **Prioritas hari ini** hanya menghitung gudang instansi sendiri: stok kritis, laporan menunggu verifikasi, dan pengiriman aktif dari gudangnya, masing-masing dengan waktu pembaruan. | Siap | | |

### D. Kepala Wilayah

| ID | Langkah | Hasil yang diharapkan | Status fitur | Hasil | Catatan |
| --- | --- | --- | --- | --- | --- |
| UAT-D1 | Login sebagai Kepala Wilayah. | Panel menampilkan nama kecamatan penugasan, bukan kode mentah. | Siap | | |
| UAT-D2 | Buka **Laporan saya**. | Daftar laporan milik wilayah sendiri tampil dengan status masing-masing (data demo: `LPR-DEMO-001` Draf, `002` Diajukan, `003` Ditolak dengan alasan). | Siap | | |
| UAT-D3 | Buat laporan kebutuhan beras untuk 300 KK dengan lampiran foto, simpan sebagai draf, lalu ajukan. | Draf tersimpan. Setelah diajukan, laporan pindah dari status Draf. | Siap | | |
| UAT-D4 | Ubah laporan berstatus Draf, lalu hapus draf lain. | Perubahan tersimpan dan draf terhapus beserta lampirannya. Tombol ubah dan hapus tidak muncul di laporan yang sudah diajukan. | Siap | | |
| UAT-D5 | Konfirmasi penerimaan pengiriman: isi jumlah diterima, alasan selisih, dan foto bukti. | Stok gudang tujuan bertambah sesuai jumlah diterima. Laporan berstatus Selesai bila kebutuhan terpenuhi, atau Diterima sebagian bila masih kurang. | Siap | | |
| UAT-D6 | Buka dashboard Kepala Wilayah. | **Prioritas hari ini** menampilkan komoditas kritis di wilayah sendiri, laporan yang sedang diproses beserta jumlah draf, dan pengiriman aktif menuju wilayah, masing-masing dengan waktu pembaruan. | Siap | | |

### E. Alur ujung ke ujung (demo utama)

Jalankan berurutan setelah semua tiket alur inti di bagian 2 siap. Ini juga naskah demo Sprint Review, sekitar 10 menit. Alur yang sama dijaga tes otomatis `tests/Feature/Demo/AlurDemoTest.php`.

Sebelum tampil, jalankan `php artisan kawan:data-demo --force` supaya stok Lembang kembali KRITIS. Latihan sebaiknya di laptop, karena riwayat penyaluran dari latihan ikut menaikkan rata-rata pemakaian gudang asal.

| Urutan | Peran | Aksi | Yang ditunjukkan ke penonton |
| --- | --- | --- | --- |
| 1 | Pengunjung | Buka beranda, lalu Jawa Barat, Kab. Bandung Barat, Lembang. | Status KRITIS, beras cukup untuk sekitar 9 hari. |
| 2 | Kepala Wilayah | Buat laporan 1.000 kg beras, lalu ajukan. | Laporan masuk ke antrean Badan Resmi dan tidak bisa diubah lagi. |
| 3 | Badan Resmi · Pengelola | Buka **Laporan masuk**, verifikasi, lalu buat rencana pengiriman 600 kg. | Sistem menyarankan Gudang Bulog Dayeuhkolot karena stok Lembang tidak cukup. Nomor resi terbit. |
| 4 | Badan Resmi · Pengelola | Setujui pengiriman. | Stok dicadangkan: stok fisik tetap, stok tersedia berkurang. |
| 5 | Badan Resmi · Petugas | Berangkatkan, isi checkpoint perjalanan, lalu tiba. | Stok fisik gudang asal berkurang 600 kg. |
| 6 | Pengunjung | Lacak dengan nomor resi. | Riwayat checkpoint tanpa data pribadi petugas. |
| 7 | Kepala Wilayah | Konfirmasi 595 kg dengan alasan selisih dan foto. | Laporan menjadi Diterima sebagian, sisa kebutuhan 405 kg. |
| 8 | Pengunjung | Buka lagi Lembang di peta lewat jalur yang sama. | Status membaik menjadi WASPADA, sekitar 15 hari. |
| 9 | Superadmin | Buka dashboard. | Ringkasan stok, laporan, dan pengiriman. |

### F. Pemeriksaan di HP

Ulangi skenario bertanda Siap di HP dengan lebar 360–414px, lalu centang:

- [ ] Tidak ada halaman yang bisa digeser ke samping, termasuk tabel.
- [ ] Menu samping terbuka dari tombol garis tiga dan tertutup setelah memilih menu.
- [ ] Mengetuk kolom isian tidak membuat halaman membesar sendiri (iOS Safari).
- [ ] Tombol utama mudah diketuk dengan jempol.
- [ ] Detail wilayah di peta terbuka sebagai panel bawah dan bisa ditutup.
- [ ] Unggah surat tugas dan foto bisa langsung dari kamera atau galeri.

## 4. Formulir responden

Minimal 5 responden. Usahakan ada perwakilan setiap peran: kepala desa, lurah, atau camat; staf Bulog atau Dinas Ketahanan Pangan; dan warga umum.

Salin satu formulir untuk setiap responden.

```
Responden ke-   :
Nama/inisial    :
Peran           : Kepala Wilayah / Badan Resmi / Pengunjung
Instansi        :
Perangkat       : Laptop / HP (merek, browser)
Tanggal, jam    :
Skenario diuji  : (contoh: UAT-A1–A4, UAT-D1–D4)

Nilai 1 (sangat tidak setuju) sampai 5 (sangat setuju)
1. Saya paham cara memakai aplikasi tanpa dijelaskan panjang.        [  ]
2. Informasi stok dan estimasi hari aman mudah dimengerti.            [  ]
3. Langkah mengajukan atau memproses kebutuhan terasa jelas.          [  ]
4. Pesan galat membantu saya membetulkan isian.                       [  ]
5. Tampilan di HP nyaman dipakai.                                     [  ]
6. Saya mau memakai aplikasi ini untuk pekerjaan sebenarnya.          [  ]

Bagian yang paling membingungkan :
Fitur yang paling berguna        :
Saran                            :
```

### Pelaksanaan 29 Desember 2026

Responden mencoba situs live dan mengisi lembar UAT ringkas. Nama ditulis dengan inisial karena repositori ini publik.

| Responden | Inisial | Mencoba sebagai | Perangkat | Waktu (WIB) |
| --- | --- | --- | --- | --- |
| R1 | FFA | Pengunjung, Kepala Wilayah | Laptop dan HP | 16.25 |
| R2 | MIN | Pengunjung | Laptop, dan mode HP di browser | 16.20–16.35, dicek ulang 16.55 |
| R3 | FC | Pengunjung | Laptop dan HP | 17.05 |
| R4 | RRA | Pengunjung | Laptop | 17.40 |
| R5 | ML | Pengunjung | Laptop, dan mode HP di browser | 17.52 |

Kelimanya mahasiswa atau berasal dari lingkungan kampus. Belum ada perwakilan pemerintah daerah, Bulog, atau Dinas Ketahanan Pangan.

### Hasil tugas menurut isian responden

| No | Tugas | R1 | R2 | R3 | R4 | R5 |
| --- | --- | --- | --- | --- | --- | --- |
| 1 | Melihat sisa hari stok beras di Lembang | Tidak bisa | Bisa sendiri | Bisa sendiri | Bisa sendiri | Bisa sendiri |
| 2 | Melacak resi `RESI-SIM-BDG-001` | Tidak bisa | Bisa sendiri, resi tidak ditemukan | Bisa sendiri | Tidak bisa | Bisa sendiri, resi tidak ditemukan |
| 3 | Mencari kontak petugas pangan untuk Lembang | Tidak bisa | Bisa sendiri, kontak belum ada | Bisa sendiri | Bisa sendiri | Bisa sendiri, kontak belum ada |
| 4 | Membuka dan membaca artikel | Bisa sendiri | Bisa sendiri | Bisa sendiri | Bisa sendiri | Bisa sendiri |
| 5 | Menyimpan draf laporan beras 1.000 kg | Bisa sendiri | Tidak bisa, tanpa akun | Bisa sendiri | Dibantu | Tidak dicoba, tanpa akun |
| 6 | Mengubah draf jadi 800 kg lalu mengajukannya | Bisa sendiri | Tidak bisa, tanpa akun | Bisa sendiri | Dibantu | Tidak dicoba, tanpa akun |
| 7 | Mencari laporan yang ditolak beserta alasannya | Tidak bisa | Tidak bisa, tanpa akun | Dibantu | Dibantu | Tidak dicoba, tanpa akun |
| 8 | Membuka peta dan halaman Lacak di HP | Bisa sendiri | Bisa sendiri | Bisa sendiri | Bisa sendiri | Bisa sendiri |

Catatan pembacaan:

- Resi contoh dan kontak Lembang belum ada di situs live pada hari itu. Isian "Bisa sendiri" dari R3 di tugas 2 dan 3, serta dari R4 di tugas 3, berbeda dari data tersebut.
- R3 dan R4 hanya mencentang Pengunjung, padahal tugas 5 sampai 7 memakai akun Kepala Wilayah.
- R5 tidak mencoba tugas 5 sampai 7 dan tidak menilai P3 karena tidak memegang akun.

### Rekap nilai

| Responden | Mencoba sebagai | P1 | P2 | P3 | P4 | P5 | P6 | Rata-rata |
| --- | --- | --- | --- | --- | --- | --- | --- | --- |
| R1 | Pengunjung, Kepala Wilayah | 4 | 4 | 5 | 4 | 3 | 4 | 4,0 |
| R2 | Pengunjung | 4 | 3 | Tidak diisi | 4 | 4 | 3 | 3,6 |
| R3 | Pengunjung | 4 | 5 | 5 | 5 | 4 | 5 | 4,7 |
| R4 | Pengunjung | 4 | 4 | 4 | 4 | 4 | 4 | 4,0 |
| R5 | Pengunjung | 4 | 4 | Tidak diisi | 4 | 3 | 4 | 3,8 |
| **Rata-rata** | | **4,0** | **4,0** | **4,7** | **4,2** | **3,6** | **4,0** | **4,0** |

Rata-rata keseluruhan dihitung dari 28 jawaban. P5 (tampilan di HP) belum mencapai target dan dicatat sebagai T-19.

Target: rata-rata setiap pertanyaan minimal 4,0. Pertanyaan di bawah target masuk log temuan dengan prioritas Sedang.

## 5. Log temuan

Prioritas:

- **Tinggi**: alur inti tidak bisa diselesaikan atau data salah. Wajib diperbaiki sebelum demo.
- **Sedang**: alur bisa selesai tapi membingungkan atau lambat. Diperbaiki di Sprint 4.
- **Rendah**: kosmetik. Masuk backlog.

Temuan audit internal HP tanggal 8 Desember 2026 di lebar 375px (bukan hasil UAT dengan responden) sudah dicatat di bawah. T-13 sampai T-15 berasal dari uji coba internal alur demo tanggal 28 Desember 2026, dan T-16 sampai T-18 dari audit tampilan tanggal 29 Desember 2026. T-01 sampai T-18 bukan hasil responden. T-19 sampai T-31 berasal dari UAT tanggal 29 Desember 2026.

| ID | Sumber | Halaman | Temuan | Prioritas | PIC | Tiket | Status |
| --- | --- | --- | --- | --- | --- | --- | --- |
| T-01 | Audit HP | Semua formulir | Teks kolom isian 14px membuat iOS Safari memperbesar halaman saat kolom diketuk. | Sedang | Hadid | PSKE-147 | Diperbaiki: 16px di layar < 768px |
| T-02 | Audit HP | Rincian akun, atur cakupan gudang | Kode tiket internal (PSKE-35/36/37, PSKE-49/50/51, Layar M-12) terlihat pengguna. | Rendah | Hadid | PSKE-147 | Diperbaiki |
| T-03 | Audit HP | Panel Badan Resmi | Teks "(Layar M-12)" dan label "Sprint 3 · PBI-21" masih terlihat. | Rendah | Hadid | PSKE-146 | Diperbaiki (PR #52) |
| T-04 | Audit HP | Daftar stok | Tabel 11 kolom (±1130px) hanya bisa dibaca dengan geser ke samping di HP. | Sedang | Hadid | PSKE-147 | Diperbaiki (PR #54): tiap baris jadi kartu label–nilai di layar < 768px |
| T-05 | Audit HP | Verifikasi akun | Tab status terpotong di HP tanpa tanda bahwa bisa digeser. | Rendah | Hadid | PSKE-147 | Diperbaiki (PR #55): tab dilipat ke baris kedua, tinggi 44px |
| T-06 | Audit HP | Header panel | Tinggi tautan logo 28px, di bawah anjuran 44px untuk area ketuk. | Rendah | Hadid | PSKE-147 | Diperbaiki (PR #55): tinggi 44px |
| T-07 | Audit HP | Beranda | Pilihan komoditas di atlas teksnya 14px, iOS Safari memperbesar halaman saat diketuk. | Sedang | Hadid | PSKE-147 | Diperbaiki: 16px di layar < 768px |
| T-08 | Audit HP | Daftar pengiriman | Filter status terpotong; "Dalam perjalanan" dan "Tiba di tujuan" di luar layar. | Sedang | Hadid | PSKE-147 | Diperbaiki (PR #56): filter dilipat ke baris kedua, tinggi 44px |
| T-09 | Audit HP | Pengiriman, rincian akun | Tanggal tampil dalam bahasa Inggris ("09 Dec 2026"). | Rendah | Hadid | PSKE-147 | Diperbaiki (PR #56): "09 Des 2026" |
| T-10 | Audit HP | Akun, master gudang, wilayah, laporan, gudang instansi, cakupan, instansi, komoditas | Tabel lebar (450–894px) masih harus digeser ke samping. Di akun dan master gudang kolom Aksi di luar layar. | Sedang | Hadid | PSKE-147 | Sebagian: akun, master gudang, instansi, komoditas, wilayah, cakupan, dan panel instansi sudah jadi kartu. Tabel laporan, artikel, kontak, dan pengiriman menyusul lewat T-16 |
| T-11 | Audit HP | Tautan kembali, filter laporan | Tombol kecil (`btn-sm`) tingginya 32px, di bawah anjuran 44px. | Rendah | | | Terbuka |
| T-12 | Audit HP | Login, atur cakupan | Area ketuk "Ingat saya" 22px. Kode gudang di atur cakupan teksnya di bawah 12px. | Rendah | | | Terbuka |
| T-13 | Uji coba internal | Buat dan ubah laporan | Jumlah yang ditulis `1.000` tersimpan sebagai 1 tanpa peringatan. | Tinggi | Hadid | PSKE-167 | Diperbaiki: titik dibaca sebagai pemisah ribuan |
| T-14 | Uji coba internal | Catat mutasi, rencana pengiriman, penerimaan | Kolom angka juga membaca `1.000` sebagai 1. Di penerimaan selisihnya langsung terlihat. | Sedang | Hadid | PSKE-167 | Diperbaiki: titik dibaca sebagai pemisah ribuan di ketiga formulir |
| T-15 | Uji coba internal | Buat rencana pengiriman | Jumlah otomatis tampil `1000.000`, terbaca seperti satu juta. | Sedang | Hadid | PSKE-167 | Diperbaiki: tampil `1000` |
| T-16 | Audit tampilan | Semua halaman | Teks dan tombol keluar layar di HP, tablet, dan laptop 1280px: header beranda, detail pengiriman, detail akun, tabel stok, laporan, artikel, dan kontak. Nama akun di menu samping terpotong. | Tinggi | Hadid | PSKE-167 | Diperbaiki: tidak ada halaman yang melebar di 360–1536px, tabel jadi kartu di bawah 1280px |
| T-17 | Audit tampilan | Beranda | Tombol perbesar peta menutupi angka di panel detail. | Sedang | Hadid | PSKE-167 | Diperbaiki: tombol bergeser saat panel terbuka |
| T-18 | Uji coba internal | Semua unggahan | Foto dari kamera HP ditolak karena batas 2 sampai 5 MB. | Sedang | Hadid | PSKE-167 | Diperbaiki: batas semua unggahan 100 MB |
| T-19 | UAT (R1, R2) | Semua halaman publik di HP | Menu halaman hilang di HP, jadi harus menggulir ke footer. Nilai P5 rata-rata 3,6. | Sedang | Hadid | PSKE-167 | Diperbaiki (PR #87) |
| T-20 | UAT (R1) | Buat laporan | Baris komoditas bertambah setiap validasi gagal. | Sedang | Hadid | PSKE-167 | Diperbaiki (PR #87) |
| T-21 | UAT (R1) | Artikel | Halaman artikel tidak punya footer. | Rendah | Hadid | PSKE-167 | Diperbaiki (PR #87) |
| T-22 | UAT (R2) | Beranda | Status Jawa Barat "Belum bisa dihitung", padahal kecamatannya Aman. | Tinggi | Hadid | PSKE-167 | Diperbaiki: di situs live Jawa Barat dan Lembang sama-sama Aman |
| T-23 | UAT (R2) | Beranda | Jam pembaruan data tidak sesuai WIB. | Sedang | Hadid | PSKE-167 | Diperbaiki (PR #91) |
| T-24 | UAT (R1, R3, R4) | Beranda | Mencari kecamatan harus bertahap dari provinsi. | Sedang | Hadid | PSKE-167 | Sebagian (PR #91): petunjuk cara membuka wilayah ditambahkan. Pencarian langsung ke kecamatan belum ada |
| T-25 | UAT (R1, R2, R5) | Beranda di HP | Ikon gudang bertumpuk saat peta dijauhkan. | Rendah | Hadid | PSKE-167 | Diperbaiki (PR #91): ikon mengecil saat peta dijauhkan. Belum dicek ulang di HP |
| T-26 | UAT (R1, R2, R5) | Artikel | Subjudul dan poin tampil sebagai teks biasa. | Rendah | Hadid | PSKE-167 | Sebagian (PR #91): penanda `##` dan `-` didukung, tetapi artikel yang sudah terbit belum memakainya |
| T-27 | UAT (R1, R2, R4, R5) | Lacak, kontak | Resi contoh dan kontak Lembang tidak ada di situs live. | Sedang | | | Terbuka: datanya belum diisi |
| T-28 | UAT (R2) | Beranda | Istilah "Riwayat kurang" sulit dipahami. | Rendah | | | Terbuka |
| T-29 | UAT (R1) | Beranda | Kecamatan yang dipilih kembali ke item pertama saat tab indikator diganti. | Rendah | | | Belum dicek ulang |
| T-30 | UAT (R5) | Beranda | Angka stok gudang bersama dan kebutuhan kecamatan sulit dibedakan. | Sedang | | | Terbuka |
| T-31 | UAT (R5) | Beranda | Panah pada filter komoditas tampil ganda. | Rendah | | | Tidak muncul saat dicek ulang di situs live |

## 6. Bukti

- [ ] Foto atau tangkapan layar sesi UAT (wajah responden disamarkan bila tidak ada izin). Baru ada dari R4.
- [x] Formulir responden yang sudah diisi (minimal 5). Terkumpul 5, disimpan kelompok dan tidak diunggah karena memuat nama lengkap.
- [x] Rekap nilai di bagian 4 untuk 5 responden.
- [x] Log temuan di bagian 5.
- [x] Tautan PR perbaikan: [#87](https://github.com/PPL-SI4809-KEL-E/kawan-pangan/pull/87), [#90](https://github.com/PPL-SI4809-KEL-E/kawan-pangan/pull/90), [#91](https://github.com/PPL-SI4809-KEL-E/kawan-pangan/pull/91).
