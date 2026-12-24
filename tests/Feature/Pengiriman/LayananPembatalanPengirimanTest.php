<?php

namespace Tests\Feature\Pengiriman;

use App\Enums\Role;
use App\Enums\StatusAkun;
use App\Models\Cadangan;
use App\Models\DetailPengiriman;
use App\Models\Gudang;
use App\Models\Instansi;
use App\Models\Komoditas;
use App\Models\Pengiriman;
use App\Models\Stok;
use App\Models\User;
use App\Models\Wilayah;
use App\Services\LayananPembatalanPengiriman;
use App\Services\LayananPersetujuanPengiriman;
use App\Services\LayananStok;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class LayananPembatalanPengirimanTest extends TestCase
{
    use RefreshDatabase;

    private LayananStok $layananStok;

    private LayananPersetujuanPengiriman $layananPersetujuan;

    private LayananPembatalanPengiriman $layananPembatalan;

    protected function setUp(): void
    {
        parent::setUp();
        $this->layananStok = new LayananStok;
        $this->layananPersetujuan = new LayananPersetujuanPengiriman($this->layananStok);
        $this->layananPembatalan = new LayananPembatalanPengiriman;
    }

    /**
     * @return array{
     *     instansi: Instansi,
     *     gudang: Gudang,
     *     beras: Komoditas,
     *     minyak: Komoditas,
     *     stokBeras: Stok,
     *     stokMinyak: Stok,
     *     pengelola: User,
     *     petugas: User,
     *     pengiriman: Pengiriman
     * }
     */
    private function siapkanSkenario(
        string $status = Pengiriman::STATUS_DIRENCANAKAN,
        string $fisikBeras = '500.000',
        string $fisikMinyak = '100.000',
        string $kirimBeras = '350.000',
        string $kirimMinyak = '80.000',
    ): array {
        Wilayah::firstOrCreate(['kode' => '32'], ['nama' => 'Jawa Barat', 'kode_induk' => null]);
        Wilayah::firstOrCreate(['kode' => '32.04'], ['nama' => 'Kab. Bandung', 'kode_induk' => '32']);
        Wilayah::firstOrCreate(['kode' => '32.04.12'], ['nama' => 'Dayeuhkolot', 'kode_induk' => '32.04']);

        $instansi = Instansi::create([
            'nama' => 'Bulog Bandung',
            'alamat' => 'Jl. Soekarno Hatta',
            'latitude' => -6.95,
            'longitude' => 107.63,
            'aktif' => true,
        ]);

        $gudang = Gudang::create([
            'kode_gudang' => 'GDG-BATAL-01',
            'nama' => 'Gudang Utama Dayeuhkolot',
            'instansi_id' => $instansi->id,
            'kode_wilayah' => '32.04.12',
            'alamat' => 'Jl. Raya Dayeuhkolot',
            'latitude' => -6.98,
            'longitude' => 107.62,
            'aktif' => true,
        ]);

        $beras = Komoditas::create(['nama' => 'Beras Medium', 'satuan' => 'kg']);
        $minyak = Komoditas::create(['nama' => 'Minyak Goreng', 'satuan' => 'liter']);

        $stokBeras = Stok::create([
            'gudang_id' => $gudang->id,
            'komoditas_id' => $beras->id,
            'jumlah_fisik_layak' => $fisikBeras,
            'mulai_pencatatan_lengkap' => now()->subDays(30)->toDateString(),
            'diperbarui_pada' => now(),
        ]);

        $stokMinyak = Stok::create([
            'gudang_id' => $gudang->id,
            'komoditas_id' => $minyak->id,
            'jumlah_fisik_layak' => $fisikMinyak,
            'mulai_pencatatan_lengkap' => now()->subDays(30)->toDateString(),
            'diperbarui_pada' => now(),
        ]);

        $pengelola = User::factory()->create([
            'role' => Role::BadanResmi,
            'jabatan' => User::JABATAN_PENGELOLA,
            'status' => StatusAkun::Aktif,
            'instansi_id' => $instansi->id,
        ]);

        $petugas = User::factory()->create([
            'role' => Role::BadanResmi,
            'jabatan' => User::JABATAN_PETUGAS,
            'status' => StatusAkun::Aktif,
            'instansi_id' => $instansi->id,
        ]);

        $pengiriman = Pengiriman::create([
            'no_resi' => 'KRM-BATAL-001',
            'gudang_asal_id' => $gudang->id,
            'kode_wilayah_tujuan' => '32.04.12',
            'pembuat_id' => $pengelola->id,
            'petugas_id' => $petugas->id,
            'status' => Pengiriman::STATUS_DIRENCANAKAN,
            'jadwal_berangkat' => now()->addDay(),
        ]);

        DetailPengiriman::create([
            'pengiriman_id' => $pengiriman->id,
            'komoditas_id' => $beras->id,
            'jumlah_dikirim' => $kirimBeras,
        ]);

        DetailPengiriman::create([
            'pengiriman_id' => $pengiriman->id,
            'komoditas_id' => $minyak->id,
            'jumlah_dikirim' => $kirimMinyak,
        ]);

        if ($status === Pengiriman::STATUS_DISETUJUI) {
            $pengiriman = $this->layananPersetujuan->setujuiPengiriman($pengiriman, $pengelola);
        } elseif ($status !== Pengiriman::STATUS_DIRENCANAKAN) {
            $pengiriman->status = $status;
            $pengiriman->save();
        }

        return compact(
            'instansi',
            'gudang',
            'beras',
            'minyak',
            'stokBeras',
            'stokMinyak',
            'pengelola',
            'petugas',
            'pengiriman',
        );
    }

    public function test_pembatalan_pengiriman_direncanakan_menyimpan_alasan_batal_dan_status_dibatalkan(): void
    {
        $env = $this->siapkanSkenario(status: Pengiriman::STATUS_DIRENCANAKAN);

        $hasil = $this->layananPembatalan->batalkanPengiriman(
            pengiriman: $env['pengiriman'],
            pembatal: $env['pengelola'],
            alasanBatal: '  Kebutuhan wilayah sudah dipenuhi gudang lain  ',
        );

        $this->assertSame(Pengiriman::STATUS_DIBATALKAN, $hasil->status);
        $this->assertSame('Kebutuhan wilayah sudah dipenuhi gudang lain', $hasil->alasan_batal);
        $this->assertDatabaseHas('pengiriman', [
            'id' => $env['pengiriman']->id,
            'status' => Pengiriman::STATUS_DIBATALKAN,
            'alasan_batal' => 'Kebutuhan wilayah sudah dipenuhi gudang lain',
        ]);
        $this->assertSame(0, Cadangan::where('pengiriman_id', $env['pengiriman']->id)->count());
        $this->assertSame('500.000', $this->layananStok->hitungStokTersedia($env['stokBeras']));
    }

    public function test_pembatalan_pengiriman_disetujui_otomatis_melepas_semua_cadangan_aktif_menjadi_batal_dan_memulihkan_stok(): void
    {
        $env = $this->siapkanSkenario(status: Pengiriman::STATUS_DISETUJUI);

        $this->assertSame('150.000', $this->layananStok->hitungStokTersedia($env['stokBeras']));
        $this->assertSame('20.000', $this->layananStok->hitungStokTersedia($env['stokMinyak']));

        $waktuBatal = Carbon::parse('2026-12-24 16:00:00');
        $hasil = $this->layananPembatalan->batalkanPengiriman(
            pengiriman: $env['pengiriman'],
            pembatal: $env['pengelola'],
            alasanBatal: 'Armada mengalami kendala teknis',
            waktu: $waktuBatal,
        );

        $this->assertSame(Pengiriman::STATUS_DIBATALKAN, $hasil->status);
        $this->assertSame('Armada mengalami kendala teknis', $hasil->alasan_batal);
        $this->assertSame(0, Cadangan::where('pengiriman_id', $env['pengiriman']->id)->aktif()->count());

        $cadanganBatal = Cadangan::where('pengiriman_id', $env['pengiriman']->id)->batal()->get();
        $this->assertCount(2, $cadanganBatal);
        foreach ($cadanganBatal as $baris) {
            $this->assertSame(Cadangan::STATUS_BATAL, $baris->status);
            $this->assertNotNull($baris->selesai_pada);
            $this->assertTrue($baris->selesai_pada->equalTo($waktuBatal));
        }

        // Stok fisik tidak berubah dan stok tersedia langsung pulih sepenuhnya.
        $this->assertSame('500.000', (string) $env['stokBeras']->fresh()->jumlah_fisik_layak);
        $this->assertSame('100.000', (string) $env['stokMinyak']->fresh()->jumlah_fisik_layak);
        $this->assertSame('500.000', $this->layananStok->hitungStokTersedia($env['stokBeras']));
        $this->assertSame('100.000', $this->layananStok->hitungStokTersedia($env['stokMinyak']));
    }

    public function test_stok_yang_dilepas_saat_pembatalan_langsung_bisa_dipakai_pengiriman_dan_mutasi_keluar_lain(): void
    {
        $env = $this->siapkanSkenario(
            status: Pengiriman::STATUS_DISETUJUI,
            fisikBeras: '500.000',
            kirimBeras: '350.000',
        );

        $pengiriman2 = Pengiriman::create([
            'no_resi' => 'KRM-BATAL-002',
            'gudang_asal_id' => $env['gudang']->id,
            'kode_wilayah_tujuan' => '32.04.12',
            'pembuat_id' => $env['pengelola']->id,
            'petugas_id' => $env['petugas']->id,
            'status' => Pengiriman::STATUS_DIRENCANAKAN,
            'jadwal_berangkat' => now()->addDay(),
        ]);

        DetailPengiriman::create([
            'pengiriman_id' => $pengiriman2->id,
            'komoditas_id' => $env['beras']->id,
            'jumlah_dikirim' => '300.000',
        ]);

        // Sebelum dibatalkan, pengiriman kedua (300 kg) ditolak karena tersedia tinggal 150 kg.
        try {
            $this->layananPersetujuan->setujuiPengiriman($pengiriman2, $env['pengelola']);
            $this->fail('Pengiriman kedua seharusnya ditolak sebelum pengiriman pertama dibatalkan.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('stok', $e->errors());
        }

        // Batalkan pengiriman pertama -> stok tersedia kembali 500 kg.
        $this->layananPembatalan->batalkanPengiriman(
            $env['pengiriman'],
            $env['pengelola'],
            'Dialihkan ke pengiriman prioritas lain',
        );

        // Pengiriman kedua kini dapat disetujui dan sisa 200 kg dapat dimutasi keluar.
        $hasil2 = $this->layananPersetujuan->setujuiPengiriman($pengiriman2, $env['pengelola']);
        $this->assertSame(Pengiriman::STATUS_DISETUJUI, $hasil2->status);
        $this->assertSame('200.000', $this->layananStok->hitungStokTersedia($env['stokBeras']));

        $this->layananStok->catatPenyaluran($env['stokBeras'], '200.000', $env['pengelola'], 'REF-SETELAH-BATAL');
        $this->assertSame('300.000', (string) $env['stokBeras']->fresh()->jumlah_fisik_layak);
        $this->assertSame('0.000', $this->layananStok->hitungStokTersedia($env['stokBeras']));
    }

    public function test_pembatalan_ditolak_jika_alasan_batal_kosong_spasi_saja_atau_melebihi_255_karakter(): void
    {
        $env = $this->siapkanSkenario(status: Pengiriman::STATUS_DISETUJUI);

        $daftarAlasanInvalid = [
            null,
            '',
            '     ',
            str_repeat('a', 256),
        ];

        foreach ($daftarAlasanInvalid as $alasanInvalid) {
            try {
                $this->layananPembatalan->batalkanPengiriman($env['pengiriman'], $env['pengelola'], $alasanInvalid);
                $this->fail('Alasan pembatalan tidak valid seharusnya ditolak.');
            } catch (ValidationException $e) {
                $this->assertArrayHasKey('alasan_batal', $e->errors());
            }
        }

        // Status dan cadangan aktif tidak boleh berubah selama alasan tidak valid.
        $segar = $env['pengiriman']->fresh();
        $this->assertSame(Pengiriman::STATUS_DISETUJUI, $segar->status);
        $this->assertNull($segar->alasan_batal);
        $this->assertSame(2, Cadangan::where('pengiriman_id', $segar->id)->aktif()->count());

        // Tepat 255 karakter harus diterima.
        $alasanPas = str_repeat('b', 255);
        $hasil = $this->layananPembatalan->batalkanPengiriman($segar, $env['pengelola'], $alasanPas);
        $this->assertSame(Pengiriman::STATUS_DIBATALKAN, $hasil->status);
        $this->assertSame($alasanPas, $hasil->alasan_batal);
    }

    public function test_pembatalan_ditolak_untuk_status_dikirim_tiba_selesai_dan_dibatalkan_ulang(): void
    {
        $env = $this->siapkanSkenario(status: Pengiriman::STATUS_DISETUJUI);

        foreach ([Pengiriman::STATUS_DIKIRIM, Pengiriman::STATUS_TIBA, Pengiriman::STATUS_SELESAI] as $statusTerlarang) {
            $env['pengiriman']->update(['status' => $statusTerlarang]);

            try {
                $this->layananPembatalan->batalkanPengiriman($env['pengiriman']->fresh(), $env['pengelola'], 'Alasan batal valid');
                $this->fail("Status {$statusTerlarang} seharusnya tidak dapat dibatalkan.");
            } catch (ValidationException $e) {
                $this->assertArrayHasKey('status', $e->errors());
            }

            $this->assertSame($statusTerlarang, $env['pengiriman']->fresh()->status);
        }

        // Pengiriman yang sudah DIBATALKAN tidak dapat dibatalkan ulang.
        $env['pengiriman']->update([
            'status' => Pengiriman::STATUS_DIBATALKAN,
            'alasan_batal' => 'Alasan pertama',
        ]);

        try {
            $this->layananPembatalan->batalkanPengiriman($env['pengiriman']->fresh(), $env['pengelola'], 'Alasan kedua');
            $this->fail('Pembatalan ulang seharusnya ditolak.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('status', $e->errors());
        }

        $this->assertSame('Alasan pertama', $env['pengiriman']->fresh()->alasan_batal);
    }

    public function test_superadmin_aktif_dapat_membatalkan_pengiriman_dan_melepas_cadangan_instansi_mana_pun(): void
    {
        $env = $this->siapkanSkenario(status: Pengiriman::STATUS_DISETUJUI);

        $superadmin = User::factory()->create([
            'role' => Role::Superadmin,
            'status' => StatusAkun::Aktif,
            'instansi_id' => null,
        ]);

        $hasil = $this->layananPembatalan->batalkanPengiriman(
            $env['pengiriman']->id,
            $superadmin->id,
            'Koordinasi ulang skala provinsi',
        );

        $this->assertSame(Pengiriman::STATUS_DIBATALKAN, $hasil->status);
        $this->assertSame('Koordinasi ulang skala provinsi', $hasil->alasan_batal);
        $this->assertSame(0, Cadangan::where('pengiriman_id', $env['pengiriman']->id)->aktif()->count());
        $this->assertSame(2, Cadangan::where('pengiriman_id', $env['pengiriman']->id)->batal()->count());
        $this->assertSame('500.000', $this->layananStok->hitungStokTersedia($env['stokBeras']));
    }

    public function test_pembatalan_ditolak_untuk_petugas_pengelola_instansi_lain_kepala_wilayah_dan_akun_nonaktif(): void
    {
        $env = $this->siapkanSkenario(status: Pengiriman::STATUS_DISETUJUI);

        $instansiLain = Instansi::create([
            'nama' => 'Dinas Pangan Kota',
            'alamat' => 'Jl. Asia Afrika',
            'latitude' => -6.92,
            'longitude' => 107.61,
            'aktif' => true,
        ]);

        $pengelolaLain = User::factory()->create([
            'role' => Role::BadanResmi,
            'jabatan' => User::JABATAN_PENGELOLA,
            'status' => StatusAkun::Aktif,
            'instansi_id' => $instansiLain->id,
        ]);

        $kepalaWilayah = User::factory()->create([
            'role' => Role::KepalaWilayah,
            'status' => StatusAkun::Aktif,
            'kode_wilayah' => '32.04.12',
        ]);

        $pengelolaNonaktif = User::factory()->create([
            'role' => Role::BadanResmi,
            'jabatan' => User::JABATAN_PENGELOLA,
            'status' => StatusAkun::Nonaktif,
            'instansi_id' => $env['instansi']->id,
        ]);

        foreach ([$env['petugas'], $pengelolaLain, $kepalaWilayah, $pengelolaNonaktif] as $akunTidakBerwenang) {
            try {
                $this->layananPembatalan->batalkanPengiriman(
                    $env['pengiriman'],
                    $akunTidakBerwenang,
                    'Coba batalkan tanpa wewenang',
                );
                $this->fail('Akun tidak berwenang seharusnya ditolak membatalkan pengiriman.');
            } catch (ValidationException $e) {
                $this->assertArrayHasKey('pembatal_id', $e->errors());
            }
        }

        $segar = $env['pengiriman']->fresh();
        $this->assertSame(Pengiriman::STATUS_DISETUJUI, $segar->status);
        $this->assertNull($segar->alasan_batal);
        $this->assertSame(2, Cadangan::where('pengiriman_id', $segar->id)->aktif()->count());
    }
}
