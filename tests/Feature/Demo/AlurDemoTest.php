<?php

namespace Tests\Feature\Demo;

use App\Console\Commands\IsiDataDemo;
use App\Models\Gudang;
use App\Models\Komoditas;
use App\Models\Laporan;
use App\Models\Pengiriman;
use App\Models\Stok;
use App\Models\User;
use App\Services\LayananEstimasiStok;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * PSKE-147 · Alur demo utama dari laporan sampai stok wilayah membaik, lewat halaman yang sama
 * dengan yang dipakai pengguna. Bila tes ini gagal, naskah demo bagian E tidak bisa dijalankan.
 */
class AlurDemoTest extends TestCase
{
    use RefreshDatabase;

    private function akun(string $kunci): User
    {
        return User::where('email', IsiDataDemo::AKUN_DEMO[$kunci]['email'])->firstOrFail();
    }

    private function statusBeras(string $kodeGudang, Komoditas $beras): string
    {
        $layanan = app(LayananEstimasiStok::class);
        $baris = $layanan->denganTotalPeriode(
            Stok::where('gudang_id', Gudang::where('kode_gudang', $kodeGudang)->value('id'))->where('komoditas_id', $beras->id),
            Carbon::today(),
        )->get();

        return $layanan->ringkas($baris, Carbon::today())['status'];
    }

    #[Test]
    public function laporan_sampai_penerimaan_membuat_status_lembang_membaik(): void
    {
        $this->withoutVite();
        Storage::fake('local');
        $this->artisan('kawan:data-demo', ['--password' => 'DemoPangan2026'])->assertSuccessful();
        $beras = Komoditas::where('nama_unik', 'beras medium')->firstOrFail();
        $asal = Gudang::where('kode_gudang', 'GDG-BDG-01')->firstOrFail();
        $tujuan = Gudang::where('kode_gudang', 'GDG-KBB-01')->firstOrFail();
        $this->assertSame(LayananEstimasiStok::STATUS_KRITIS, $this->statusBeras('GDG-KBB-01', $beras));

        // 1. Kepala Wilayah membuat dan mengajukan laporan
        $this->actingAs($this->akun('kepala'))->post(route('panel.wilayah.laporan.store'), [
            'aksi' => 'ajukan', 'jenis' => 'KEKURANGAN_STOK', 'urgensi' => 'TINGGI', 'deskripsi' => 'Stok beras Lembang menipis.',
            'detail' => [['komoditas_id' => $beras->id, 'jumlah_dibutuhkan' => '1000', 'stok_dilaporkan' => '900']],
        ])->assertSessionHasNoErrors();
        $laporan = Laporan::latest('id')->firstOrFail();

        // 2. Pengelola memverifikasi, melihat rekomendasi, lalu membuat rencana
        $this->actingAs($this->akun('pengelola'));
        $this->get(route('panel.instansi.laporan.index'))->assertOk()->assertSee($laporan->kode_laporan);
        $this->post(route('panel.instansi.laporan.verifikasi', $laporan))->assertSessionHasNoErrors();
        $this->getJson(route('panel.instansi.pengiriman.rekomendasi', $laporan))->assertOk()
            ->assertJsonPath('gudang_rekomendasi.gudang_id', $asal->id);
        $this->post(route('panel.instansi.pengiriman.store'), [
            'laporan_id' => $laporan->id, 'gudang_asal_id' => $asal->id, 'petugas_id' => $this->akun('petugas')->id,
            'jadwal_berangkat' => now()->addHour()->format('Y-m-d\TH:i'), 'estimasi_tiba' => now()->addHours(4)->format('Y-m-d\TH:i'),
            'detail' => [['komoditas_id' => $beras->id, 'jumlah_dikirim' => '600']],
        ])->assertSessionHasNoErrors();
        $kiriman = Pengiriman::where('laporan_id', $laporan->id)->sole();
        $this->post(route('panel.instansi.pengiriman.setujui', $kiriman))->assertSessionHasNoErrors();

        // 3. Petugas berangkat, mencatat perjalanan, lalu tiba
        $this->actingAs($this->akun('petugas'));
        $this->post(route('panel.instansi.pengiriman.berangkat', $kiriman))->assertSessionHasNoErrors();
        foreach (['PERJALANAN' => 'Setiabudi', 'TIBA' => 'Gudang Pangan Lembang'] as $jenis => $lokasi) {
            $this->post(route('panel.instansi.pengiriman.checkpoint.store', $kiriman), compact('jenis', 'lokasi'))->assertSessionHasNoErrors();
        }

        // 4. Warga melacak dengan nomor resi
        auth()->logout();
        $this->get(route('lacak.index', ['resi' => $kiriman->no_resi]))->assertOk()->assertSee('Setiabudi');

        // 5. Kepala Wilayah menerima dengan selisih 5 kg
        $this->actingAs($this->akun('kepala'))->put(route('panel.wilayah.penerimaan.simpan', $kiriman), [
            'final' => '1', 'gudang_tujuan_id' => $tujuan->id,
            'item' => [$kiriman->detail()->sole()->id => ['jumlah' => '595', 'alasan' => 'Rusak saat pengiriman']],
            'foto' => [UploadedFile::fake()->image('bukti.jpg')],
        ])->assertSessionHasNoErrors();

        // 6. Laporan diterima sebagian, stok Lembang membaik, gudang asal tetap aman
        $this->assertSame(Laporan::STATUS_DITERIMA_SEBAGIAN, $laporan->fresh()->status);
        $this->get(route('panel.wilayah.laporan.show', $laporan))->assertOk()->assertSee('405')->assertSee($kiriman->no_resi);
        $this->assertSame(LayananEstimasiStok::STATUS_WASPADA, $this->statusBeras('GDG-KBB-01', $beras));
        $this->assertSame(LayananEstimasiStok::STATUS_AMAN, $this->statusBeras('GDG-BDG-01', $beras));
    }
}
