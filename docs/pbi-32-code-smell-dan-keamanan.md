# Pengecekan Code Smell dan Keamanan

Pengecekan sebelum pengumpulan Tubes, sesuai arahan Asisten Praktikum PPL 2026.
Kode yang diperiksa: `main` di commit `e99b9da` (11 Desember 2026), folder `app/` (62 berkas PHP, 60 kelas, 4.567 SLOC).

## 1. Keamanan (Trivy)

Perintah: `trivy fs .` di root project, Trivy 0.77.0. Sebagai pembanding juga dijalankan `composer audit` dan `npm audit`.

| Pemeriksaan | Sebelum | Sesudah |
|---|---|---|
| Trivy, celah dependency | 2 MEDIUM di `nesbot/carbon` 3.15.1 | 0 |
| Trivy, secret (API key, password) | 0 | 0 |
| `composer audit` | 17 advisory (laravel/framework, guzzlehttp/guzzle, league/commonmark) | 0 |
| `npm audit` | 0 | 0 |

Perbaikan:

* Update patch/minor tanpa ganti versi mayor: `laravel/framework` 12.74.0 → 12.77.0, `guzzlehttp/guzzle` 7.16.1 → 7.18.0, `league/commonmark` 2.10.4 → 2.10.12, `nesbot/carbon` 3.15.1 → 3.15.2, beserta dependensinya (Symfony tetap 7.4).
* `composer.json` diberi `config.platform.php = 8.2.0`. Tanpa ini, Composer di laptop dengan PHP 8.4+ akan memasang Symfony 8, padahal CI dan minimum project memakai PHP 8.2.
* Pengecekan ulang 22 Desember 2026: ada advisory baru sejak 16 Desember. Ditutup dengan `symfony/*` 7.4.26 → 7.4.27, `guzzlehttp/guzzle` 7.18.0 → 7.19.1, `league/commonmark` 2.10.12 → 2.11.1, dan `laravel/pint` 1.30.4 → 1.30.7. Hasil `composer audit` kembali 0.
* `.env` tidak ikut di-commit. Tidak ada berkas kunci atau kredensial yang di-track git.

## 2. Code smell (Code Smell Explorer)

Alat dari asisten dijalankan pada seluruh `app/`. Bawaan alat ini memakai daftar berkas proyek lain (Yii), jadi daftar berkasnya diganti agar membaca `app/**/*.php` dan namespace `App\`. Logika deteksi tidak diubah.

Ringkasan: 146 temuan, terdiri dari P1 = 1, P2 = 11, P3 = 34, P4 = 58, P5 = 42. P1 berarti paling mendesak, P5 paling ringan.

Sebagian besar P4/P5 adalah pola wajar di Laravel, misalnya:

* *shotgun surgery* pada model yang dipakai banyak kelas;
* *lazy class* pada middleware atau policy kecil;
* *message chains* dari query builder.

Prioritas perbaikan ada di P1 dan P2:

| Prioritas | Smell | Kelas | Bukti | Pemilik kode |
|---|---|---|---|---|
| P1 | Long method | `Services\ImporWilayah::impor` | 110 SLOC, CC 42, nesting 5 | Syamsul |
| P2 | Long method, large class, long parameter list, feature envy | `Services\LayananPetaChoropleth` | `susunRingkasanWilayah` 174 SLOC, 12 parameter; kelas 541 SLOC, WMC 101 | Naufan |
| P2 | Long parameter list | `Services\LayananStok` | `eksekusiMutasiTerkunci` dan `simpanPerubahanSaldo` 9 parameter; `$keterangan/$refOperasi/$waktu` selalu berpasangan | Rizky |
| P2 | Duplicated code | `Models\Cadangan`, `MutasiStok`, `Stok` | 43–60% baris adalah klon antar-model | Calista |
| P2 | Duplicated code | `Models\Laporan`, `Models\Pengiriman` | blok klon yang sama dengan model stok | Hafizh, Naufan |
| P2 | Duplicated code | `Http\Requests\LokasiMasterRequest` | 74% baris sama dengan `KomoditasRequest` dan `RegistrasiRequest` | Syamsul |

Saran refactoring:

* **ImporWilayah:** pecah `impor()` menjadi `bacaHeader()`, `validasiBaris()`, dan `simpanBertahap()`.
* **LayananPetaChoropleth:** satukan 12 parameter `susunRingkasanWilayah` ke satu objek data, lalu pindahkan perhitungan gudang ke kelas sendiri.
* **LayananStok:** buat objek `KonteksMutasi` berisi keterangan, ref operasi, dan waktu (*introduce parameter object*).
* **Model:** pindahkan scope atau label status yang sama ke trait bersama, misalnya `PunyaScopeWilayah`.
* **FormRequest:** pindahkan aturan validasi yang sama ke trait atau kelas dasar.

Hasil interaktif (overview, tabel kelas, metrik, kode sumber) bisa dibuka dari `index.html` di folder hasil Code Smell Explorer.
