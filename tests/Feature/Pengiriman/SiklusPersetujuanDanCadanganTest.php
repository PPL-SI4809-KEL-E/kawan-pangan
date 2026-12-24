<?php

namespace Tests\Feature\Pengiriman;

use App\Enums\Role;
use App\Enums\StatusAkun;
use App\Models\Cadangan;
use App\Models\DetailPengiriman;
use App\Models\Gudang;
use App\Models\Instansi;
use App\Models\Komoditas;
use App\Models\Laporan;
use App\Models\MutasiStok;
use App\Models\Pengiriman;
use App\Models\Stok;
use App\Models\User;
use App\Models\Wilayah;
use App\Services\LayananPengiriman;
use App\Services\LayananPersetujuanPengiriman;
use App\Services\LayananRencanaPengiriman;
use App\Services\LayananStok;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class SiklusPersetujuanDanCadanganTest extends TestCase
{
    use RefreshDatabase;

    private LayananStok $layananStok;

    private LayananPersetujuanPengiriman $layananPersetujuan;

    protected function setUp(): void
    {
        parent::setUp();
        $this->layananStok = new LayananStok;
        $this->layananPersetujuan = new LayananPersetujuanPengiriman($this->layananStok);
    }

    /**
     * @return array{
     *     instansi: Instansi,
     *     gudang: Gudang,
     *     beras: Komoditas,
     *     stokBeras: Stok,
     *     pengelola: User,
     *     petugas: User
     * }
     */
    private function siapkanLingkungan(string $fisikBeras = '100.000'): array
    {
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
            'kode_gudang' => 'GDG-SIKLUS-01',
            'nama' => 'Gudang Utama Dayeuhkolot',
            'instansi_id' => $instansi->id,
            'kode_wilayah' => '32.04.12',
            'alamat' => 'Jl. Raya Dayeuhkolot',
            'latitude' => -6.98,
            'longitude' => 107.62,
            'aktif' => true,
        ]);

        $beras = Komoditas::create(['nama' => 'Beras Medium', 'satuan' => 'kg']);

        $stokBeras = Stok::create([
            'gudang_id' => $gudang->id,
            'komoditas_id' => $beras->id,
            'jumlah_fisik_layak' => $fisikBeras,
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

        return compact('instansi', 'gudang', 'beras', 'stokBeras', 'pengelola', 'petugas');
    }

    public function test_persetujuan_dengan_presisi_tiga_desimal_menghabiskan_stok_tersedia_tepat_ke_nol(): void
    {
        $env = $this->siapkanLingkungan(fisikBeras: '12.375');

        $pengiriman = Pengiriman::create([
            'no_resi' => 'KRM-SIKLUS-001',
            'gudang_asal_id' => $env['gudang']->id,
            'kode_wilayah_tujuan' => '32.04.12',
            'pembuat_id' => $env['pengelola']->id,
            'petugas_id' => $env['petugas']->id,
            'status' => Pengiriman::STATUS_DIRENCANAKAN,
            'jadwal_berangkat' => now()->addDay(),
        ]);

        DetailPengiriman::create([
            'pengiriman_id' => $pengiriman->id,
            'komoditas_id' => $env['beras']->id,
            'jumlah_dikirim' => '12.375',
        ]);

        $hasil = $this->layananPersetujuan->setujuiPengiriman($pengiriman, $env['pengelola']);

        $this->assertSame(Pengiriman::STATUS_DISETUJUI, $hasil->status);
        $this->assertDatabaseHas('cadangan', [
            'pengiriman_id' => $pengiriman->id,
            'stok_id' => $env['stokBeras']->id,
            'jumlah' => '12.375',
            'status' => Cadangan::STATUS_AKTIF,
        ]);

        $ringkasan = $this->layananStok->ringkasKetersediaanStok($env['stokBeras']);
        $this->assertSame('12.375', $ringkasan['fisik']);
        $this->assertSame('12.375', $ringkasan['cadangan_aktif']);
        $this->assertSame('0.000', $ringkasan['tersedia']);
    }

    public function test_persetujuan_mewariskan_flag_is_contoh_ke_seluruh_baris_cadangan(): void
    {
        $env = $this->siapkanLingkungan(fisikBeras: '200.000');
        $minyak = Komoditas::create(['nama' => 'Minyak Goreng', 'satuan' => 'liter']);
        Stok::create([
            'gudang_id' => $env['gudang']->id,
            'komoditas_id' => $minyak->id,
            'jumlah_fisik_layak' => '150.000',
            'mulai_pencatatan_lengkap' => now()->subDays(30)->toDateString(),
            'diperbarui_pada' => now(),
            'is_contoh' => true,
        ]);

        $pengiriman = Pengiriman::create([
            'no_resi' => 'KRM-CONTOH-001',
            'gudang_asal_id' => $env['gudang']->id,
            'kode_wilayah_tujuan' => '32.04.12',
            'pembuat_id' => $env['pengelola']->id,
            'petugas_id' => $env['petugas']->id,
            'status' => Pengiriman::STATUS_DIRENCANAKAN,
            'jadwal_berangkat' => now()->addDay(),
            'is_contoh' => true,
        ]);

        DetailPengiriman::create([
            'pengiriman_id' => $pengiriman->id,
            'komoditas_id' => $env['beras']->id,
            'jumlah_dikirim' => '50.000',
        ]);
        DetailPengiriman::create([
            'pengiriman_id' => $pengiriman->id,
            'komoditas_id' => $minyak->id,
            'jumlah_dikirim' => '25.000',
        ]);

        $this->layananPersetujuan->setujuiPengiriman($pengiriman, $env['pengelola']);

        $daftarCadangan = Cadangan::where('pengiriman_id', $pengiriman->id)->get();
        $this->assertCount(2, $daftarCadangan);
        foreach ($daftarCadangan as $baris) {
            $this->assertTrue($baris->is_contoh);
            $this->assertTrue($baris->adalahAktif());
        }
    }

    public function test_persetujuan_ditolak_jika_instansi_pemilik_gudang_asal_nonaktif(): void
    {
        $env = $this->siapkanLingkungan(fisikBeras: '200.000');

        $pengiriman = Pengiriman::create([
            'no_resi' => 'KRM-INST-NONAKTIF',
            'gudang_asal_id' => $env['gudang']->id,
            'kode_wilayah_tujuan' => '32.04.12',
            'pembuat_id' => $env['pengelola']->id,
            'petugas_id' => $env['petugas']->id,
            'status' => Pengiriman::STATUS_DIRENCANAKAN,
            'jadwal_berangkat' => now()->addDay(),
        ]);

        DetailPengiriman::create([
            'pengiriman_id' => $pengiriman->id,
            'komoditas_id' => $env['beras']->id,
            'jumlah_dikirim' => '50.000',
        ]);

        $env['instansi']->forceFill(['aktif' => false])->save();

        try {
            $this->layananPersetujuan->setujuiPengiriman($pengiriman, $env['pengelola']);
            $this->fail('Persetujuan dari instansi nonaktif seharusnya ditolak.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('gudang_asal_id', $e->errors());
        }

        $this->assertSame(Pengiriman::STATUS_DIRENCANAKAN, $pengiriman->fresh()->status);
        $this->assertSame(0, Cadangan::where('pengiriman_id', $pengiriman->id)->count());
    }

    public function test_persetujuan_ditolak_jika_ada_item_detail_bernilai_nol(): void
    {
        $env = $this->siapkanLingkungan(fisikBeras: '200.000');

        $pengiriman = Pengiriman::create([
            'no_resi' => 'KRM-ITEM-NOL',
            'gudang_asal_id' => $env['gudang']->id,
            'kode_wilayah_tujuan' => '32.04.12',
            'pembuat_id' => $env['pengelola']->id,
            'petugas_id' => $env['petugas']->id,
            'status' => Pengiriman::STATUS_DIRENCANAKAN,
            'jadwal_berangkat' => now()->addDay(),
        ]);

        DetailPengiriman::create([
            'pengiriman_id' => $pengiriman->id,
            'komoditas_id' => $env['beras']->id,
            'jumlah_dikirim' => '0.000',
        ]);

        try {
            $this->layananPersetujuan->setujuiPengiriman($pengiriman, $env['pengelola']);
            $this->fail('Persetujuan dengan jumlah_dikirim 0.000 seharusnya ditolak.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('detail', $e->errors());
        }

        $this->assertSame(Pengiriman::STATUS_DIRENCANAKAN, $pengiriman->fresh()->status);
        $this->assertSame(0, Cadangan::where('pengiriman_id', $pengiriman->id)->count());
    }

    public function test_persetujuan_ditolak_jika_pengiriman_id_tidak_ditemukan(): void
    {
        $env = $this->siapkanLingkungan();

        try {
            $this->layananPersetujuan->setujuiPengiriman(999999, $env['pengelola']);
            $this->fail('Persetujuan untuk pengiriman_id tidak ada seharusnya ditolak.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('pengiriman_id', $e->errors());
        }

        $this->assertDatabaseCount('cadangan', 0);
    }

    public function test_persetujuan_ditolak_pada_status_dikirim_tiba_dan_selesai(): void
    {
        $env = $this->siapkanLingkungan(fisikBeras: '200.000');

        foreach ([Pengiriman::STATUS_DIKIRIM, Pengiriman::STATUS_TIBA, Pengiriman::STATUS_SELESAI] as $idx => $status) {
            $pengiriman = Pengiriman::create([
                'no_resi' => 'KRM-STATUS-00'.$idx,
                'gudang_asal_id' => $env['gudang']->id,
                'kode_wilayah_tujuan' => '32.04.12',
                'pembuat_id' => $env['pengelola']->id,
                'petugas_id' => $env['petugas']->id,
                'status' => $status,
                'jadwal_berangkat' => now()->addDay(),
            ]);

            DetailPengiriman::create([
                'pengiriman_id' => $pengiriman->id,
                'komoditas_id' => $env['beras']->id,
                'jumlah_dikirim' => '25.000',
            ]);

            try {
                $this->layananPersetujuan->setujuiPengiriman($pengiriman, $env['pengelola']);
                $this->fail("Pengiriman berstatus {$status} seharusnya ditolak untuk disetujui.");
            } catch (ValidationException $e) {
                $this->assertArrayHasKey('status', $e->errors());
            }

            $this->assertSame($status, $pengiriman->fresh()->status);
            $this->assertSame(0, Cadangan::where('pengiriman_id', $pengiriman->id)->count());
        }
    }

    public function test_siklus_lengkap_rencana_persetujuan_dan_keberangkatan_menyelesaikan_cadangan_dan_mengurangi_fisik(): void
    {
        $env = $this->siapkanLingkungan(fisikBeras: '300.000');

        $pelapor = User::factory()->create([
            'role' => Role::KepalaWilayah,
            'status' => StatusAkun::Aktif,
            'kode_wilayah' => '32.04.12',
        ]);

        $laporan = Laporan::create([
            'kode_laporan' => 'LAP-SIKLUS-007',
            'pelapor_id' => $pelapor->id,
            'kode_wilayah' => '32.04.12',
            'jenis' => 'KEBUTUHAN_PANGAN',
            'deskripsi' => 'Kebutuhan beras darurat.',
            'urgensi' => 'TINGGI',
            'status' => Laporan::STATUS_DIVERIFIKASI,
            'dibuat_pada' => now(),
            'is_contoh' => false,
        ]);

        // 1. Buat rencana pengiriman: belum membuat cadangan dan fisik masih 300.000.
        $layananRencana = new LayananRencanaPengiriman($this->layananStok);
        $rencana = $layananRencana->buatRencanaPengiriman(
            laporan: $laporan,
            gudangAsal: $env['gudang'],
            pembuat: $env['pengelola'],
            petugas: $env['petugas'],
            jadwalBerangkat: '2026-12-26 08:00:00',
            daftarDetail: [
                ['komoditas_id' => $env['beras']->id, 'jumlah_dikirim' => '120.000'],
            ],
        );

        $this->assertSame(Pengiriman::STATUS_DIRENCANAKAN, $rencana->status);
        $this->assertSame('300.000', $this->layananStok->hitungStokTersedia($env['stokBeras']));

        // 2. Setujui pengiriman: cadangan AKTIF 120.000 tercatat, fisik tetap 300.000, tersedia 180.000.
        $disetujui = $this->layananPersetujuan->setujuiPengiriman($rencana, $env['pengelola']);
        $this->assertSame(Pengiriman::STATUS_DISETUJUI, $disetujui->status);
        $this->assertSame('300.000', (string) $env['stokBeras']->fresh()->jumlah_fisik_layak);
        $this->assertSame('120.000', $this->layananStok->totalCadanganAktif($env['stokBeras']));
        $this->assertSame('180.000', $this->layananStok->hitungStokTersedia($env['stokBeras']));

        // 3. Berangkatkan pengiriman: fisik turun ke 180.000, cadangan SELESAI, tersedia tetap 180.000.
        $layananPengiriman = new LayananPengiriman($this->layananStok);
        $dikirim = $layananPengiriman->berangkatkan($disetujui, $env['petugas'], 'Gerbang Gudang');

        $this->assertSame(Pengiriman::STATUS_DIKIRIM, $dikirim->status);
        $this->assertSame('180.000', (string) $env['stokBeras']->fresh()->jumlah_fisik_layak);
        $this->assertSame('0.000', $this->layananStok->totalCadanganAktif($env['stokBeras']));
        $this->assertSame('180.000', $this->layananStok->hitungStokTersedia($env['stokBeras']));

        $this->assertDatabaseHas('cadangan', [
            'pengiriman_id' => $rencana->id,
            'status' => Cadangan::STATUS_SELESAI,
        ]);
        $this->assertDatabaseHas('mutasi_stok', [
            'stok_id' => $env['stokBeras']->id,
            'pengiriman_id' => $rencana->id,
            'jenis' => MutasiStok::JENIS_PENYALURAN,
            'jumlah' => '120.000',
            'saldo_setelah' => '180.000',
        ]);
    }
}
