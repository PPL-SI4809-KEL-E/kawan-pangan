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
use App\Models\Pengiriman;
use App\Models\Stok;
use App\Models\User;
use App\Models\Wilayah;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AlurWebPersetujuanPembatalanTest extends TestCase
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
     *     laporan: Laporan
     * }
     */
    private function siapkanLingkunganWeb(string $fisikBeras = '400.000'): array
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
            'kode_gudang' => 'GDG-E2E-01',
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
            'name' => 'Pengelola Bulog E2E',
            'role' => Role::BadanResmi,
            'jabatan' => User::JABATAN_PENGELOLA,
            'status' => StatusAkun::Aktif,
            'instansi_id' => $instansi->id,
        ]);

        $petugas = User::factory()->create([
            'name' => 'Petugas Lapangan E2E',
            'role' => Role::BadanResmi,
            'jabatan' => User::JABATAN_PETUGAS,
            'status' => StatusAkun::Aktif,
            'instansi_id' => $instansi->id,
        ]);

        $pelapor = User::factory()->create([
            'role' => Role::KepalaWilayah,
            'status' => StatusAkun::Aktif,
            'kode_wilayah' => '32.04.12',
        ]);

        $laporan = Laporan::create([
            'kode_laporan' => 'LAP-E2E-001',
            'pelapor_id' => $pelapor->id,
            'kode_wilayah' => '32.04.12',
            'jenis' => 'KEBUTUHAN_PANGAN',
            'deskripsi' => 'Kebutuhan beras kecamatan Dayeuhkolot.',
            'urgensi' => 'TINGGI',
            'status' => Laporan::STATUS_DIVERIFIKASI,
            'dibuat_pada' => now(),
            'is_contoh' => false,
        ]);

        return compact('instansi', 'gudang', 'beras', 'stokBeras', 'pengelola', 'petugas', 'laporan');
    }

    private function buatRencanaLangsung(array $env, string $noResi = 'KRM-E2E-001', string $jumlah = '250.000'): Pengiriman
    {
        $pengiriman = Pengiriman::create([
            'no_resi' => $noResi,
            'laporan_id' => $env['laporan']->id,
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
            'jumlah_dikirim' => $jumlah,
        ]);

        return $pengiriman;
    }

    public function test_alur_web_lengkap_buat_rencana_setujui_dan_batalkan_memulihkan_stok(): void
    {
        $env = $this->siapkanLingkunganWeb(fisikBeras: '400.000');

        // 1. Buat rencana pengiriman 250 kg via form web.
        $this->actingAs($env['pengelola'])
            ->post(route('panel.instansi.pengiriman.store'), [
                'laporan_id' => $env['laporan']->id,
                'gudang_asal_id' => $env['gudang']->id,
                'petugas_id' => $env['petugas']->id,
                'jadwal_berangkat' => '2026-12-26 09:00:00',
                'detail' => [
                    ['komoditas_id' => $env['beras']->id, 'jumlah_dikirim' => '250'],
                ],
            ])
            ->assertRedirect(route('panel.instansi.pengiriman.index'))
            ->assertSessionHas('sukses');

        $pengiriman = Pengiriman::latest('id')->firstOrFail();
        $this->assertSame(Pengiriman::STATUS_DIRENCANAKAN, $pengiriman->status);

        // 2. Setujui pengiriman via web -> cadangan aktif 250 kg, stok tersedia 150 kg.
        $this->actingAs($env['pengelola'])
            ->post(route('panel.instansi.pengiriman.setujui', $pengiriman))
            ->assertRedirect(route('panel.instansi.pengiriman.show', $pengiriman))
            ->assertSessionHas('sukses');

        $this->actingAs($env['pengelola'])
            ->get(route('panel.instansi.pengiriman.show', $pengiriman))
            ->assertOk()
            ->assertSee('Cadangan stok')
            ->assertSee('Aktif')
            ->assertSee('Pengelola Bulog E2E');

        $this->actingAs($env['pengelola'])
            ->get(route('panel.instansi.stok.index', ['gudang' => $env['gudang']->id]))
            ->assertOk()
            ->assertSeeInOrder(['Beras Medium', '400', '250', '150']);

        // 3. Batalkan pengiriman via web -> cadangan menjadi Batal, stok tersedia pulih ke 400 kg.
        $this->actingAs($env['pengelola'])
            ->post(route('panel.instansi.pengiriman.batalkan', $pengiriman), [
                'alasan_batal' => 'Kebutuhan dialihkan ke gudang terdekat',
            ])
            ->assertRedirect(route('panel.instansi.pengiriman.show', $pengiriman))
            ->assertSessionHas('sukses');

        $this->assertSame(0, Cadangan::where('pengiriman_id', $pengiriman->id)->aktif()->count());
        $this->assertSame(1, Cadangan::where('pengiriman_id', $pengiriman->id)->batal()->count());

        $this->actingAs($env['pengelola'])
            ->get(route('panel.instansi.pengiriman.show', $pengiriman))
            ->assertOk()
            ->assertSee('Pengiriman dibatalkan')
            ->assertSee('Kebutuhan dialihkan ke gudang terdekat')
            ->assertSee('Batal');

        $this->actingAs($env['pengelola'])
            ->get(route('panel.instansi.stok.index', ['gudang' => $env['gudang']->id]))
            ->assertOk()
            ->assertSeeInOrder(['Beras Medium', '400', '0', '400']);
    }

    public function test_tamu_belum_login_diarahkan_ke_login_pada_semua_rute_setujui_dan_batalkan(): void
    {
        $env = $this->siapkanLingkunganWeb();
        $pengiriman = $this->buatRencanaLangsung($env);

        $this->post(route('panel.instansi.pengiriman.setujui', $pengiriman))
            ->assertRedirect(route('login'));

        $this->post(route('panel.instansi.pengiriman.batalkan', $pengiriman), [
            'alasan_batal' => 'Tamu mencoba membatalkan',
        ])->assertRedirect(route('login'));

        $this->post(route('admin.pengiriman.setujui', $pengiriman))
            ->assertRedirect(route('login'));

        $this->post(route('admin.pengiriman.batalkan', $pengiriman), [
            'alasan_batal' => 'Tamu mencoba membatalkan via admin',
        ])->assertRedirect(route('login'));

        $this->assertSame(Pengiriman::STATUS_DIRENCANAKAN, $pengiriman->fresh()->status);
        $this->assertSame(0, Cadangan::where('pengiriman_id', $pengiriman->id)->count());
    }

    public function test_badan_resmi_tanpa_jabatan_dan_pengelola_nonaktif_ditolak_setujui_dan_batalkan_lewat_web(): void
    {
        $env = $this->siapkanLingkunganWeb();
        $pengiriman = $this->buatRencanaLangsung($env);

        $tanpaJabatan = User::factory()->create([
            'role' => Role::BadanResmi,
            'status' => StatusAkun::Aktif,
            'instansi_id' => $env['instansi']->id,
        ]);
        $tanpaJabatan->forceFill(['jabatan' => null])->save();

        $this->actingAs($tanpaJabatan)
            ->post(route('panel.instansi.pengiriman.setujui', $pengiriman))
            ->assertForbidden();

        $this->actingAs($tanpaJabatan)
            ->post(route('panel.instansi.pengiriman.batalkan', $pengiriman), [
                'alasan_batal' => 'Tanpa jabatan mencoba membatalkan',
            ])
            ->assertForbidden();

        $pengelolaNonaktif = User::factory()->create([
            'role' => Role::BadanResmi,
            'jabatan' => User::JABATAN_PENGELOLA,
            'status' => StatusAkun::Nonaktif,
            'instansi_id' => $env['instansi']->id,
        ]);

        $this->actingAs($pengelolaNonaktif)
            ->post(route('panel.instansi.pengiriman.setujui', $pengiriman))
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors('email');

        $this->actingAs($pengelolaNonaktif)
            ->post(route('panel.instansi.pengiriman.batalkan', $pengiriman), [
                'alasan_batal' => 'Akun nonaktif mencoba membatalkan',
            ])
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors('email');

        $this->assertSame(Pengiriman::STATUS_DIRENCANAKAN, $pengiriman->fresh()->status);
        $this->assertSame(0, Cadangan::where('pengiriman_id', $pengiriman->id)->count());
    }

    public function test_superadmin_menyetujui_lalu_membatalkan_lewat_rute_admin_dengan_tautan_admin_konsisten(): void
    {
        $env = $this->siapkanLingkunganWeb();
        $pengiriman = $this->buatRencanaLangsung($env, 'KRM-ADM-E2E', '180.000');

        $superadmin = User::factory()->create([
            'name' => 'Superadmin Pengawas',
            'role' => Role::Superadmin,
            'status' => StatusAkun::Aktif,
            'instansi_id' => null,
        ]);

        $this->actingAs($superadmin)
            ->get(route('admin.pengiriman.show', $pengiriman))
            ->assertOk()
            ->assertSee(route('admin.pengiriman.index'))
            ->assertSee(route('admin.pengiriman.setujui', $pengiriman))
            ->assertSee(route('admin.pengiriman.batalkan', $pengiriman));

        $this->actingAs($superadmin)
            ->post(route('admin.pengiriman.setujui', $pengiriman))
            ->assertRedirect(route('admin.pengiriman.show', $pengiriman))
            ->assertSessionHas('sukses');

        $this->actingAs($superadmin)
            ->get(route('admin.pengiriman.show', $pengiriman))
            ->assertOk()
            ->assertSee('Superadmin Pengawas')
            ->assertSee('Cadangan stok')
            ->assertSee('Aktif')
            ->assertDontSee('Setujui pengiriman')
            ->assertSee('Batalkan pengiriman');

        $this->actingAs($superadmin)
            ->post(route('admin.pengiriman.batalkan', $pengiriman), [
                'alasan_batal' => 'Evaluasi ulang alokasi provinsi',
            ])
            ->assertRedirect(route('admin.pengiriman.show', $pengiriman))
            ->assertSessionHas('sukses');

        $this->actingAs($superadmin)
            ->get(route('admin.pengiriman.show', $pengiriman))
            ->assertOk()
            ->assertSee('Evaluasi ulang alokasi provinsi')
            ->assertSee('Batal')
            ->assertDontSee('Setujui pengiriman')
            ->assertDontSee('Batalkan pengiriman');

        $this->assertSame(0, Cadangan::where('pengiriman_id', $pengiriman->id)->aktif()->count());
        $this->assertSame(1, Cadangan::where('pengiriman_id', $pengiriman->id)->batal()->count());
    }

    public function test_pengiriman_sudah_diberangkatkan_menyembunyikan_aksi_dan_menolak_pembatalan_web(): void
    {
        $env = $this->siapkanLingkunganWeb(fisikBeras: '400.000');
        $pengiriman = $this->buatRencanaLangsung($env, 'KRM-KIRIM-WEB', '120.000');

        $this->actingAs($env['pengelola'])
            ->post(route('panel.instansi.pengiriman.setujui', $pengiriman))
            ->assertSessionHas('sukses');

        $this->actingAs($env['pengelola'])
            ->post(route('panel.instansi.pengiriman.berangkat', $pengiriman), [
                'lokasi' => 'Gudang Utama Dayeuhkolot',
            ])
            ->assertSessionHas('sukses');

        $urlDetail = route('panel.instansi.pengiriman.show', $pengiriman);

        $this->actingAs($env['pengelola'])
            ->get($urlDetail)
            ->assertOk()
            ->assertSee('Dalam perjalanan')
            ->assertSee('Selesai')
            ->assertDontSee('Setujui pengiriman')
            ->assertDontSee('Batalkan pengiriman');

        $this->actingAs($env['pengelola'])
            ->from($urlDetail)
            ->post(route('panel.instansi.pengiriman.batalkan', $pengiriman), [
                'alasan_batal' => 'Coba batalkan setelah berangkat',
            ])
            ->assertRedirect($urlDetail)
            ->assertSessionHasErrors('status');

        $this->assertSame(Pengiriman::STATUS_DIKIRIM, $pengiriman->fresh()->status);
        $this->assertDatabaseHas('cadangan', [
            'pengiriman_id' => $pengiriman->id,
            'status' => Cadangan::STATUS_SELESAI,
        ]);
    }

    public function test_form_mutasi_stok_menampilkan_penurunan_lalu_pemulihan_stok_tersedia_sebelum_setuju_dan_sesudah_batal(): void
    {
        $env = $this->siapkanLingkunganWeb(fisikBeras: '400.000');
        $pengiriman = $this->buatRencanaLangsung($env, 'KRM-MUT-UI', '250.000');
        $kunci = "{$env['gudang']->id}:{$env['beras']->id}";
        $urlForm = route('panel.instansi.stok.mutasi.create', [
            'gudang' => $env['gudang']->id,
            'komoditas' => $env['beras']->id,
        ]);

        // 1. Sebelum disetujui: cadangan 0, tersedia 400.
        $sebelum = $this->actingAs($env['pengelola'])
            ->get($urlForm)
            ->assertOk()
            ->assertSeeInOrder(['Stok fisik layak', '400 kg', 'Cadangan aktif', '0 kg', 'Stok tersedia (batas keluar)', '400 kg']);
        $this->assertSame('0.000', $sebelum->viewData('ringkasanStok')[$kunci]['cadangan_aktif']);
        $this->assertSame('400.000', $sebelum->viewData('ringkasanStok')[$kunci]['tersedia']);

        // 2. Sesudah disetujui: cadangan 250, tersedia turun ke 150.
        $this->actingAs($env['pengelola'])
            ->post(route('panel.instansi.pengiriman.setujui', $pengiriman))
            ->assertSessionHas('sukses');

        $sesudahSetuju = $this->actingAs($env['pengelola'])
            ->get($urlForm)
            ->assertOk()
            ->assertSeeInOrder(['Stok fisik layak', '400 kg', 'Cadangan aktif', '250 kg', 'Stok tersedia (batas keluar)', '150 kg']);
        $this->assertSame('250.000', $sesudahSetuju->viewData('ringkasanStok')[$kunci]['cadangan_aktif']);
        $this->assertSame('150.000', $sesudahSetuju->viewData('ringkasanStok')[$kunci]['tersedia']);

        // 3. Sesudah dibatalkan: cadangan kembali 0, tersedia pulih ke 400.
        $this->actingAs($env['pengelola'])
            ->post(route('panel.instansi.pengiriman.batalkan', $pengiriman), [
                'alasan_batal' => 'Batal karena penyesuaian jadwal',
            ])
            ->assertSessionHas('sukses');

        $sesudahBatal = $this->actingAs($env['pengelola'])
            ->get($urlForm)
            ->assertOk()
            ->assertSeeInOrder(['Stok fisik layak', '400 kg', 'Cadangan aktif', '0 kg', 'Stok tersedia (batas keluar)', '400 kg']);
        $this->assertSame('0.000', $sesudahBatal->viewData('ringkasanStok')[$kunci]['cadangan_aktif']);
        $this->assertSame('400.000', $sesudahBatal->viewData('ringkasanStok')[$kunci]['tersedia']);
    }

    public function test_isolasi_lintas_instansi_menolak_detail_setujui_batalkan_dan_tidak_bocor_di_filter_daftar(): void
    {
        $env = $this->siapkanLingkunganWeb(fisikBeras: '400.000');
        $pDirencanakan = $this->buatRencanaLangsung($env, 'KRM-RAHASIA-RENCANA', '100.000');
        $pDibatalkan = $this->buatRencanaLangsung($env, 'KRM-RAHASIA-BATAL', '50.000');

        $this->actingAs($env['pengelola'])
            ->post(route('panel.instansi.pengiriman.batalkan', $pDibatalkan), [
                'alasan_batal' => 'Batal internal instansi A',
            ])
            ->assertSessionHas('sukses');

        $instansiLain = Instansi::create([
            'nama' => 'Dinas Pangan Instansi B',
            'alamat' => 'Jl. Braga No. 10',
            'latitude' => -6.91,
            'longitude' => 107.60,
            'aktif' => true,
        ]);

        $pengelolaLain = User::factory()->create([
            'role' => Role::BadanResmi,
            'jabatan' => User::JABATAN_PENGELOLA,
            'status' => StatusAkun::Aktif,
            'instansi_id' => $instansiLain->id,
        ]);

        // Ditolak 403 pada show, setujui, dan batalkan milik instansi A.
        $this->actingAs($pengelolaLain)
            ->get(route('panel.instansi.pengiriman.show', $pDirencanakan))
            ->assertForbidden();

        $this->actingAs($pengelolaLain)
            ->post(route('panel.instansi.pengiriman.setujui', $pDirencanakan))
            ->assertForbidden();

        $this->actingAs($pengelolaLain)
            ->post(route('panel.instansi.pengiriman.batalkan', $pDirencanakan), [
                'alasan_batal' => 'Coba batalkan lintas instansi',
            ])
            ->assertForbidden();

        // Daftar pengiriman instansi B (tab DIRENCANAKAN dan DIBATALKAN) tidak membocorkan resi instansi A.
        $this->actingAs($pengelolaLain)
            ->get(route('panel.instansi.pengiriman.index', ['status' => Pengiriman::STATUS_DIRENCANAKAN]))
            ->assertOk()
            ->assertDontSee('KRM-RAHASIA-RENCANA');

        $this->actingAs($pengelolaLain)
            ->get(route('panel.instansi.pengiriman.index', ['status' => Pengiriman::STATUS_DIBATALKAN]))
            ->assertOk()
            ->assertDontSee('KRM-RAHASIA-BATAL');
    }
}
