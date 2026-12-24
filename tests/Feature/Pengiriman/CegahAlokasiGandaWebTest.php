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
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CegahAlokasiGandaWebTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    /**
     * @return array{
     *     instansi: Instansi,
     *     gudang: Gudang,
     *     beras: Komoditas,
     *     stokBeras: Stok,
     *     pengelola: User,
     *     petugas: User,
     *     pengiriman1: Pengiriman
     * }
     */
    private function siapkanSkenarioWeb(
        string $fisikBeras = '500.000',
        string $jumlahPengiriman1 = '350.000',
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
            'kode_gudang' => 'GDG-WEB-ANTI-01',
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

        $pengiriman1 = Pengiriman::create([
            'no_resi' => 'KRM-WEB-ANTI-001',
            'gudang_asal_id' => $gudang->id,
            'kode_wilayah_tujuan' => '32.04.12',
            'pembuat_id' => $pengelola->id,
            'petugas_id' => $petugas->id,
            'status' => Pengiriman::STATUS_DIRENCANAKAN,
            'jadwal_berangkat' => now()->addDay(),
        ]);

        DetailPengiriman::create([
            'pengiriman_id' => $pengiriman1->id,
            'komoditas_id' => $beras->id,
            'jumlah_dikirim' => $jumlahPengiriman1,
        ]);

        return compact('instansi', 'gudang', 'beras', 'stokBeras', 'pengelola', 'petugas', 'pengiriman1');
    }

    public function test_persetujuan_web_langsung_memperbarui_cadangan_dan_tersedia_di_daftar_stok_serta_form_mutasi(): void
    {
        $env = $this->siapkanSkenarioWeb(fisikBeras: '500.000', jumlahPengiriman1: '350.000');

        $this->actingAs($env['pengelola'])
            ->post(route('panel.instansi.pengiriman.setujui', $env['pengiriman1']))
            ->assertRedirect(route('panel.instansi.pengiriman.show', $env['pengiriman1']))
            ->assertSessionHas('sukses');

        $this->actingAs($env['pengelola'])
            ->get(route('panel.instansi.stok.index', ['gudang' => $env['gudang']->id]))
            ->assertOk()
            ->assertSeeInOrder(['Beras Medium', '500', '350', '150']);

        $this->actingAs($env['pengelola'])
            ->get(route('panel.instansi.stok.mutasi.create', [
                'gudang' => $env['gudang']->id,
                'komoditas' => $env['beras']->id,
            ]))
            ->assertOk()
            ->assertSee('Stok fisik layak')
            ->assertSee('500 kg')
            ->assertSee('Cadangan aktif')
            ->assertSee('350 kg')
            ->assertSee('Stok tersedia (batas keluar)')
            ->assertSee('150 kg')
            ->assertSee('Sebagian stok sedang dicadangkan untuk pengiriman aktif.');
    }

    public function test_form_mutasi_web_menolak_penyaluran_rusak_dan_stock_opname_turun_melebihi_stok_tersedia(): void
    {
        $env = $this->siapkanSkenarioWeb(fisikBeras: '500.000', jumlahPengiriman1: '350.000');

        $this->actingAs($env['pengelola'])
            ->post(route('panel.instansi.pengiriman.setujui', $env['pengiriman1']))
            ->assertSessionHas('sukses');

        $urlForm = route('panel.instansi.stok.mutasi.create');

        $skenarioTolak = [
            ['jenis' => MutasiStok::JENIS_PENYALURAN, 'jumlah' => '151', 'ref' => 'WEB-SALUR-TOLAK'],
            ['jenis' => MutasiStok::JENIS_RUSAK, 'jumlah' => '151', 'ref' => 'WEB-RUSAK-TOLAK'],
            ['jenis' => MutasiStok::JENIS_PENYESUAIAN, 'jumlah' => '340', 'ref' => 'WEB-OPNAME-TOLAK'],
        ];

        foreach ($skenarioTolak as $kasus) {
            $this->actingAs($env['pengelola'])
                ->from($urlForm)
                ->post(route('panel.instansi.stok.mutasi.store'), [
                    'gudang_id' => $env['gudang']->id,
                    'komoditas_id' => $env['beras']->id,
                    'jenis' => $kasus['jenis'],
                    'jumlah' => $kasus['jumlah'],
                    'ref_operasi' => $kasus['ref'],
                ])
                ->assertRedirect($urlForm)
                ->assertSessionHasErrors('jumlah');
        }

        $this->assertSame('500.000', (string) $env['stokBeras']->fresh()->jumlah_fisik_layak);
        $this->assertSame(0, MutasiStok::where('stok_id', $env['stokBeras']->id)->count());
    }

    public function test_form_mutasi_web_mengizinkan_penyaluran_tepat_batas_stok_tersedia_lalu_menolak_sisanya(): void
    {
        $env = $this->siapkanSkenarioWeb(fisikBeras: '500.000', jumlahPengiriman1: '350.000');

        $this->actingAs($env['pengelola'])
            ->post(route('panel.instansi.pengiriman.setujui', $env['pengiriman1']))
            ->assertSessionHas('sukses');

        $this->actingAs($env['pengelola'])
            ->post(route('panel.instansi.stok.mutasi.store'), [
                'gudang_id' => $env['gudang']->id,
                'komoditas_id' => $env['beras']->id,
                'jenis' => MutasiStok::JENIS_PENYALURAN,
                'jumlah' => '150',
                'ref_operasi' => 'WEB-SALUR-PAS',
            ])
            ->assertRedirect(route('panel.instansi.stok.index', ['gudang' => $env['gudang']->id]))
            ->assertSessionHas('sukses');

        $this->assertSame('350.000', (string) $env['stokBeras']->fresh()->jumlah_fisik_layak);

        $urlForm = route('panel.instansi.stok.mutasi.create');

        $this->actingAs($env['pengelola'])
            ->from($urlForm)
            ->post(route('panel.instansi.stok.mutasi.store'), [
                'gudang_id' => $env['gudang']->id,
                'komoditas_id' => $env['beras']->id,
                'jenis' => MutasiStok::JENIS_PENYALURAN,
                'jumlah' => '1',
                'ref_operasi' => 'WEB-SALUR-HABIS',
            ])
            ->assertRedirect($urlForm)
            ->assertSessionHasErrors('jumlah');

        $this->assertSame('350.000', (string) $env['stokBeras']->fresh()->jumlah_fisik_layak);
    }

    public function test_persetujuan_pengiriman_kedua_lewat_web_ditolak_jika_melebihi_sisa_stok_setelah_pertama_disetujui(): void
    {
        $env = $this->siapkanSkenarioWeb(fisikBeras: '500.000', jumlahPengiriman1: '350.000');

        $pengiriman2 = Pengiriman::create([
            'no_resi' => 'KRM-WEB-ANTI-002',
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
            'jumlah_dikirim' => '200.000',
        ]);

        $this->actingAs($env['pengelola'])
            ->post(route('panel.instansi.pengiriman.setujui', $env['pengiriman1']))
            ->assertSessionHas('sukses');

        $urlDetail2 = route('panel.instansi.pengiriman.show', $pengiriman2);

        $this->actingAs($env['pengelola'])
            ->from($urlDetail2)
            ->post(route('panel.instansi.pengiriman.setujui', $pengiriman2))
            ->assertRedirect($urlDetail2)
            ->assertSessionHasErrors('stok');

        $this->assertSame(Pengiriman::STATUS_DIRENCANAKAN, $pengiriman2->fresh()->status);
        $this->assertSame(0, Cadangan::where('pengiriman_id', $pengiriman2->id)->count());
    }

    public function test_form_rencana_pengiriman_web_menolak_jumlah_yang_melebihi_sisa_stok_setelah_persetujuan(): void
    {
        $env = $this->siapkanSkenarioWeb(fisikBeras: '500.000', jumlahPengiriman1: '350.000');

        $this->actingAs($env['pengelola'])
            ->post(route('panel.instansi.pengiriman.setujui', $env['pengiriman1']))
            ->assertSessionHas('sukses');

        $pelapor = User::factory()->create([
            'role' => Role::KepalaWilayah,
            'status' => StatusAkun::Aktif,
            'kode_wilayah' => '32.04.12',
        ]);

        $laporan = Laporan::create([
            'kode_laporan' => 'LAP-WEB-ANTI-01',
            'pelapor_id' => $pelapor->id,
            'kode_wilayah' => '32.04.12',
            'jenis' => 'KEBUTUHAN_PANGAN',
            'deskripsi' => 'Kebutuhan pangan lanjutan.',
            'urgensi' => 'TINGGI',
            'status' => Laporan::STATUS_DIVERIFIKASI,
            'dibuat_pada' => now(),
            'is_contoh' => false,
        ]);

        $urlBuat = route('panel.instansi.pengiriman.create');

        $this->actingAs($env['pengelola'])
            ->from($urlBuat)
            ->post(route('panel.instansi.pengiriman.store'), [
                'laporan_id' => $laporan->id,
                'gudang_asal_id' => $env['gudang']->id,
                'petugas_id' => $env['petugas']->id,
                'jadwal_berangkat' => '2026-12-26 08:00:00',
                'detail' => [
                    ['komoditas_id' => $env['beras']->id, 'jumlah_dikirim' => '200'],
                ],
            ])
            ->assertRedirect($urlBuat)
            ->assertSessionHasErrors('detail.0.jumlah_dikirim');

        $this->assertSame(1, Pengiriman::count());

        $this->actingAs($env['pengelola'])
            ->from($urlBuat)
            ->post(route('panel.instansi.pengiriman.store'), [
                'laporan_id' => $laporan->id,
                'gudang_asal_id' => $env['gudang']->id,
                'petugas_id' => $env['petugas']->id,
                'jadwal_berangkat' => '2026-12-26 08:00:00',
                'detail' => [
                    ['komoditas_id' => $env['beras']->id, 'jumlah_dikirim' => '150'],
                ],
            ])
            ->assertRedirect(route('panel.instansi.pengiriman.index'))
            ->assertSessionHas('sukses');

        $this->assertSame(2, Pengiriman::count());
    }
}
