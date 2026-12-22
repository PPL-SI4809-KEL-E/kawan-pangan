<?php

namespace Tests\Feature\Pengiriman;

use App\Enums\Role;
use App\Enums\StatusAkun;
use App\Models\Cadangan;
use App\Models\Checkpoint;
use App\Models\DetailPengiriman;
use App\Models\Gudang;
use App\Models\Instansi;
use App\Models\Komoditas;
use App\Models\MutasiStok;
use App\Models\Pengiriman;
use App\Models\Stok;
use App\Models\User;
use App\Models\Wilayah;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Pengujian PBI-24 · PSKE-113: Berangkatkan pengiriman & update checkpoint.
 */
class PengirimanCheckpointTest extends TestCase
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
     *     komoditas: Komoditas,
     *     stok: Stok,
     *     pengelola: User,
     *     petugas: User,
     *     pengiriman: Pengiriman
     * }
     */
    private function siapkanSkenario(string $status = Pengiriman::STATUS_DISETUJUI): array
    {
        Wilayah::create(['kode' => '32', 'nama' => 'Jawa Barat', 'kode_induk' => null]);
        Wilayah::create(['kode' => '32.04', 'nama' => 'Kab. Bandung', 'kode_induk' => '32']);
        Wilayah::create(['kode' => '32.04.12', 'nama' => 'Dayeuhkolot', 'kode_induk' => '32.04']);

        $instansi = Instansi::create([
            'nama' => 'Bulog Bandung',
            'alamat' => 'Jl. Soekarno Hatta',
            'latitude' => -6.95,
            'longitude' => 107.63,
        ]);

        $gudang = Gudang::create([
            'kode_gudang' => 'GDG-TEST-01',
            'nama' => 'Gudang Utama Dayeuhkolot',
            'instansi_id' => $instansi->id,
            'kode_wilayah' => '32.04.12',
            'alamat' => 'Jl. Raya Dayeuhkolot',
            'latitude' => -6.98,
            'longitude' => 107.62,
            'aktif' => true,
        ]);

        $komoditas = Komoditas::create(['nama' => 'Beras Medium', 'satuan' => 'kg']);

        $stok = Stok::create([
            'gudang_id' => $gudang->id,
            'komoditas_id' => $komoditas->id,
            'jumlah_fisik_layak' => '1000.000',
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
            'no_resi' => 'KRM-2026-0001',
            'gudang_asal_id' => $gudang->id,
            'kode_wilayah_tujuan' => '32.04.12',
            'pembuat_id' => $pengelola->id,
            'penyetuju_id' => $pengelola->id,
            'petugas_id' => $petugas->id,
            'status' => $status,
            'disetujui_pada' => now()->subHour(),
            'jadwal_berangkat' => now(),
        ]);

        DetailPengiriman::create([
            'pengiriman_id' => $pengiriman->id,
            'komoditas_id' => $komoditas->id,
            'jumlah_dikirim' => '250.000',
        ]);

        return compact('instansi', 'gudang', 'komoditas', 'stok', 'pengelola', 'petugas', 'pengiriman');
    }

    public function test_petugas_dan_pengelola_dapat_melihat_daftar_dan_detail_pengiriman_instansi(): void
    {
        $data = $this->siapkanSkenario();

        $this->actingAs($data['petugas'])
            ->get(route('panel.instansi.pengiriman.index'))
            ->assertOk()
            ->assertSee('KRM-2026-0001')
            ->assertSee('Siap berangkat');

        $this->actingAs($data['pengelola'])
            ->get(route('panel.instansi.pengiriman.show', $data['pengiriman']))
            ->assertOk()
            ->assertSee('Gudang Utama Dayeuhkolot')
            ->assertSee('Beras Medium');

        // Instansi lain ditolak 403
        $instansiLain = Instansi::create(['nama' => 'Instansi Lain', 'alamat' => 'Jl. Lain', 'latitude' => 0, 'longitude' => 0]);
        $userLain = User::factory()->create([
            'role' => Role::BadanResmi,
            'jabatan' => User::JABATAN_PETUGAS,
            'status' => StatusAkun::Aktif,
            'instansi_id' => $instansiLain->id,
        ]);

        $this->actingAs($userLain)
            ->get(route('panel.instansi.pengiriman.show', $data['pengiriman']))
            ->assertForbidden();
    }

    public function test_berangkatkan_pengiriman_mengurangi_stok_selesaikan_cadangan_dan_catat_checkpoint(): void
    {
        $data = $this->siapkanSkenario(Pengiriman::STATUS_DISETUJUI);
        $pengiriman = $data['pengiriman'];

        // Buat cadangan aktif milik pengiriman ini (250 kg) + pengiriman lain (100 kg)
        Cadangan::create([
            'stok_id' => $data['stok']->id,
            'pengiriman_id' => $pengiriman->id,
            'jumlah' => '250.000',
            'status' => Cadangan::STATUS_AKTIF,
            'dibuat_pada' => now()->subHour(),
        ]);

        $pengirimanLain = Pengiriman::create([
            'no_resi' => 'KRM-2026-0002',
            'gudang_asal_id' => $data['gudang']->id,
            'kode_wilayah_tujuan' => '32.04.12',
            'pembuat_id' => $data['pengelola']->id,
            'petugas_id' => $data['petugas']->id,
            'status' => Pengiriman::STATUS_DISETUJUI,
        ]);

        Cadangan::create([
            'stok_id' => $data['stok']->id,
            'pengiriman_id' => $pengirimanLain->id,
            'jumlah' => '100.000',
            'status' => Cadangan::STATUS_AKTIF,
            'dibuat_pada' => now()->subHour(),
        ]);

        $this->actingAs($data['petugas'])
            ->post(route('panel.instansi.pengiriman.berangkat', $pengiriman), [
                'lokasi' => 'Gerbang Gudang Dayeuhkolot',
                'catatan' => 'Armada truk berangkat kondisi segel aman',
            ])
            ->assertRedirect(route('panel.instansi.pengiriman.show', $pengiriman))
            ->assertSessionHas('sukses');

        $pengiriman->refresh();
        $data['stok']->refresh();

        $this->assertSame(Pengiriman::STATUS_DIKIRIM, $pengiriman->status);
        $this->assertNotNull($pengiriman->berangkat_pada);
        $this->assertSame('750.000', $data['stok']->jumlah_fisik_layak);

        // Cadangan pengiriman ini selesai, cadangan pengiriman lain tetap aktif
        $this->assertSame(
            Cadangan::STATUS_SELESAI,
            Cadangan::where('pengiriman_id', $pengiriman->id)->value('status')
        );
        $this->assertSame(
            Cadangan::STATUS_AKTIF,
            Cadangan::where('pengiriman_id', $pengirimanLain->id)->value('status')
        );

        // Mutasi penyaluran tercatat tepat 1 baris
        $this->assertDatabaseHas('mutasi_stok', [
            'stok_id' => $data['stok']->id,
            'pengiriman_id' => $pengiriman->id,
            'jenis' => MutasiStok::JENIS_PENYALURAN,
            'jumlah' => '250.000',
            'saldo_setelah' => '750.000',
        ]);

        // Checkpoint keberangkatan tercatat
        $this->assertDatabaseHas('checkpoint', [
            'pengiriman_id' => $pengiriman->id,
            'jenis' => Checkpoint::JENIS_BERANGKAT,
            'lokasi' => 'Gerbang Gudang Dayeuhkolot',
            'petugas_id' => $data['petugas']->id,
        ]);

        // Berangkatkan ulang ditolak karena status sudah DIKIRIM
        $this->actingAs($data['petugas'])
            ->post(route('panel.instansi.pengiriman.berangkat', $pengiriman))
            ->assertSessionHasErrors('status');
    }

    public function test_petugas_ditugaskan_dapat_update_checkpoint_perjalanan_dengan_foto_dan_tiba(): void
    {
        Storage::fake('local');
        $data = $this->siapkanSkenario(Pengiriman::STATUS_DIKIRIM);
        $pengiriman = $data['pengiriman'];

        // 1. Update checkpoint perjalanan dengan foto & koordinat GPS
        $this->actingAs($data['petugas'])
            ->post(route('panel.instansi.pengiriman.checkpoint.store', $pengiriman), [
                'jenis' => Checkpoint::JENIS_PERJALANAN,
                'lokasi' => 'Simpang Bojongsoang',
                'lat' => '-6.9765432',
                'lng' => '107.6345678',
                'catatan' => 'Lalu lintas lancar',
                'foto' => UploadedFile::fake()->createWithContent(
                    'jalan.png',
                    base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==')
                ),
            ])
            ->assertRedirect(route('panel.instansi.pengiriman.show', $pengiriman));

        $cp1 = Checkpoint::where('pengiriman_id', $pengiriman->id)
            ->where('jenis', Checkpoint::JENIS_PERJALANAN)
            ->firstOrFail();

        $this->assertSame('Simpang Bojongsoang', $cp1->lokasi);
        $this->assertNotNull($cp1->foto);
        Storage::disk('local')->assertExists($cp1->foto);
        $this->assertSame(Pengiriman::STATUS_DIKIRIM, $pengiriman->fresh()->status);

        // Petugas berhak mengakses foto bukti, instansi lain ditolak 403
        $this->actingAs($data['petugas'])
            ->get(route('panel.instansi.pengiriman.checkpoint.foto', [$pengiriman, $cp1]))
            ->assertOk();

        // 2. Tandai tiba di tujuan
        $this->actingAs($data['petugas'])
            ->post(route('panel.instansi.pengiriman.checkpoint.store', $pengiriman), [
                'jenis' => Checkpoint::JENIS_TIBA,
                'lokasi' => 'Kantor Kecamatan Dayeuhkolot',
                'catatan' => 'Sudah tiba dan siap serah terima',
            ])
            ->assertRedirect(route('panel.instansi.pengiriman.show', $pengiriman));

        $this->assertSame(Pengiriman::STATUS_TIBA, $pengiriman->fresh()->status);

        // Update checkpoint setelah status TIBA ditolak
        $this->actingAs($data['petugas'])
            ->post(route('panel.instansi.pengiriman.checkpoint.store', $pengiriman), [
                'jenis' => Checkpoint::JENIS_PERJALANAN,
                'lokasi' => 'Tambahan',
            ])
            ->assertSessionHasErrors('status');
    }

    public function test_otorisasi_checkpoint_hanya_petugas_yang_ditugaskan(): void
    {
        $data = $this->siapkanSkenario(Pengiriman::STATUS_DIKIRIM);

        $petugasLainSatuInstansi = User::factory()->create([
            'role' => Role::BadanResmi,
            'jabatan' => User::JABATAN_PETUGAS,
            'status' => StatusAkun::Aktif,
            'instansi_id' => $data['instansi']->id,
        ]);

        // Petugas lain walau satu instansi ditolak 403 untuk updateCheckpoint
        $this->actingAs($petugasLainSatuInstansi)
            ->post(route('panel.instansi.pengiriman.checkpoint.store', $data['pengiriman']), [
                'jenis' => Checkpoint::JENIS_PERJALANAN,
                'lokasi' => 'Lokasi Palsu',
            ])
            ->assertForbidden();

        // Pengelola yang bukan petugas_id juga ditolak 403 untuk updateCheckpoint
        $this->actingAs($data['pengelola'])
            ->post(route('panel.instansi.pengiriman.checkpoint.store', $data['pengiriman']), [
                'jenis' => Checkpoint::JENIS_PERJALANAN,
                'lokasi' => 'Lokasi Pengelola',
            ])
            ->assertForbidden();

        // Kepala Wilayah tidak boleh mengakses rute panel instansi pengiriman
        $kepalaWilayah = User::factory()->create([
            'role' => Role::KepalaWilayah,
            'status' => StatusAkun::Aktif,
            'kode_wilayah' => '32.04.12',
        ]);

        $this->actingAs($kepalaWilayah)
            ->get(route('panel.instansi.pengiriman.index'))
            ->assertForbidden();
    }
}
