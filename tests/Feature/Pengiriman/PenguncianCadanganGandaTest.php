<?php

namespace Tests\Feature\Pengiriman;

use App\Enums\Role;
use App\Enums\StatusAkun;
use App\Models\AmbangStatus;
use App\Models\Cadangan;
use App\Models\DetailPengiriman;
use App\Models\Gudang;
use App\Models\Instansi;
use App\Models\Komoditas;
use App\Models\MutasiStok;
use App\Models\Pengiriman;
use App\Models\Stok;
use App\Models\User;
use App\Models\Wilayah;
use App\Services\LayananEstimasiStok;
use App\Services\LayananPembatalanPengiriman;
use App\Services\LayananPengiriman;
use App\Services\LayananPersetujuanPengiriman;
use App\Services\LayananStok;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class PenguncianCadanganGandaTest extends TestCase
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
     *     minyak: Komoditas,
     *     stokBeras: Stok,
     *     stokMinyak: Stok,
     *     pengelola: User,
     *     petugas: User
     * }
     */
    private function siapkanLingkungan(
        string $fisikBeras = '300.000',
        string $fisikMinyak = '150.000',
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
            'kode_gudang' => 'GDG-KUNCI-01',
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

        return compact(
            'instansi',
            'gudang',
            'beras',
            'minyak',
            'stokBeras',
            'stokMinyak',
            'pengelola',
            'petugas',
        );
    }

    private function buatRencanaTunggal(
        string $noResi,
        Gudang $gudang,
        User $pengelola,
        User $petugas,
        Komoditas $komoditas,
        string $jumlah,
    ): Pengiriman {
        $pengiriman = Pengiriman::create([
            'no_resi' => $noResi,
            'gudang_asal_id' => $gudang->id,
            'kode_wilayah_tujuan' => '32.04.12',
            'pembuat_id' => $pengelola->id,
            'petugas_id' => $petugas->id,
            'status' => Pengiriman::STATUS_DIRENCANAKAN,
            'jadwal_berangkat' => now()->addDay(),
        ]);

        DetailPengiriman::create([
            'pengiriman_id' => $pengiriman->id,
            'komoditas_id' => $komoditas->id,
            'jumlah_dikirim' => $jumlah,
        ]);

        return $pengiriman;
    }

    public function test_tiga_pengiriman_beruntun_membagi_stok_hingga_habis_dan_keempat_ditolak(): void
    {
        $env = $this->siapkanLingkungan(fisikBeras: '300.000');

        $p1 = $this->buatRencanaTunggal('KRM-KNC-01', $env['gudang'], $env['pengelola'], $env['petugas'], $env['beras'], '125.250');
        $p2 = $this->buatRencanaTunggal('KRM-KNC-02', $env['gudang'], $env['pengelola'], $env['petugas'], $env['beras'], '74.750');
        $p3 = $this->buatRencanaTunggal('KRM-KNC-03', $env['gudang'], $env['pengelola'], $env['petugas'], $env['beras'], '100.000');
        $p4 = $this->buatRencanaTunggal('KRM-KNC-04', $env['gudang'], $env['pengelola'], $env['petugas'], $env['beras'], '0.001');

        $this->layananPersetujuan->setujuiPengiriman($p1, $env['pengelola']);
        $this->assertSame('174.750', $this->layananStok->hitungStokTersedia($env['stokBeras']));

        $this->layananPersetujuan->setujuiPengiriman($p2, $env['pengelola']);
        $this->assertSame('100.000', $this->layananStok->hitungStokTersedia($env['stokBeras']));

        $this->layananPersetujuan->setujuiPengiriman($p3, $env['pengelola']);
        $this->assertSame('300.000', $this->layananStok->totalCadanganAktif($env['stokBeras']));
        $this->assertSame('0.000', $this->layananStok->hitungStokTersedia($env['stokBeras']));

        try {
            $this->layananPersetujuan->setujuiPengiriman($p4, $env['pengelola']);
            $this->fail('Pengiriman keempat seharusnya ditolak karena seluruh stok sudah dicadangkan.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('stok', $e->errors());
        }

        $this->assertSame(Pengiriman::STATUS_DIRENCANAKAN, $p4->fresh()->status);
        $this->assertSame(0, Cadangan::where('pengiriman_id', $p4->id)->count());
    }

    public function test_cadangan_selesai_dan_batal_tidak_mengurangi_stok_tersedia_untuk_persetujuan_baru(): void
    {
        $env = $this->siapkanLingkungan(fisikBeras: '200.000');

        $pSelesai = $this->buatRencanaTunggal('KRM-HIST-01', $env['gudang'], $env['pengelola'], $env['petugas'], $env['beras'], '180.000');
        $pBatal = $this->buatRencanaTunggal('KRM-HIST-02', $env['gudang'], $env['pengelola'], $env['petugas'], $env['beras'], '190.000');

        Cadangan::create([
            'stok_id' => $env['stokBeras']->id,
            'pengiriman_id' => $pSelesai->id,
            'jumlah' => '180.000',
            'status' => Cadangan::STATUS_SELESAI,
            'dibuat_pada' => now()->subDays(2),
            'selesai_pada' => now()->subDay(),
        ]);

        Cadangan::create([
            'stok_id' => $env['stokBeras']->id,
            'pengiriman_id' => $pBatal->id,
            'jumlah' => '190.000',
            'status' => Cadangan::STATUS_BATAL,
            'dibuat_pada' => now()->subDay(),
            'selesai_pada' => now()->subHours(5),
        ]);

        $this->assertSame('0.000', $this->layananStok->totalCadanganAktif($env['stokBeras']));
        $this->assertSame('200.000', $this->layananStok->hitungStokTersedia($env['stokBeras']));

        $pBaru = $this->buatRencanaTunggal('KRM-BARU-01', $env['gudang'], $env['pengelola'], $env['petugas'], $env['beras'], '200.000');
        $hasil = $this->layananPersetujuan->setujuiPengiriman($pBaru, $env['pengelola']);

        $this->assertSame(Pengiriman::STATUS_DISETUJUI, $hasil->status);
        $this->assertSame('200.000', $this->layananStok->totalCadanganAktif($env['stokBeras']));
        $this->assertSame('0.000', $this->layananStok->hitungStokTersedia($env['stokBeras']));
    }

    public function test_cadangan_aktif_di_gudang_a_tidak_mengurangi_stok_tersedia_gudang_b(): void
    {
        $env = $this->siapkanLingkungan(fisikBeras: '300.000');

        $gudangB = Gudang::create([
            'kode_gudang' => 'GDG-KUNCI-02',
            'nama' => 'Gudang Cabang Bojongsoang',
            'instansi_id' => $env['instansi']->id,
            'kode_wilayah' => '32.04.12',
            'alamat' => 'Jl. Bojongsoang No. 8',
            'latitude' => -6.97,
            'longitude' => 107.64,
            'aktif' => true,
        ]);

        $stokBerasGudangB = Stok::create([
            'gudang_id' => $gudangB->id,
            'komoditas_id' => $env['beras']->id,
            'jumlah_fisik_layak' => '250.000',
            'mulai_pencatatan_lengkap' => now()->subDays(30)->toDateString(),
            'diperbarui_pada' => now(),
        ]);

        // Habiskan seluruh stok tersedia di Gudang A lewat persetujuan pengiriman.
        $pGudangA = $this->buatRencanaTunggal('KRM-GDG-A', $env['gudang'], $env['pengelola'], $env['petugas'], $env['beras'], '300.000');
        $this->layananPersetujuan->setujuiPengiriman($pGudangA, $env['pengelola']);

        $this->assertSame('0.000', $this->layananStok->hitungStokTersedia($env['stokBeras']));
        $this->assertSame('250.000', $this->layananStok->hitungStokTersedia($stokBerasGudangB));

        // Persetujuan pengiriman di Gudang B untuk komoditas yang sama tetap lolos penuh.
        $pGudangB = $this->buatRencanaTunggal('KRM-GDG-B', $gudangB, $env['pengelola'], $env['petugas'], $env['beras'], '250.000');
        $hasilB = $this->layananPersetujuan->setujuiPengiriman($pGudangB, $env['pengelola']);

        $this->assertSame(Pengiriman::STATUS_DISETUJUI, $hasilB->status);
        $this->assertSame('0.000', $this->layananStok->hitungStokTersedia($stokBerasGudangB));
    }

    public function test_cadangan_aktif_beras_tidak_memengaruhi_stok_tersedia_minyak_di_gudang_sama(): void
    {
        $env = $this->siapkanLingkungan(fisikBeras: '300.000', fisikMinyak: '150.000');

        $pBeras = $this->buatRencanaTunggal('KRM-KMD-BERAS', $env['gudang'], $env['pengelola'], $env['petugas'], $env['beras'], '300.000');
        $this->layananPersetujuan->setujuiPengiriman($pBeras, $env['pengelola']);

        $this->assertSame('0.000', $this->layananStok->hitungStokTersedia($env['stokBeras']));
        $this->assertSame('150.000', $this->layananStok->hitungStokTersedia($env['stokMinyak']));

        // Pengiriman dan mutasi keluar Minyak tetap bisa memakai 150.000 liter sepenuhnya.
        $pMinyak = $this->buatRencanaTunggal('KRM-KMD-MINYAK', $env['gudang'], $env['pengelola'], $env['petugas'], $env['minyak'], '100.000');
        $this->layananPersetujuan->setujuiPengiriman($pMinyak, $env['pengelola']);

        $this->layananStok->catatPenyaluran($env['stokMinyak'], '50.000', $env['pengelola'], 'REF-MINYAK-OK');

        $this->assertSame('100.000', (string) $env['stokMinyak']->fresh()->jumlah_fisik_layak);
        $this->assertSame('0.000', $this->layananStok->hitungStokTersedia($env['stokMinyak']));
    }

    public function test_batas_presisi_seperseribu_pada_mutasi_keluar_terhadap_sisa_stok_tersedia(): void
    {
        $env = $this->siapkanLingkungan(fisikBeras: '100.000');

        $p = $this->buatRencanaTunggal('KRM-PRESISI-01', $env['gudang'], $env['pengelola'], $env['petugas'], $env['beras'], '89.875');
        $this->layananPersetujuan->setujuiPengiriman($p, $env['pengelola']);

        // Sisa stok tersedia tepat 10.125 kg.
        $this->assertSame('10.125', $this->layananStok->hitungStokTersedia($env['stokBeras']));

        // Kelebihan 0.001 (10.126) ditolak pada semua jalur pengurangan.
        $jalurLebih = [
            fn () => $this->layananStok->catatPenyaluran($env['stokBeras'], '10.126', $env['pengelola'], 'REF-P-01'),
            fn () => $this->layananStok->catatRusak($env['stokBeras'], '10.126', $env['pengelola'], 'REF-P-02'),
            fn () => $this->layananStok->catatPenyesuaian($env['stokBeras'], '-10.126', $env['pengelola'], 'REF-P-03'),
        ];

        foreach ($jalurLebih as $aksi) {
            try {
                $aksi();
                $this->fail('Mutasi 10.126 melebihi sisa 10.125 seharusnya ditolak.');
            } catch (ValidationException $e) {
                $this->assertArrayHasKey('jumlah', $e->errors());
            }
        }

        // Pengurangan bertahap tepat menghabiskan 10.125 (5.000 + 3.124 + 2.001 = 10.125) harus lolos.
        $this->layananStok->catatPenyaluran($env['stokBeras'], '5.000', $env['pengelola'], 'REF-PAS-01');
        $this->layananStok->catatRusak($env['stokBeras'], '3.124', $env['pengelola'], 'REF-PAS-02');
        $this->layananStok->catatPenyesuaian($env['stokBeras'], '-2.001', $env['pengelola'], 'REF-PAS-03');

        $this->assertSame('89.875', (string) $env['stokBeras']->fresh()->jumlah_fisik_layak);
        $this->assertSame('0.000', $this->layananStok->hitungStokTersedia($env['stokBeras']));
    }

    public function test_mutasi_idempoten_ditolak_karena_cadangan_tidak_mengunci_ref_operasi(): void
    {
        $env = $this->siapkanLingkungan(fisikBeras: '200.000');

        $p = $this->buatRencanaTunggal('KRM-IDEM-01', $env['gudang'], $env['pengelola'], $env['petugas'], $env['beras'], '150.000');
        $this->layananPersetujuan->setujuiPengiriman($p, $env['pengelola']);

        $ref = 'REF-IDEM-CADANGAN-01';

        try {
            $this->layananStok->catatMutasiIdempoten(
                stok: $env['stokBeras'],
                jenis: MutasiStok::JENIS_PENYALURAN,
                jumlah: '100.000',
                opsi: [
                    'pencatat' => $env['pengelola'],
                    'ref_operasi' => $ref,
                ],
            );
            $this->fail('Mutasi keluar 100.000 saat stok tersedia 50.000 seharusnya ditolak.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('jumlah', $e->errors());
        }

        $this->assertFalse($this->layananStok->refSudahAda($ref));

        // Setelah pengiriman dibatalkan, cadangan lepas dan ref_operasi yang sama dapat dipakai ulang.
        (new LayananPembatalanPengiriman)->batalkanPengiriman($p, $env['pengelola'], 'Pembatalan untuk uji idempotensi');

        $mutasi = $this->layananStok->catatMutasiIdempoten(
            stok: $env['stokBeras'],
            jenis: MutasiStok::JENIS_PENYALURAN,
            jumlah: '100.000',
            opsi: [
                'pencatat' => $env['pengelola'],
                'ref_operasi' => $ref,
            ],
        );

        $this->assertSame($ref, $mutasi->ref_operasi);
        $this->assertSame('100.000', (string) $env['stokBeras']->fresh()->jumlah_fisik_layak);
        $this->assertTrue($this->layananStok->refSudahAda($ref));
    }

    public function test_keberangkatan_pengiriman_satu_tidak_boleh_memakan_jatah_cadangan_pengiriman_dua(): void
    {
        $env = $this->siapkanLingkungan(fisikBeras: '200.000');

        $p1 = $this->buatRencanaTunggal('KRM-BRK-01', $env['gudang'], $env['pengelola'], $env['petugas'], $env['beras'], '100.000');
        $p2 = $this->buatRencanaTunggal('KRM-BRK-02', $env['gudang'], $env['pengelola'], $env['petugas'], $env['beras'], '100.000');

        $this->layananPersetujuan->setujuiPengiriman($p1, $env['pengelola']);
        $this->layananPersetujuan->setujuiPengiriman($p2, $env['pengelola']);

        // Simulasikan jumlah dikirim pengiriman 1 melampaui jatah cadangannya sendiri (memakan jatah pengiriman 2).
        DetailPengiriman::where('pengiriman_id', $p1->id)->update(['jumlah_dikirim' => '120.000']);

        $layananPengiriman = new LayananPengiriman($this->layananStok);

        try {
            $layananPengiriman->berangkatkan($p1->fresh(), $env['petugas'], 'Pintu Gudang');
            $this->fail('Keberangkatan pengiriman 1 tidak boleh memakan cadangan aktif pengiriman 2.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('jumlah', $e->errors());
        }

        $this->assertSame(Pengiriman::STATUS_DISETUJUI, $p1->fresh()->status);
        $this->assertSame('200.000', (string) $env['stokBeras']->fresh()->jumlah_fisik_layak);
        $this->assertSame(1, Cadangan::where('pengiriman_id', $p2->id)->aktif()->count());

        // Saat jumlah kembali sesuai jatahnya (100.000), keduanya bisa berangkat berurutan.
        DetailPengiriman::where('pengiriman_id', $p1->id)->update(['jumlah_dikirim' => '100.000']);
        $layananPengiriman->berangkatkan($p1->fresh(), $env['petugas'], 'Pintu Gudang');
        $layananPengiriman->berangkatkan($p2->fresh(), $env['petugas'], 'Pintu Gudang');

        $this->assertSame('0.000', (string) $env['stokBeras']->fresh()->jumlah_fisik_layak);
        $this->assertSame('0.000', $this->layananStok->totalCadanganAktif($env['stokBeras']));
    }

    public function test_estimasi_ketahanan_stok_langsung_turun_setelah_persetujuan_pengiriman(): void
    {
        $this->travelTo(Carbon::parse('2026-12-24 10:00:00'));
        $env = $this->siapkanLingkungan(fisikBeras: '350.000');

        $env['stokBeras']->update([
            'mulai_pencatatan_lengkap' => today()->subDays(29)->toDateString(),
        ]);

        // Total penyaluran 30 hari terakhir = 300 kg -> pemakaian harian = 10 kg/hari.
        $env['stokBeras']->mutasi()->create([
            'jenis' => MutasiStok::JENIS_PENYALURAN,
            'waktu' => '2026-12-10 09:00:00.000',
            'jumlah' => '300.000',
            'saldo_setelah' => '350.000',
            'pencatat_id' => $env['pengelola']->id,
            'ref_operasi' => 'REF-ESTIMASI-30H',
        ]);

        $layananEstimasi = new LayananEstimasiStok;
        $ambang = AmbangStatus::aktif();

        $sebelum = $layananEstimasi->denganTotalPeriode(
            Stok::query()->whereKey($env['stokBeras']->id),
            today(),
        )->firstOrFail();
        $ringkasSebelum = $layananEstimasi->ringkas([$sebelum], today(), $ambang);

        $this->assertSame(350.0, $ringkasSebelum['stok_tersedia']);
        $this->assertSame(35.0, $ringkasSebelum['hari']);
        $this->assertSame('AMAN', $ringkasSebelum['status']);

        // Setujui pengiriman 250 kg -> stok tersedia turun ke 100 kg (10 hari -> KRITIS).
        $p = $this->buatRencanaTunggal('KRM-EST-01', $env['gudang'], $env['pengelola'], $env['petugas'], $env['beras'], '250.000');
        $this->layananPersetujuan->setujuiPengiriman($p, $env['pengelola']);

        $sesudah = $layananEstimasi->denganTotalPeriode(
            Stok::query()->whereKey($env['stokBeras']->id),
            today(),
        )->firstOrFail();
        $ringkasSesudah = $layananEstimasi->ringkas([$sesudah], today(), $ambang);

        $this->assertSame(100.0, $ringkasSesudah['stok_tersedia']);
        $this->assertSame(10.0, $ringkasSesudah['hari']);
        $this->assertSame('KRITIS', $ringkasSesudah['status']);
    }
}
