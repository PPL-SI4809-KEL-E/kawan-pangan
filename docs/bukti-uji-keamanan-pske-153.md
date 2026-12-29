# Bukti Uji Akses dan Keamanan (PSKE-153)

Dokumen ini mencatat hasil pengujian akses dan keamanan untuk **PSKE-153 (PBI-31)** yang mencakup **PSKE-163**, **PSKE-164**, dan **PSKE-165**.

## Ringkasan Eksekusi

- **Perintah uji:** `php artisan test tests/Feature/Keamanan tests/Feature/Otorisasi`
- **Hasil:** **27 passed (167 assertions)**, 0 failed.

## Rincian Cakupan Uji

### 1. PSKE-163 — Pembatasan Akses Wilayah & Penugasan Pengiriman
Dicakup oleh `tests/Feature/Otorisasi/PeriksaRoleTest.php`:
- **Akses lintas wilayah ditolak (`PSKE-38`):** Kepala wilayah A ditolak mengakses data/laporan wilayah B (`403 Forbidden`).
- **Akses stok instansi (`PSKE-39`):** Pengelola hanya dapat mengubah stok gudang milik instansinya sendiri.
- **Akses pengiriman petugas (`PSKE-40`):** Petugas yang tidak ditugaskan ditolak mengubah pengiriman (`403 Forbidden`).
- **Isolasi role & status akun:** Tamu diarahkan ke login, akun belum aktif/nonaktif/ditolak/menunggu dikeluarkan dan dialihkan ke login, serta respons `403` tidak membocorkan data privat.

### 2. PSKE-164 — CSRF, Sanitasi Input Berbahaya (XSS), dan Rate Limit Login
Dicakup oleh `tests/Feature/Keamanan/UjiKeamananFormDanLoginTest.php`:
- **Formulir tanpa token CSRF ditolak:** `ValidateCsrfToken` menolak request `POST` tanpa token CSRF (`TokenMismatchException` / status `419`, `tokensMatch === false`).
- **Input berbahaya tidak dijalankan (XSS):** Payload `<script>alert('xss')</script>` pada data kontak di-escape menjadi `&lt;script&gt;alert(&#039;xss&#039;)&lt;/script&gt;` saat dirender di `/kontak` dan tidak dieksekusi sebagai skrip.
- **Login berulang dibatasi:** Percobaan login gagal berulang kali ke `/login` dibatasi oleh rate limiter.

### 3. Keamanan Tambahan (Header & Halaman Error)
Dicakup oleh `tests/Feature/Keamanan/HeaderKeamananTest.php` dan `tests/Feature/Keamanan/HalamanErrorTest.php`:
- Header keamanan dikirim pada halaman publik, login, admin, redirect, `403`, dan streamed response.
- Halaman error `403`, `404`, `419`, `429`, dan `500` terender dengan rapi tanpa membocorkan informasi sensitif.
