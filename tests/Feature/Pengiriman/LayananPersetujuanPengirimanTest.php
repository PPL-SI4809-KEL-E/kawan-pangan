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
use App\Services\LayananPersetujuanPengiriman;
use App\Services\LayananStok;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class LayananPersetujuanPengirimanTest extends TestCase
{
    use RefreshDatabase;

    private LayananPersetujuanPengiriman $layanan;

    private LayananStok $layananStok;

    protected function setUp(): void
    {
        parent::setUp();
        $this->layananStok = new LayananStok;
        $this->layanan = new LayananPersetujuanPengiriman($this->layananStok);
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
        string $fisikBeras = '1000.000',
        string $fisikMinyak = '500.000',
        string $kirimBeras = '200.000',
        string $kirimMinyak = '50.000',
        bool $denganDetail = true,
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
            'kode_gudang' => 'GDG-SETUJU-01',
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
            'no_resi' => 'KRM-2026-0101',
            'gudang_asal_id' => $gudang->id,
            'kode_wilayah_tujuan' => '32.04.12',
            'pembuat_id' => $pengelola->id,
            'penyetuju_id' => null,
            'petugas_id' => $petugas->id,
            'status' => $status,
            'disetujui_pada' => null,
            'jadwal_berangkat' => now()->addDay(),
            'is_contoh' => false,
        ]);

        if ($denganDetail) {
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

    public function test_persetujuan_mengubah_status_mencatat_penyetuju_dan_membuat_cadangan_aktif_per_komoditas(): void
    {
        $data = $this->siapkanSkenario();
        $waktuSetuju = Carbon::parse('2026-12-24 10:30:00');

        $hasil = $this->layanan->setujuiPengiriman(
            pengiriman: $data['pengiriman'],
            penyetuju: $data['pengelola'],
            waktu: $waktuSetuju,
        );

        $this->assertSame(Pengiriman::STATUS_DISETUJUI, $hasil->status);
        $this->assertSame($data['pengelola']->id, (int) $hasil->penyetuju_id);
        $this->assertTrue($hasil->disetujui_pada->equalTo($waktuSetuju));

        $this->assertDatabaseHas('pengiriman', [
            'id' => $data['pengiriman']->id,
            'status' => Pengiriman::STATUS_DISETUJUI,
            'penyetuju_id' => $data['pengelola']->id,
        ]);

        $cadanganAktif = $hasil->cadanganAktif()->orderBy('stok_id')->get();
        $this->assertCount(2, $cadanganAktif);

        $this->assertDatabaseHas('cadangan', [
            'pengiriman_id' => $data['pengiriman']->id,
            'stok_id' => $data['stokBeras']->id,
            'jumlah' => '200.000',
            'status' => Cadangan::STATUS_AKTIF,
        ]);
        $this->assertDatabaseHas('cadangan', [
            'pengiriman_id' => $data['pengiriman']->id,
            'stok_id' => $data['stokMinyak']->id,
            'jumlah' => '50.000',
            'status' => Cadangan::STATUS_AKTIF,
        ]);

        // Saldo fisik belum berkurang, tetapi stok tersedia berkurang sebesar cadangan aktif.
        $this->assertSame('1000.000', (string) $data['stokBeras']->fresh()->jumlah_fisik_layak);
        $this->assertSame('800.000', $this->layananStok->hitungStokTersedia($data['stokBeras']));
        $this->assertSame('450.000', $this->layananStok->hitungStokTersedia($data['stokMinyak']));
    }

    public function test_superadmin_aktif_dapat_menyetujui_pengiriman_instansi_mana_pun(): void
    {
        $data = $this->siapkanSkenario();
        $superadmin = User::factory()->create([
            'role' => Role::Superadmin,
            'status' => StatusAkun::Aktif,
            'instansi_id' => null,
        ]);

        $hasil = $this->layanan->setujuiPengiriman($data['pengiriman']->id, $superadmin->id);

        $this->assertSame(Pengiriman::STATUS_DISETUJUI, $hasil->status);
        $this->assertSame($superadmin->id, (int) $hasil->penyetuju_id);
        $this->assertNotNull($hasil->disetujui_pada);
        $this->assertSame(2, Cadangan::where('pengiriman_id', $data['pengiriman']->id)->aktif()->count());
    }

    public function test_persetujuan_rollback_penuh_saat_salah_satu_komoditas_kekurangan_stok_tersedia(): void
    {
        $data = $this->siapkanSkenario(
            fisikBeras: '1000.000',
            fisikMinyak: '100.000',
            kirimBeras: '200.000',
            kirimMinyak: '50.000',
        );

        // Pengiriman lain sudah mencadangkan 70 liter minyak, sehingga stok tersedia tinggal 30 liter.
        $pengirimanLain = Pengiriman::create([
            'no_resi' => 'KRM-2026-0099',
            'gudang_asal_id' => $data['gudang']->id,
            'kode_wilayah_tujuan' => '32.04.12',
            'pembuat_id' => $data['pengelola']->id,
            'penyetuju_id' => $data['pengelola']->id,
            'petugas_id' => $data['petugas']->id,
            'status' => Pengiriman::STATUS_DISETUJUI,
            'disetujui_pada' => now()->subHour(),
            'jadwal_berangkat' => now(),
        ]);

        Cadangan::create([
            'stok_id' => $data['stokMinyak']->id,
            'pengiriman_id' => $pengirimanLain->id,
            'jumlah' => '70.000',
            'status' => Cadangan::STATUS_AKTIF,
            'dibuat_pada' => now()->subHour(),
        ]);

        try {
            $this->layanan->setujuiPengiriman($data['pengiriman'], $data['pengelola']);
            $this->fail('Seharusnya melempar ValidationException karena stok tersedia minyak kurang.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('stok', $e->errors());
        }

        // Pastikan seluruh transaksi rollback: status tetap DIRENCANAKAN dan 0 cadangan dibuat.
        $segar = $data['pengiriman']->fresh();
        $this->assertSame(Pengiriman::STATUS_DIRENCANAKAN, $segar->status);
        $this->assertNull($segar->penyetuju_id);
        $this->assertNull($segar->disetujui_pada);
        $this->assertSame(0, Cadangan::where('pengiriman_id', $data['pengiriman']->id)->count());
    }

    public function test_persetujuan_ditolak_jika_baris_stok_komoditas_tidak_ada_di_gudang_asal(): void
    {
        $data = $this->siapkanSkenario();
        $gula = Komoditas::create(['nama' => 'Gula Pasir', 'satuan' => 'kg']);

        DetailPengiriman::create([
            'pengiriman_id' => $data['pengiriman']->id,
            'komoditas_id' => $gula->id,
            'jumlah_dikirim' => '15.000',
        ]);

        try {
            $this->layanan->setujuiPengiriman($data['pengiriman'], $data['pengelola']);
            $this->fail('Seharusnya melempar ValidationException karena stok gula tidak ada di gudang asal.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('stok', $e->errors());
        }

        $this->assertSame(Pengiriman::STATUS_DIRENCANAKAN, $data['pengiriman']->fresh()->status);
        $this->assertSame(0, Cadangan::where('pengiriman_id', $data['pengiriman']->id)->count());
    }

    public function test_persetujuan_ditolak_jika_status_bukan_direncanakan_atau_disetujui_ulang(): void
    {
        $data = $this->siapkanSkenario();

        $this->layanan->setujuiPengiriman($data['pengiriman'], $data['pengelola']);

        try {
            $this->layanan->setujuiPengiriman($data['pengiriman']->fresh(), $data['pengelola']);
            $this->fail('Persetujuan ulang seharusnya ditolak.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('status', $e->errors());
        }

        // Jumlah baris cadangan tidak boleh bertambah akibat percobaan ulang.
        $this->assertSame(2, Cadangan::where('pengiriman_id', $data['pengiriman']->id)->count());

        $pengirimanBatal = Pengiriman::create([
            'no_resi' => 'KRM-2026-0102',
            'gudang_asal_id' => $data['gudang']->id,
            'kode_wilayah_tujuan' => '32.04.12',
            'pembuat_id' => $data['pengelola']->id,
            'petugas_id' => $data['petugas']->id,
            'status' => Pengiriman::STATUS_DIBATALKAN,
            'jadwal_berangkat' => now(),
        ]);

        try {
            $this->layanan->setujuiPengiriman($pengirimanBatal, $data['pengelola']);
            $this->fail('Pengiriman berstatus DIBATALKAN seharusnya ditolak.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('status', $e->errors());
        }
    }

    public function test_persetujuan_ditolak_jika_pengiriman_sudah_memiliki_cadangan_aktif(): void
    {
        $data = $this->siapkanSkenario();

        Cadangan::create([
            'stok_id' => $data['stokBeras']->id,
            'pengiriman_id' => $data['pengiriman']->id,
            'jumlah' => '100.000',
            'status' => Cadangan::STATUS_AKTIF,
            'dibuat_pada' => now()->subMinutes(10),
        ]);

        try {
            $this->layanan->setujuiPengiriman($data['pengiriman'], $data['pengelola']);
            $this->fail('Pengiriman yang sudah memiliki cadangan aktif seharusnya ditolak.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('cadangan', $e->errors());
        }

        $this->assertSame(Pengiriman::STATUS_DIRENCANAKAN, $data['pengiriman']->fresh()->status);
    }

    public function test_persetujuan_ditolak_jika_detail_kosong_atau_gudang_nonaktif(): void
    {
        $dataKosong = $this->siapkanSkenario(denganDetail: false);

        try {
            $this->layanan->setujuiPengiriman($dataKosong['pengiriman'], $dataKosong['pengelola']);
            $this->fail('Pengiriman tanpa detail seharusnya ditolak.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('detail', $e->errors());
        }

        DetailPengiriman::create([
            'pengiriman_id' => $dataKosong['pengiriman']->id,
            'komoditas_id' => $dataKosong['beras']->id,
            'jumlah_dikirim' => '50.000',
        ]);

        $dataKosong['gudang']->update(['aktif' => false]);

        try {
            $this->layanan->setujuiPengiriman($dataKosong['pengiriman']->fresh(), $dataKosong['pengelola']);
            $this->fail('Pengiriman dari gudang nonaktif seharusnya ditolak.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('gudang_asal_id', $e->errors());
        }
    }

    public function test_persetujuan_ditolak_untuk_petugas_pengelola_instansi_lain_dan_akun_nonaktif(): void
    {
        $data = $this->siapkanSkenario();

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

        $pengelolaNonaktif = User::factory()->create([
            'role' => Role::BadanResmi,
            'jabatan' => User::JABATAN_PENGELOLA,
            'status' => StatusAkun::Nonaktif,
            'instansi_id' => $data['instansi']->id,
        ]);

        foreach ([$data['petugas'], $pengelolaLain, $pengelolaNonaktif] as $akunTidakBerwenang) {
            try {
                $this->layanan->setujuiPengiriman($data['pengiriman'], $akunTidakBerwenang);
                $this->fail('Penyetuju tidak berwenang seharusnya ditolak.');
            } catch (ValidationException $e) {
                $this->assertArrayHasKey('penyetuju_id', $e->errors());
            }
        }

        $this->assertSame(Pengiriman::STATUS_DIRENCANAKAN, $data['pengiriman']->fresh()->status);
        $this->assertSame(0, Cadangan::where('pengiriman_id', $data['pengiriman']->id)->count());
    }
}
