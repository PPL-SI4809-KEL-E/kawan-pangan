<?php

use App\Http\Controllers\Admin\AkunController;
use App\Http\Controllers\Admin\AmbangStatusController;
use App\Http\Controllers\Admin\GudangController;
use App\Http\Controllers\Admin\InstansiController;
use App\Http\Controllers\Admin\KomoditasController;
use App\Http\Controllers\Admin\WilayahController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\OpsiRegistrasiController;
use App\Http\Controllers\Auth\RegistrasiController;
use App\Http\Controllers\CakupanGudangController;
use App\Http\Controllers\DaftarStokController;
use App\Http\Controllers\DrafPenerimaanController;
use App\Http\Controllers\KontakController;
use App\Http\Controllers\LacakPengirimanController;
use App\Http\Controllers\MutasiStokController;
use App\Http\Controllers\Panel\ArtikelController;
use App\Http\Controllers\PanelController;
use App\Http\Controllers\PengirimanController;
use App\Http\Controllers\PetaChoroplethController;
use App\Http\Controllers\Publik\ArtikelPublikController;
use App\Http\Controllers\Publik\KontakPublikController;
use App\Http\Controllers\RencanaPengirimanController;
use App\Http\Controllers\VerifikasiLaporanController;
use App\Http\Controllers\Wilayah\BuatLaporanController;
use App\Http\Controllers\Wilayah\LaporanSayaController;
use App\Http\Middleware\SuperadminAktif;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
|
| Here is where you can register web routes for your application. These
| routes are loaded by the RouteServiceProvider and all of them will
| be assigned to the "web" middleware group. Make something great!
|
*/

// PSKE-69 + PSKE-106: beranda choropleth per level dengan ambang status Superadmin.
Route::get('/', [PetaChoroplethController::class, 'beranda']);

// PBI-25 · Lacak pengiriman publik dengan nomor resi (PSKE-143), dibatasi per IP agar resi tidak ditebak massal.
Route::get('/lacak', [LacakPengirimanController::class, 'index'])
    ->middleware('throttle:lacak')
    ->name('lacak.index');

// PBI-27 · Artikel dan kontak publik tanpa login (PSKE-144).
Route::get('/artikel', [ArtikelPublikController::class, 'index'])->name('artikel.index');
Route::get('/artikel/{artikel}', [ArtikelPublikController::class, 'show'])->whereNumber('artikel')->name('artikel.show');
Route::get('/kontak', [KontakPublikController::class, 'index'])->name('kontak.index');
// PBI-26 · Pilihan wilayah untuk pencarian kontak bertingkat (PSKE-151).
Route::get('/kontak/opsi-wilayah', [KontakPublikController::class, 'opsiWilayah'])->name('kontak.opsi-wilayah');

// PBI-04 & PBI-05 · Autentikasi Pengunjung (Tamu)
Route::middleware('guest')->group(function () {
    // PBI-04 · Login (PSKE-16, PSKE-31, PSKE-98)
    Route::get('/login', [LoginController::class, 'create'])->name('login');
    Route::post('/login', [LoginController::class, 'store'])->middleware('throttle:login');

    // PBI-05 · Registrasi akun dengan surat tugas (PSKE-100)
    Route::get('/registrasi', [RegistrasiController::class, 'create'])->name('registrasi.create');
    Route::post('/registrasi', [RegistrasiController::class, 'store'])
        ->middleware('throttle:registrasi')
        ->name('registrasi.store');
    Route::get('/registrasi/terkirim', [RegistrasiController::class, 'terkirim'])->name('registrasi.terkirim');
    Route::get('/registrasi/opsi/wilayah', [OpsiRegistrasiController::class, 'wilayah'])->name('registrasi.opsi.wilayah');
    Route::get('/registrasi/opsi/instansi', [OpsiRegistrasiController::class, 'instansi'])->name('registrasi.opsi.instansi');
});

// PBI-04 · Logout (PSKE-34)
Route::post('/logout', [LoginController::class, 'destroy'])
    ->middleware('auth')
    ->name('logout');

// PBI-29 / PSKE-161 · Tandai notifikasi sebagai sudah dibaca oleh penerimanya
Route::post('/panel/notifikasi/{notifikasi}/dibaca', [PanelController::class, 'tandaiNotifikasiDibaca'])
    ->middleware('auth')
    ->whereNumber('notifikasi')
    ->name('panel.notifikasi.dibaca');

// PBI-04 · Panel Sederhana per Role (PSKE-31)
Route::middleware(['auth', 'role:SUPERADMIN'])->prefix('admin')->name('admin.')->group(function () {
    Route::get('/', [PanelController::class, 'admin'])->name('dashboard');
});

Route::middleware(['auth', 'role:KEPALA_WILAYAH'])->prefix('panel/wilayah')->name('panel.wilayah')->group(function () {
    Route::get('/', [PanelController::class, 'wilayah']);
    Route::get('/penerimaan', [DrafPenerimaanController::class, 'index'])->name('.penerimaan.index');
    Route::get('/penerimaan/{pengiriman}', [DrafPenerimaanController::class, 'edit'])->name('.penerimaan.edit');
    Route::put('/penerimaan/{pengiriman}', [DrafPenerimaanController::class, 'simpan'])->name('.penerimaan.simpan');
});

// PBI-19 · Ubah, hapus, dan pantau laporan kebutuhan milik wilayah (PSKE-108)
Route::middleware(['auth', 'role:KEPALA_WILAYAH'])->prefix('panel/wilayah/laporan')->name('panel.wilayah.laporan.')->group(function () {
    // PSKE-119 · Layar M-08 daftar dan pantau status laporan
    Route::get('/', [LaporanSayaController::class, 'index'])->name('index');

    // PBI-18 / PSKE-94 · Buat draf dan ajukan laporan kebutuhan
    Route::get('/buat', [BuatLaporanController::class, 'create'])->name('create');
    Route::post('/', [BuatLaporanController::class, 'store'])->name('store');
    Route::post('/{laporan}/ajukan', [BuatLaporanController::class, 'ajukan'])->whereNumber('laporan')->name('ajukan');

    // PSKE-121 · Layar M-09 detail laporan dan unduh lampiran privat
    Route::get('/{laporan}', [LaporanSayaController::class, 'show'])->whereNumber('laporan')->name('show');
    Route::get('/{laporan}/lampiran/{lampiran}', [LaporanSayaController::class, 'unduhLampiran'])
        ->whereNumber(['laporan', 'lampiran'])
        ->name('lampiran');

    // PSKE-120 · Ubah dan hapus laporan, hanya selama status DRAF
    Route::get('/{laporan}/ubah', [LaporanSayaController::class, 'edit'])->whereNumber('laporan')->name('edit');
    Route::put('/{laporan}', [LaporanSayaController::class, 'update'])->whereNumber('laporan')->name('update');
    Route::delete('/{laporan}', [LaporanSayaController::class, 'destroy'])->whereNumber('laporan')->name('destroy');
});

Route::middleware(['auth', 'role:BADAN_RESMI'])->prefix('panel/instansi')->group(function () {
    Route::get('/', [PanelController::class, 'instansi'])->name('panel.instansi');

    // PBI-13 · Layar M-11 daftar stok per gudang dan komoditas
    Route::get('/stok', [DaftarStokController::class, 'index'])->name('panel.instansi.stok.index');

    // PSKE-107 · Catat mutasi stok oleh pengelola instansi (memakai LayananStok dari PSKE-52)
    Route::get('/stok/mutasi', [MutasiStokController::class, 'create'])->name('panel.instansi.stok.mutasi.create');
    Route::post('/stok/mutasi', [MutasiStokController::class, 'store'])->name('panel.instansi.stok.mutasi.store');

    // PBI-20 / PSKE-109 · Layar M-13 laporan masuk: verifikasi, tolak, dan tutup
    Route::prefix('laporan')->name('panel.instansi.laporan.')->group(function () {
        Route::get('/', [VerifikasiLaporanController::class, 'index'])->name('index');
        Route::get('/{laporan}', [VerifikasiLaporanController::class, 'show'])->whereNumber('laporan')->name('show');
        Route::get('/{laporan}/lampiran/{lampiran}', [VerifikasiLaporanController::class, 'unduhLampiran'])
            ->whereNumber(['laporan', 'lampiran'])
            ->name('lampiran');
        Route::post('/{laporan}/verifikasi', [VerifikasiLaporanController::class, 'verifikasi'])->whereNumber('laporan')->name('verifikasi');
        Route::post('/{laporan}/tolak', [VerifikasiLaporanController::class, 'tolak'])->whereNumber('laporan')->name('tolak');
        Route::post('/{laporan}/tutup', [VerifikasiLaporanController::class, 'tutup'])->whereNumber('laporan')->name('tutup');
    });

    // PBI-24 / PSKE-113 · Berangkatkan pengiriman dan update checkpoint oleh petugas/pengelola
    Route::prefix('pengiriman')->name('panel.instansi.pengiriman.')->group(function () {
        Route::get('/', [PengirimanController::class, 'index'])->name('index');

        // PBI-21 / PSKE-110 · Rencana pengiriman, rekomendasi gudang, dan resi
        Route::get('/buat', [RencanaPengirimanController::class, 'create'])->name('create');
        Route::post('/', [RencanaPengirimanController::class, 'store'])->name('store');
        Route::get('/rekomendasi/{laporan}', [RencanaPengirimanController::class, 'rekomendasi'])->whereNumber('laporan')->name('rekomendasi');

        Route::get('/{pengiriman}', [PengirimanController::class, 'show'])->whereNumber('pengiriman')->name('show');
        Route::post('/{pengiriman}/setujui', [PengirimanController::class, 'setujui'])->whereNumber('pengiriman')->name('setujui');
        Route::post('/{pengiriman}/batalkan', [PengirimanController::class, 'batalkan'])->whereNumber('pengiriman')->name('batalkan');
        Route::post('/{pengiriman}/berangkat', [PengirimanController::class, 'berangkatkan'])->whereNumber('pengiriman')->name('berangkat');
        Route::post('/{pengiriman}/checkpoint', [PengirimanController::class, 'simpanCheckpoint'])->whereNumber('pengiriman')->name('checkpoint.store');
        Route::get('/{pengiriman}/checkpoint/{checkpoint}/foto', [PengirimanController::class, 'fotoCheckpoint'])->name('checkpoint.foto');
    });

    // PSKE-48 / Layar M-12 · Atur cakupan gudang oleh pengelola instansi (PSKE-49, PSKE-50, PSKE-51)
    Route::prefix('gudang/{gudang}/cakupan')->name('panel.instansi.gudang.cakupan.')->group(function () {
        Route::get('/', [CakupanGudangController::class, 'index'])->name('index');
        Route::post('/', [CakupanGudangController::class, 'store'])->name('store');
        Route::patch('/{cakupan}/utama', [CakupanGudangController::class, 'toggleUtama'])->name('toggle-utama');
        Route::delete('/{cakupan}', [CakupanGudangController::class, 'destroy'])->name('destroy');
    });

    // PBI-27 · Kelola artikel dan kontak oleh pengelola Badan Resmi (PSKE-144)
    Route::resource('artikel', ArtikelController::class)->names('panel.instansi.artikel');
    Route::resource('kontak', KontakController::class)->except('show')->names('panel.instansi.kontak');
});

// PBI-08 · Master wilayah Kemendagri (PSKE-19).
Route::middleware(SuperadminAktif::class)->prefix('admin/wilayah')->name('admin.wilayah.')->group(function () {
    Route::get('/', [WilayahController::class, 'index'])->name('index');
    Route::get('/template', [WilayahController::class, 'template'])->name('template');
    Route::post('/impor', [WilayahController::class, 'impor'])->name('impor');
    Route::get('/{wilayah}/edit', [WilayahController::class, 'edit'])->name('edit');
    Route::patch('/{wilayah}', [WilayahController::class, 'update'])->name('update');
});

Route::middleware(SuperadminAktif::class)->prefix('admin')->name('admin.')->group(function () {
    // PBI-06 · Verifikasi akun dan penugasan (PSKE-17).
    Route::prefix('akun')->name('akun.')->group(function () {
        Route::get('/', [AkunController::class, 'index'])->name('index');
        Route::get('/cari-wilayah', [AkunController::class, 'cariWilayah'])->name('cari-wilayah');
        Route::get('/{user}', [AkunController::class, 'show'])->name('show');
        Route::get('/{user}/surat-tugas', [AkunController::class, 'unduhSuratTugas'])->name('unduh-surat-tugas');
        Route::post('/{user}/aktivasi', [AkunController::class, 'aktivasi'])->name('aktivasi');
        Route::post('/{user}/tolak', [AkunController::class, 'tolak'])->name('tolak');
        Route::post('/{user}/nonaktifkan', [AkunController::class, 'nonaktifkan'])->name('nonaktifkan');
        Route::post('/{user}/aktifkan-lagi', [AkunController::class, 'aktifkanLagi'])->name('aktifkan-lagi');
    });

    Route::get('ambang-status', [AmbangStatusController::class, 'edit'])->name('ambang-status.edit');
    Route::patch('ambang-status', [AmbangStatusController::class, 'update'])->name('ambang-status.update');
    Route::resource('komoditas', KomoditasController::class)->parameters(['komoditas' => 'komoditas'])->except('show');
    Route::resource('instansi', InstansiController::class)->except('show');
    Route::get('gudang/opsi-wilayah', [GudangController::class, 'opsiWilayah'])->name('gudang.opsi-wilayah');
    Route::patch('gudang/{gudang}/status', [GudangController::class, 'status'])->name('gudang.status');

    // PSKE-48 / Layar M-12 · Atur cakupan gudang oleh superadmin
    Route::prefix('gudang/{gudang}/cakupan')->name('gudang.cakupan.')->group(function () {
        Route::get('/', [CakupanGudangController::class, 'index'])->name('index');
        Route::post('/', [CakupanGudangController::class, 'store'])->name('store');
        Route::patch('/{cakupan}/utama', [CakupanGudangController::class, 'toggleUtama'])->name('toggle-utama');
        Route::delete('/{cakupan}', [CakupanGudangController::class, 'destroy'])->name('destroy');
    });

    Route::resource('gudang', GudangController::class)->except('show');
    Route::resource('kontak', KontakController::class)->except('show');

    // Rencana pengiriman, rekomendasi gudang, dan resi untuk superadmin
    Route::prefix('pengiriman')->name('pengiriman.')->group(function () {
        Route::get('/', [PengirimanController::class, 'index'])->name('index');
        Route::get('/buat', [RencanaPengirimanController::class, 'create'])->name('create');
        Route::post('/', [RencanaPengirimanController::class, 'store'])->name('store');
        Route::get('/rekomendasi/{laporan}', [RencanaPengirimanController::class, 'rekomendasi'])->whereNumber('laporan')->name('rekomendasi');
        Route::get('/{pengiriman}', [PengirimanController::class, 'show'])->whereNumber('pengiriman')->name('show');
        Route::post('/{pengiriman}/setujui', [PengirimanController::class, 'setujui'])->whereNumber('pengiriman')->name('setujui');
        Route::post('/{pengiriman}/batalkan', [PengirimanController::class, 'batalkan'])->whereNumber('pengiriman')->name('batalkan');
        Route::get('/{pengiriman}/checkpoint/{checkpoint}/foto', [PengirimanController::class, 'fotoCheckpoint'])->name('checkpoint.foto');
    });
});
