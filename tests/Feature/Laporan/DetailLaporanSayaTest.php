<?php

namespace Tests\Feature\Laporan;

use App\Models\LampiranLaporan;
use App\Models\Laporan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * PSKE-121 · Layar M-09: detail laporan, lampiran privat, riwayat status, dan alasan.
 */
class DetailLaporanSayaTest extends TestCase
{
    use DataLaporan;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Storage::fake(LampiranLaporan::DISK);
    }

    private function lampiran(Laporan $laporan, string $path = 'laporan/foto-gudang.jpg'): LampiranLaporan
    {
        Storage::disk(LampiranLaporan::DISK)->put($path, 'isi-berkas');

        return LampiranLaporan::create([
            'laporan_id' => $laporan->id,
            'path_file' => $path,
            'jenis_file' => 'image/jpeg',
            'diunggah_pada' => now(),
        ]);
    }

    #[Test]
    public function detail_menampilkan_informasi_dan_item_komoditas(): void
    {
        $saya = $this->kepalaWilayah();
        $laporan = $this->buatLaporan($saya, ['kode_laporan' => 'LPR-DETAIL']);

        $this->actingAs($saya)
            ->get(route('panel.wilayah.laporan.show', $laporan))
            ->assertOk()
            ->assertSee('Laporan LPR-DETAIL')
            ->assertSee('Dayeuhkolot')
            ->assertSee('Kekurangan stok')
            ->assertSee('Tinggi')
            ->assertDontSee('KEKURANGAN_STOK')
            ->assertSee('Stok beras warga menipis.')
            ->assertSeeInOrder(['Beras Medium', 'kg', '250,5', '40'])
            ->assertSee('<span class="badge badge-netral">Draf</span>', false);
    }

    #[Test]
    public function laporan_wilayah_lain_tidak_bisa_dibuka(): void
    {
        $saya = $this->kepalaWilayah('32.04.12');
        $lain = $this->kepalaWilayah('32.73.01');
        $laporan = $this->buatLaporan($lain);

        $this->actingAs($saya)
            ->get(route('panel.wilayah.laporan.show', $laporan))
            ->assertForbidden();
    }

    #[Test]
    public function riwayat_status_urut_dari_draf_sampai_ditolak_beserta_alasan(): void
    {
        $saya = $this->kepalaWilayah();
        $verifikator = User::factory()->badanResmi()->create(['name' => 'Petugas Verifikasi']);
        $laporan = $this->buatLaporan($saya, [
            'status' => Laporan::STATUS_DITOLAK,
            'dibuat_pada' => '2026-12-01 08:00:00',
            'diajukan_pada' => '2026-12-01 09:30:00',
            'diverifikasi_pada' => '2026-12-02 10:15:00',
            'verifikator_id' => $verifikator->id,
            'alasan_penolakan' => 'Jumlah kebutuhan belum disertai data penduduk terdampak.',
        ]);

        $this->actingAs($saya)
            ->get(route('panel.wilayah.laporan.show', $laporan))
            ->assertOk()
            ->assertSeeInOrder([
                'Dibuat sebagai draf', '01 Des 2026 08:00',
                'Diajukan ke Badan Resmi', '01 Des 2026 09:30',
                'Ditolak', '02 Des 2026 10:15', 'Petugas Verifikasi',
            ])
            ->assertSee('Alasan penolakan:')
            ->assertSee('Jumlah kebutuhan belum disertai data penduduk terdampak.')
            ->assertDontSee('data-riwayat="DIVERIFIKASI"', false);
    }

    #[Test]
    public function laporan_diverifikasi_tidak_menampilkan_alasan_penolakan(): void
    {
        $saya = $this->kepalaWilayah();
        $laporan = $this->buatLaporan($saya, [
            'status' => Laporan::STATUS_DIVERIFIKASI,
            'diajukan_pada' => now()->subDay(),
            'diverifikasi_pada' => now(),
        ]);

        $this->actingAs($saya)
            ->get(route('panel.wilayah.laporan.show', $laporan))
            ->assertOk()
            ->assertSee('data-riwayat="DIVERIFIKASI"', false)
            ->assertDontSee('Alasan penolakan:');
    }

    #[Test]
    public function alasan_penutupan_tampil_untuk_laporan_selesai(): void
    {
        $saya = $this->kepalaWilayah();
        $laporan = $this->buatLaporan($saya, [
            'status' => Laporan::STATUS_SELESAI,
            'alasan_penutupan' => 'Bantuan sudah diterima seluruhnya.',
        ]);

        $this->actingAs($saya)
            ->get(route('panel.wilayah.laporan.show', $laporan))
            ->assertOk()
            ->assertSee('Alasan penutupan:')
            ->assertSee('Bantuan sudah diterima seluruhnya.')
            ->assertSee('data-riwayat="SELESAI"', false);
    }

    #[Test]
    public function lampiran_tampil_lewat_route_privat_bukan_url_publik(): void
    {
        $saya = $this->kepalaWilayah();
        $laporan = $this->buatLaporan($saya);
        $lampiran = $this->lampiran($laporan);

        $this->actingAs($saya)
            ->get(route('panel.wilayah.laporan.show', $laporan))
            ->assertOk()
            ->assertSee(route('panel.wilayah.laporan.lampiran', [$laporan, $lampiran]), false)
            ->assertSee('foto-gudang.jpg')
            ->assertDontSee('/storage/laporan/', false);
    }

    #[Test]
    public function lampiran_bisa_diunduh_pemilik_wilayah(): void
    {
        $saya = $this->kepalaWilayah();
        $laporan = $this->buatLaporan($saya);
        $lampiran = $this->lampiran($laporan);

        $respons = $this->actingAs($saya)->get(route('panel.wilayah.laporan.lampiran', [$laporan, $lampiran]));

        $respons->assertOk()->assertDownload('foto-gudang.jpg');
        $this->assertSame('isi-berkas', $respons->streamedContent());
    }

    #[Test]
    public function lampiran_tidak_bisa_diunduh_kepala_wilayah_lain(): void
    {
        $lain = $this->kepalaWilayah('32.73.01');
        $laporan = $this->buatLaporan($this->kepalaWilayah('32.04.12'));
        $lampiran = $this->lampiran($laporan);

        $this->actingAs($lain)
            ->get(route('panel.wilayah.laporan.lampiran', [$laporan, $lampiran]))
            ->assertForbidden();
    }

    #[Test]
    public function lampiran_laporan_lain_tidak_bisa_ditukar_lewat_url(): void
    {
        $saya = $this->kepalaWilayah('32.04.12');
        $laporanSaya = $this->buatLaporan($saya);
        $laporanLain = $this->buatLaporan($this->kepalaWilayah('32.73.01'));
        $lampiranLain = $this->lampiran($laporanLain, 'laporan/rahasia.pdf');

        $this->actingAs($saya)
            ->get(route('panel.wilayah.laporan.lampiran', [$laporanSaya, $lampiranLain]))
            ->assertNotFound();
    }

    #[Test]
    public function berkas_lampiran_hilang_menghasilkan_404(): void
    {
        $saya = $this->kepalaWilayah();
        $laporan = $this->buatLaporan($saya);
        $lampiran = $this->lampiran($laporan);
        Storage::disk(LampiranLaporan::DISK)->delete($lampiran->path_file);

        $this->actingAs($saya)
            ->get(route('panel.wilayah.laporan.lampiran', [$laporan, $lampiran]))
            ->assertNotFound();
    }

    #[Test]
    public function daftar_punya_tautan_ke_detail(): void
    {
        $saya = $this->kepalaWilayah();
        $laporan = $this->buatLaporan($saya);

        $this->actingAs($saya)
            ->get(route('panel.wilayah.laporan.index'))
            ->assertSee(route('panel.wilayah.laporan.show', $laporan), false);
    }
}
