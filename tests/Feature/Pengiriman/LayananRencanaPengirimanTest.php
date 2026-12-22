<?php

namespace Tests\Feature\Pengiriman;

use App\Enums\Role;
use App\Enums\StatusAkun;
use App\Models\Gudang;
use App\Models\Instansi;
use App\Models\Komoditas;
use App\Models\Laporan;
use App\Models\Pengiriman;
use App\Models\Stok;
use App\Models\User;
use App\Models\Wilayah;
use App\Services\LayananRencanaPengiriman;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class LayananRencanaPengirimanTest extends TestCase
{
    use RefreshDatabase;

    private LayananRencanaPengiriman $layanan;

    private Instansi $instansiUtama;

    private Instansi $instansiLain;

    private Gudang $gudangUtama;

    private Wilayah $kecamatan;

    private Wilayah $desa;

    private User $pengelola;

    private User $petugas;

    private User $pelapor;

    private Komoditas $beras;

    private Komoditas $minyak;

    protected function setUp(): void
    {
        parent::setUp();

        $this->layanan = new LayananRencanaPengiriman;

        Wilayah::create(['kode' => '32', 'nama' => 'Jawa Barat']);
        Wilayah::create(['kode' => '32.04', 'nama' => 'Kabupaten Bandung', 'kode_induk' => '32']);

        $this->kecamatan = Wilayah::create([
            'kode' => '32.04.12',
            'nama' => 'Dayeuhkolot',
            'kode_induk' => '32.04',
        ]);

        $this->desa = Wilayah::create([
            'kode' => '32.04.12.2001',
            'nama' => 'Citeureup',
            'kode_induk' => '32.04.12',
        ]);

        $this->instansiUtama = Instansi::create([
            'nama' => 'Dinas Ketahanan Pangan',
            'alamat' => 'Jl. Raya Soreang No. 1',
            'latitude' => -7.0305,
            'longitude' => 107.5180,
        ]);

        $this->instansiLain = Instansi::create([
            'nama' => 'Bulog Cabang Bandung',
            'alamat' => 'Jl. Soekarno Hatta No. 10',
            'latitude' => -6.9450,
            'longitude' => 107.6100,
        ]);

        $this->gudangUtama = Gudang::create([
            'nama' => 'Gudang Logistik Dayeuhkolot',
            'instansi_id' => $this->instansiUtama->id,
            'kode_wilayah' => $this->kecamatan->kode,
            'alamat' => 'Jl. Raya Dayeuhkolot No. 5',
            'latitude' => -6.9881,
            'longitude' => 107.6263,
            'aktif' => true,
        ]);

        $this->pengelola = User::factory()->create([
            'role' => Role::BadanResmi->value,
            'status' => StatusAkun::Aktif->value,
            'instansi_id' => $this->instansiUtama->id,
        ]);
        $this->pengelola->forceFill(['jabatan' => User::JABATAN_PENGELOLA])->save();

        $this->petugas = User::factory()->create([
            'role' => Role::BadanResmi->value,
            'status' => StatusAkun::Aktif->value,
            'instansi_id' => $this->instansiUtama->id,
        ]);
        $this->petugas->forceFill(['jabatan' => User::JABATAN_PETUGAS])->save();

        $this->pelapor = User::factory()->create([
            'role' => Role::KepalaWilayah->value,
            'status' => StatusAkun::Aktif->value,
            'kode_wilayah' => $this->desa->kode,
        ]);

        $this->beras = Komoditas::create(['nama' => 'Beras Medium', 'satuan' => 'kg']);
        $this->minyak = Komoditas::create(['nama' => 'Minyak Goreng', 'satuan' => 'liter']);

        Stok::create([
            'gudang_id' => $this->gudangUtama->id,
            'komoditas_id' => $this->beras->id,
            'jumlah_fisik_layak' => '500.000',
            'is_contoh' => false,
        ]);

        Stok::create([
            'gudang_id' => $this->gudangUtama->id,
            'komoditas_id' => $this->minyak->id,
            'jumlah_fisik_layak' => '200.000',
            'is_contoh' => false,
        ]);
    }

    public function test_buat_rencana_pengiriman_dari_laporan_terverifikasi_berhasil(): void
    {
        $laporan = Laporan::create([
            'kode_laporan' => 'LAP-RENCANA-001',
            'pelapor_id' => $this->pelapor->id,
            'kode_wilayah' => $this->desa->kode,
            'jenis' => 'KEBUTUHAN_PANGAN',
            'deskripsi' => 'Kebutuhan bantuan pangan warga desa.',
            'urgensi' => 'TINGGI',
            'status' => Laporan::STATUS_DIVERIFIKASI,
            'dibuat_pada' => now()->subHours(2),
            'diverifikasi_pada' => now()->subHour(),
            'is_contoh' => false,
        ]);

        $berangkat = Carbon::parse('2026-12-20 08:00:00');
        $estimasi = Carbon::parse('2026-12-20 14:00:00');

        $pengiriman = $this->layanan->buatRencanaPengiriman(
            laporan: $laporan,
            gudangAsal: $this->gudangUtama,
            pembuat: $this->pengelola,
            petugas: $this->petugas,
            jadwalBerangkat: $berangkat,
            daftarDetail: [
                ['komoditas_id' => $this->beras->id, 'jumlah_dikirim' => '150.5'],
                ['komoditas_id' => $this->minyak->id, 'jumlah_dikirim' => 40],
            ],
            estimasiTiba: $estimasi,
        );

        $this->assertSame(Pengiriman::STATUS_DIRENCANAKAN, $pengiriman->status);
        $this->assertMatchesRegularExpression('/\AKP-\d{8}-[A-Z0-9]{6}\z/', $pengiriman->no_resi);
        $this->assertSame($laporan->id, $pengiriman->laporan_id);
        $this->assertSame($this->gudangUtama->id, $pengiriman->gudang_asal_id);
        $this->assertSame($this->desa->kode, $pengiriman->kode_wilayah_tujuan);
        $this->assertSame($this->pengelola->id, $pengiriman->pembuat_id);
        $this->assertSame($this->petugas->id, $pengiriman->petugas_id);
        $this->assertCount(2, $pengiriman->detail);

        $this->assertDatabaseHas('detail_pengiriman', [
            'pengiriman_id' => $pengiriman->id,
            'komoditas_id' => $this->beras->id,
            'jumlah_dikirim' => '150.500',
        ]);
        $this->assertDatabaseHas('detail_pengiriman', [
            'pengiriman_id' => $pengiriman->id,
            'komoditas_id' => $this->minyak->id,
            'jumlah_dikirim' => '40.000',
        ]);
    }

    public function test_menolak_pembuatan_rencana_dari_laporan_belum_diverifikasi(): void
    {
        $laporanDiajukan = Laporan::create([
            'kode_laporan' => 'LAP-RENCANA-002',
            'pelapor_id' => $this->pelapor->id,
            'kode_wilayah' => $this->desa->kode,
            'jenis' => 'KEBUTUHAN_PANGAN',
            'deskripsi' => 'Belum diverifikasi.',
            'urgensi' => 'SEDANG',
            'status' => Laporan::STATUS_DIAJUKAN,
            'dibuat_pada' => now(),
            'is_contoh' => false,
        ]);

        try {
            $this->layanan->buatRencanaPengiriman(
                laporan: $laporanDiajukan,
                gudangAsal: $this->gudangUtama,
                pembuat: $this->pengelola,
                petugas: $this->petugas,
                jadwalBerangkat: '2026-12-20 08:00:00',
                daftarDetail: [
                    ['komoditas_id' => $this->beras->id, 'jumlah_dikirim' => 50],
                ],
            );
            $this->fail('Seharusnya menolak laporan yang belum berstatus DIVERIFIKASI.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('laporan_id', $e->errors());
        }

        $this->assertDatabaseCount('pengiriman', 0);
    }

    public function test_menolak_petugas_instansi_lain_dan_jadwal_estimasi_mundur(): void
    {
        $laporan = Laporan::create([
            'kode_laporan' => 'LAP-RENCANA-003',
            'pelapor_id' => $this->pelapor->id,
            'kode_wilayah' => $this->desa->kode,
            'jenis' => 'KEBUTUHAN_PANGAN',
            'deskripsi' => 'Terverifikasi.',
            'urgensi' => 'TINGGI',
            'status' => Laporan::STATUS_DIVERIFIKASI,
            'dibuat_pada' => now(),
            'is_contoh' => false,
        ]);

        $petugasInstansiLain = User::factory()->create([
            'role' => Role::BadanResmi->value,
            'status' => StatusAkun::Aktif->value,
            'instansi_id' => $this->instansiLain->id,
        ]);
        $petugasInstansiLain->forceFill(['jabatan' => User::JABATAN_PETUGAS])->save();

        try {
            $this->layanan->buatRencanaPengiriman(
                laporan: $laporan,
                gudangAsal: $this->gudangUtama,
                pembuat: $this->pengelola,
                petugas: $petugasInstansiLain,
                jadwalBerangkat: '2026-12-20 08:00:00',
                daftarDetail: [
                    ['komoditas_id' => $this->beras->id, 'jumlah_dikirim' => 50],
                ],
            );
            $this->fail('Seharusnya menolak petugas dari instansi lain.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('petugas_id', $e->errors());
        }

        try {
            $this->layanan->buatRencanaPengiriman(
                laporan: $laporan,
                gudangAsal: $this->gudangUtama,
                pembuat: $this->pengelola,
                petugas: $this->petugas,
                jadwalBerangkat: '2026-12-20 12:00:00',
                daftarDetail: [
                    ['komoditas_id' => $this->beras->id, 'jumlah_dikirim' => 50],
                ],
                estimasiTiba: '2026-12-20 09:00:00',
            );
            $this->fail('Seharusnya menolak estimasi tiba lebih awal dari jadwal berangkat.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('estimasi_tiba', $e->errors());
        }

        $this->assertDatabaseCount('pengiriman', 0);
    }

    public function test_menolak_rencana_pengiriman_jika_instansi_gudang_asal_tidak_aktif(): void
    {
        $instansiNonaktif = Instansi::create([
            'nama' => 'Instansi Nonaktif',
            'alamat' => 'Jl. Nonaktif No. 1',
            'latitude' => -6.9900,
            'longitude' => 107.6300,
        ]);
        $instansiNonaktif->forceFill(['aktif' => false])->save();

        $gudangInstansiNonaktif = Gudang::create([
            'nama' => 'Gudang Instansi Nonaktif',
            'instansi_id' => $instansiNonaktif->id,
            'kode_wilayah' => $this->kecamatan->kode,
            'alamat' => 'Jl. Nonaktif No. 2',
            'latitude' => -6.9910,
            'longitude' => 107.6310,
            'aktif' => true,
        ]);

        $pengelolaNonaktif = User::factory()->create([
            'role' => Role::BadanResmi->value,
            'status' => StatusAkun::Aktif->value,
            'instansi_id' => $instansiNonaktif->id,
        ]);
        $pengelolaNonaktif->forceFill(['jabatan' => User::JABATAN_PENGELOLA])->save();

        $laporan = Laporan::create([
            'kode_laporan' => 'LAP-RENCANA-004',
            'pelapor_id' => $this->pelapor->id,
            'kode_wilayah' => $this->desa->kode,
            'jenis' => 'KEBUTUHAN_PANGAN',
            'deskripsi' => 'Laporan terverifikasi.',
            'urgensi' => 'TINGGI',
            'status' => Laporan::STATUS_DIVERIFIKASI,
            'dibuat_pada' => now(),
            'is_contoh' => false,
        ]);

        try {
            $this->layanan->buatRencanaPengiriman(
                laporan: $laporan,
                gudangAsal: $gudangInstansiNonaktif,
                pembuat: $pengelolaNonaktif,
                petugas: $pengelolaNonaktif,
                jadwalBerangkat: '2026-12-20 08:00:00',
                daftarDetail: [
                    ['komoditas_id' => $this->beras->id, 'jumlah_dikirim' => 50],
                ],
            );
            $this->fail('Seharusnya menolak gudang yang instansinya tidak aktif.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('gudang_asal_id', $e->errors());
        }

        $this->assertDatabaseCount('pengiriman', 0);
    }
}
