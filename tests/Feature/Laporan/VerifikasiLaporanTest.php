<?php

namespace Tests\Feature\Laporan;

use App\Models\CakupanGudang;
use App\Models\Gudang;
use App\Models\Instansi;
use App\Models\Laporan;
use App\Models\Pengiriman;
use App\Models\Stok;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * PBI-20 / PSKE-109 · Laporan masuk, verifikasi, penolakan, dan penutupan.
 */
class VerifikasiLaporanTest extends TestCase
{
    use DataLaporan;
    use RefreshDatabase;

    private User $kepala;

    private User $pengelola;

    private Gudang $gudang;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->kepala = $this->kepalaWilayah('32.04.12');
        $instansi = Instansi::create(['nama' => 'Bulog Uji', 'alamat' => 'Jl. Uji', 'latitude' => -7, 'longitude' => 107]);
        $this->gudang = Gudang::create([
            'nama' => 'Gudang Uji', 'instansi_id' => $instansi->id, 'kode_wilayah' => '32.04.12',
            'alamat' => 'Jl. Uji', 'latitude' => -7, 'longitude' => 107, 'aktif' => true,
        ]);
        CakupanGudang::create(['gudang_id' => $this->gudang->id, 'kode_kecamatan' => '32.04.12', 'is_utama' => true]);
        $this->pengelola = User::factory()->pengelola($instansi->id)->create();
    }

    private function diajukan(array $atribut = []): Laporan
    {
        return $this->buatLaporan($this->kepala, $atribut + ['status' => Laporan::STATUS_DIAJUKAN, 'diajukan_pada' => now()]);
    }

    #[Test]
    public function daftar_menyaring_cakupan_dan_urgensi_serta_menyembunyikan_draf(): void
    {
        $this->diajukan(['kode_laporan' => 'LPR-DALAM', 'urgensi' => 'DARURAT']);
        $this->diajukan(['kode_laporan' => 'LPR-LUAR', 'kode_wilayah' => '32.04.13']);
        $draf = $this->buatLaporan($this->kepala, ['kode_laporan' => 'LPR-DRAF']);
        $url = fn (array $q = []) => route('panel.instansi.laporan.index', $q);

        $this->actingAs($this->pengelola);
        $this->get($url())->assertOk()->assertSee('LPR-DALAM')->assertDontSee('LPR-LUAR')->assertDontSee('LPR-DRAF');
        $this->get($url(['cakupan' => 'semua']))->assertSee('LPR-DALAM')->assertSee('LPR-LUAR')->assertDontSee('LPR-DRAF');
        $this->get($url(['urgensi' => 'RENDAH']))->assertDontSee('LPR-DALAM');
        $this->get(route('panel.instansi.laporan.show', $draf))->assertNotFound();
    }

    #[Test]
    public function verifikasi_mencatat_verifikator_dan_memberi_tahu_pelapor(): void
    {
        $laporan = $this->diajukan();

        $this->actingAs($this->pengelola)->get(route('panel.instansi.laporan.show', $laporan))->assertOk()->assertSee('Verifikasi laporan');
        $this->post(route('panel.instansi.laporan.verifikasi', $laporan))->assertSessionHasNoErrors();

        $laporan->refresh();
        $this->assertSame(Laporan::STATUS_DIVERIFIKASI, $laporan->status);
        $this->assertSame($this->pengelola->id, $laporan->verifikator_id);
        $this->assertNotNull($laporan->diverifikasi_pada);
        $this->post(route('panel.instansi.laporan.verifikasi', $laporan))->assertSessionHasErrors('laporan');
        $this->assertDatabaseCount('notifikasi', 1);

        $this->actingAs($this->kepala)->get(route('panel.wilayah'))->assertOk()->assertSee($laporan->kode_laporan)->assertSee('Baru');
        $this->get(route('panel.wilayah.laporan.show', $laporan))->assertOk();
        $this->assertDatabaseHas('notifikasi', ['penerima_id' => $this->kepala->id, 'dibaca' => true]);
    }

    #[Test]
    public function penolakan_wajib_beralasan_dan_alasannya_terlihat_pelapor(): void
    {
        $laporan = $this->diajukan();
        $url = route('panel.instansi.laporan.tolak', $laporan);

        $this->actingAs($this->pengelola)->post($url)->assertSessionHasErrors('alasan_penolakan');
        $this->post($url, ['alasan_penolakan' => str_repeat('a', 256)])->assertSessionHasErrors('alasan_penolakan');
        $this->assertSame(Laporan::STATUS_DIAJUKAN, $laporan->fresh()->status);

        $this->post($url, ['alasan_penolakan' => 'Jumlah KK belum sesuai data.'])->assertSessionHasNoErrors();
        $this->actingAs($this->kepala)->get(route('panel.wilayah.laporan.show', $laporan))
            ->assertSee('Ditolak')->assertSee('Jumlah KK belum sesuai data.');
    }

    #[Test]
    public function penutupan_wajib_beralasan_dan_ditahan_selama_pengiriman_berjalan(): void
    {
        $laporan = $this->diajukan(['status' => Laporan::STATUS_DIVERIFIKASI]);
        $kiriman = Pengiriman::create([
            'no_resi' => 'KRM-TUTUP', 'laporan_id' => $laporan->id, 'gudang_asal_id' => $this->gudang->id,
            'kode_wilayah_tujuan' => '32.04.12', 'petugas_id' => $this->pengelola->id, 'status' => Pengiriman::STATUS_DIRENCANAKAN,
        ]);
        $url = route('panel.instansi.laporan.tutup', $laporan);

        $this->actingAs($this->pengelola)->post($url)->assertSessionHasErrors('alasan_penutupan');
        $this->post($url, ['alasan_penutupan' => 'Sudah dibantu BPBD.'])->assertSessionHasErrors('laporan');

        $kiriman->update(['status' => Pengiriman::STATUS_DIBATALKAN]);
        $this->post($url, ['alasan_penutupan' => 'Sudah dibantu BPBD.'])->assertSessionHasNoErrors();
        $this->assertSame(Laporan::STATUS_SELESAI, $laporan->fresh()->status);
        $this->get(route('panel.instansi.laporan.show', $laporan))->assertSee('Ditutup oleh Badan Resmi')->assertSee('Sudah dibantu BPBD.');
    }

    #[Test]
    public function petugas_hanya_melihat_dan_kepala_wilayah_tidak_bisa_memverifikasi(): void
    {
        $laporan = $this->diajukan();
        $url = route('panel.instansi.laporan.verifikasi', $laporan);

        $this->actingAs(User::factory()->petugas($this->pengelola->instansi_id)->create());
        $this->get(route('panel.instansi.laporan.show', $laporan))->assertOk()->assertDontSee('Tolak laporan');
        $this->post($url)->assertForbidden();
        $this->actingAs($this->kepala)->post($url)->assertForbidden();
        $this->assertSame(Laporan::STATUS_DIAJUKAN, $laporan->fresh()->status);
    }

    #[Test]
    public function stok_gudang_terlihat_di_halaman_periksa_laporan(): void
    {
        $laporan = $this->diajukan();
        $laporan->detail()->create(['komoditas_id' => $this->komoditas('Gula Pasir')->id, 'jumlah_dibutuhkan' => 10]);
        Stok::create(['gudang_id' => $this->gudang->id, 'komoditas_id' => $this->komoditas()->id, 'jumlah_fisik_layak' => 4500]);
        $url = route('panel.instansi.laporan.show', $laporan);

        $this->actingAs($this->pengelola)->get($url)->assertOk()
            ->assertSeeInOrder(['Stok gudang untuk laporan ini', 'Gudang Uji', '4.500 kg', 'Cukup', '0 kg', 'Kosong']);

        $this->actingAs(User::factory()->petugas($this->gudang->instansi_id)->create())->get($url)->assertOk()
            ->assertDontSee('Stok gudang untuk laporan ini');
    }
}
