<?php

namespace Tests\Feature\Laporan;

use App\Models\DetailLaporan;
use App\Models\LampiranLaporan;
use App\Models\Laporan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * PSKE-120 · Ubah dan hapus laporan hanya saat DRAF; tolak setelah DIAJUKAN.
 */
class UbahHapusLaporanTest extends TestCase
{
    use DataLaporan;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Storage::fake(LampiranLaporan::DISK);
    }

    /**
     * @return array<string, mixed>
     */
    private function dataUbah(array $timpa = []): array
    {
        return array_merge([
            'jenis' => 'BENCANA',
            'urgensi' => 'DARURAT',
            'deskripsi' => 'Banjir merendam lumbung desa.',
            'detail' => [
                ['komoditas_id' => $this->komoditas()->id, 'jumlah_dibutuhkan' => '300,25', 'stok_dilaporkan' => '10'],
                ['komoditas_id' => $this->komoditas('Minyak Goreng', 'liter')->id, 'jumlah_dibutuhkan' => '75', 'stok_dilaporkan' => ''],
                ['komoditas_id' => '', 'jumlah_dibutuhkan' => '', 'stok_dilaporkan' => ''],
            ],
        ], $timpa);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function statusBukanDraf(): array
    {
        return [
            'diajukan' => [Laporan::STATUS_DIAJUKAN],
            'diverifikasi' => [Laporan::STATUS_DIVERIFIKASI],
            'ditolak' => [Laporan::STATUS_DITOLAK],
            'selesai' => [Laporan::STATUS_SELESAI],
        ];
    }

    // ── Ubah ──────────────────────────────────────────────────────

    #[Test]
    public function form_ubah_draf_terisi_data_lama(): void
    {
        $saya = $this->kepalaWilayah();
        $laporan = $this->buatLaporan($saya);

        $this->actingAs($saya)
            ->get(route('panel.wilayah.laporan.edit', $laporan))
            ->assertOk()
            ->assertSee('Ubah laporan '.$laporan->kode_laporan)
            ->assertSee('value="250,5"', false)
            ->assertSee('Stok beras warga menipis.')
            ->assertSee('name="detail[2][komoditas_id]"', false);
    }

    #[Test]
    public function draf_berhasil_diubah_beserta_item(): void
    {
        $saya = $this->kepalaWilayah();
        $laporan = $this->buatLaporan($saya);

        $this->actingAs($saya)
            ->put(route('panel.wilayah.laporan.update', $laporan), $this->dataUbah())
            ->assertRedirect(route('panel.wilayah.laporan.show', $laporan))
            ->assertSessionHas('sukses');

        $laporan->refresh();
        $this->assertSame('BENCANA', $laporan->jenis);
        $this->assertSame('DARURAT', $laporan->urgensi);
        $this->assertSame('Banjir merendam lumbung desa.', $laporan->deskripsi);
        $this->assertSame(Laporan::STATUS_DRAF, $laporan->status);

        $item = $laporan->detail()->with('komoditas')->get()->keyBy('komoditas.nama');
        $this->assertCount(2, $item);
        $this->assertSame('300.250', $item['Beras Medium']->jumlah_dibutuhkan);
        $this->assertSame('10.000', $item['Beras Medium']->stok_dilaporkan);
        $this->assertSame('75.000', $item['Minyak Goreng']->jumlah_dibutuhkan);
        $this->assertNull($item['Minyak Goreng']->stok_dilaporkan);
    }

    #[Test]
    public function angka_tetap_sama_saat_form_ubah_disimpan_tanpa_perubahan(): void
    {
        $saya = $this->kepalaWilayah();
        $laporan = $this->buatLaporan($saya);
        $laporan->detail()->sole()->update(['jumlah_dibutuhkan' => '12.125']);

        $this->actingAs($saya)->get(route('panel.wilayah.laporan.edit', $laporan))->assertOk()->assertSee('value="12,125"', false);
        $isian = $this->dataUbah(['detail' => [['komoditas_id' => $this->komoditas()->id, 'jumlah_dibutuhkan' => '12,125']]]);

        // Isian yang gagal validasi tampil lagi persis seperti yang ditulis, jadi aman dikirim ulang.
        $this->from(route('panel.wilayah.laporan.edit', $laporan))
            ->followingRedirects()
            ->put(route('panel.wilayah.laporan.update', $laporan), ['jenis' => 'NGAWUR'] + $isian)
            ->assertSee('value="12,125"', false);
        $this->put(route('panel.wilayah.laporan.update', $laporan), $isian)->assertSessionHasNoErrors();

        $this->assertSame('12.125', $laporan->detail()->sole()->jumlah_dibutuhkan);
    }

    #[Test]
    public function item_yang_dikosongkan_ikut_terhapus(): void
    {
        $saya = $this->kepalaWilayah();
        $laporan = $this->buatLaporan($saya);
        $minyak = $this->komoditas('Minyak Goreng', 'liter');

        $this->actingAs($saya)->put(route('panel.wilayah.laporan.update', $laporan), $this->dataUbah([
            'detail' => [['komoditas_id' => $minyak->id, 'jumlah_dibutuhkan' => '20']],
        ]))->assertSessionHasNoErrors();

        $this->assertSame([$minyak->id], $laporan->detail()->pluck('komoditas_id')->all());
    }

    #[Test]
    public function validasi_item_ditolak(): void
    {
        $saya = $this->kepalaWilayah();
        $laporan = $this->buatLaporan($saya);
        $beras = $this->komoditas()->id;

        $this->actingAs($saya)->put(route('panel.wilayah.laporan.update', $laporan), $this->dataUbah([
            'jenis' => 'NGAWUR',
            'detail' => [
                ['komoditas_id' => $beras, 'jumlah_dibutuhkan' => '0'],
                ['komoditas_id' => $beras, 'jumlah_dibutuhkan' => '1,2345'],
                ['komoditas_id' => 999999, 'jumlah_dibutuhkan' => '5', 'stok_dilaporkan' => '-1'],
            ],
        ]))->assertSessionHasErrors([
            'jenis',
            'detail.0.jumlah_dibutuhkan',
            'detail.1.komoditas_id',
            'detail.1.jumlah_dibutuhkan',
            'detail.2.komoditas_id',
            'detail.2.stok_dilaporkan',
        ]);

        $this->assertSame('KEKURANGAN_STOK', $laporan->fresh()->jenis);
    }

    #[Test]
    public function minimal_satu_item_wajib(): void
    {
        $saya = $this->kepalaWilayah();
        $laporan = $this->buatLaporan($saya);

        $this->actingAs($saya)->put(route('panel.wilayah.laporan.update', $laporan), $this->dataUbah([
            'detail' => [['komoditas_id' => '', 'jumlah_dibutuhkan' => '']],
        ]))->assertSessionHasErrors(['detail' => 'Isi minimal satu item komoditas.']);

        $this->assertSame(1, $laporan->detail()->count());
    }

    #[Test]
    #[DataProvider('statusBukanDraf')]
    public function laporan_bukan_draf_tidak_bisa_diubah(string $status): void
    {
        $saya = $this->kepalaWilayah();
        $laporan = $this->buatLaporan($saya, ['status' => $status]);

        $this->actingAs($saya)
            ->get(route('panel.wilayah.laporan.edit', $laporan))
            ->assertRedirect(route('panel.wilayah.laporan.show', $laporan))
            ->assertSessionHasErrors('laporan');

        $this->actingAs($saya)
            ->put(route('panel.wilayah.laporan.update', $laporan), $this->dataUbah())
            ->assertRedirect(route('panel.wilayah.laporan.show', $laporan))
            ->assertSessionHasErrors('laporan');

        $this->assertSame('KEKURANGAN_STOK', $laporan->fresh()->jenis);
        $this->assertSame(1, $laporan->detail()->count());
    }

    #[Test]
    public function pesan_penolakan_menyebut_status_laporan(): void
    {
        $saya = $this->kepalaWilayah();
        $laporan = $this->buatLaporan($saya, ['status' => Laporan::STATUS_DIAJUKAN]);

        $this->actingAs($saya)
            ->put(route('panel.wilayah.laporan.update', $laporan), $this->dataUbah())
            ->assertSessionHasErrors(['laporan' => 'Laporan berstatus Diajukan tidak bisa diubah. Hanya laporan Draf yang bisa diubah.']);
    }

    #[Test]
    public function laporan_wilayah_lain_tidak_bisa_diubah(): void
    {
        $lain = $this->kepalaWilayah('32.73.01');
        $laporan = $this->buatLaporan($this->kepalaWilayah('32.04.12'));

        $this->actingAs($lain)->get(route('panel.wilayah.laporan.edit', $laporan))->assertForbidden();
        $this->actingAs($lain)->put(route('panel.wilayah.laporan.update', $laporan), $this->dataUbah())->assertForbidden();
        $this->actingAs($lain)->put(route('panel.wilayah.laporan.update', $laporan), [])->assertForbidden();

        $this->assertSame('KEKURANGAN_STOK', $laporan->fresh()->jenis);
    }

    #[Test]
    public function badan_resmi_tidak_bisa_mengubah_atau_menghapus(): void
    {
        $laporan = $this->buatLaporan($this->kepalaWilayah());
        $badan = User::factory()->badanResmi()->create();

        $this->actingAs($badan)->put(route('panel.wilayah.laporan.update', $laporan), $this->dataUbah())->assertForbidden();
        $this->actingAs($badan)->delete(route('panel.wilayah.laporan.destroy', $laporan))->assertForbidden();
        $this->assertModelExists($laporan);
    }

    // ── Hapus ─────────────────────────────────────────────────────

    #[Test]
    public function draf_berhasil_dihapus_beserta_item_dan_berkas_lampiran(): void
    {
        $saya = $this->kepalaWilayah();
        $laporan = $this->buatLaporan($saya);
        Storage::disk(LampiranLaporan::DISK)->put('laporan/foto.jpg', 'isi');
        LampiranLaporan::create(['laporan_id' => $laporan->id, 'path_file' => 'laporan/foto.jpg']);

        $this->actingAs($saya)
            ->delete(route('panel.wilayah.laporan.destroy', $laporan))
            ->assertRedirect(route('panel.wilayah.laporan.index'))
            ->assertSessionHas('sukses');

        $this->assertModelMissing($laporan);
        $this->assertSame(0, DetailLaporan::where('laporan_id', $laporan->id)->count());
        $this->assertSame(0, LampiranLaporan::where('laporan_id', $laporan->id)->count());
        Storage::disk(LampiranLaporan::DISK)->assertMissing('laporan/foto.jpg');
    }

    #[Test]
    #[DataProvider('statusBukanDraf')]
    public function laporan_bukan_draf_tidak_bisa_dihapus(string $status): void
    {
        $saya = $this->kepalaWilayah();
        $laporan = $this->buatLaporan($saya, ['status' => $status]);
        Storage::disk(LampiranLaporan::DISK)->put('laporan/bukti.pdf', 'isi');
        LampiranLaporan::create(['laporan_id' => $laporan->id, 'path_file' => 'laporan/bukti.pdf']);

        $this->actingAs($saya)
            ->delete(route('panel.wilayah.laporan.destroy', $laporan))
            ->assertRedirect(route('panel.wilayah.laporan.show', $laporan))
            ->assertSessionHasErrors('laporan');

        $this->assertModelExists($laporan);
        Storage::disk(LampiranLaporan::DISK)->assertExists('laporan/bukti.pdf');
    }

    #[Test]
    public function laporan_wilayah_lain_tidak_bisa_dihapus(): void
    {
        $lain = $this->kepalaWilayah('32.73.01');
        $laporan = $this->buatLaporan($this->kepalaWilayah('32.04.12'));

        $this->actingAs($lain)->delete(route('panel.wilayah.laporan.destroy', $laporan))->assertForbidden();
        $this->assertModelExists($laporan);
    }

    // ── Tampilan tombol ───────────────────────────────────────────

    #[Test]
    public function tombol_ubah_dan_hapus_hanya_muncul_untuk_draf(): void
    {
        $saya = $this->kepalaWilayah();
        $draf = $this->buatLaporan($saya);
        $diajukan = $this->buatLaporan($saya, ['status' => Laporan::STATUS_DIAJUKAN]);

        $this->actingAs($saya)->get(route('panel.wilayah.laporan.index'))
            ->assertSee(route('panel.wilayah.laporan.edit', $draf), false)
            ->assertDontSee(route('panel.wilayah.laporan.edit', $diajukan), false);

        $this->actingAs($saya)->get(route('panel.wilayah.laporan.show', $draf))
            ->assertSee('Ubah laporan')
            ->assertSee('Ya, hapus permanen');

        $this->actingAs($saya)->get(route('panel.wilayah.laporan.show', $diajukan))
            ->assertDontSee('Ubah laporan')
            ->assertDontSee('Ya, hapus permanen')
            ->assertSee('tidak bisa diubah atau dihapus lagi');
    }

    #[Test]
    public function baris_komoditas_form_ubah_tidak_bertambah_saat_validasi_gagal(): void
    {
        $saya = $this->kepalaWilayah('32.04.12');
        $laporan = $this->buatLaporan($saya);
        $formulir = route('panel.wilayah.laporan.edit', $laporan);
        $hitung = fn (string $isi): int => substr_count($isi, '[komoditas_id]"');

        $awal = $hitung($this->actingAs($saya)->get($formulir)->assertOk()->getContent());
        $detail = array_fill(0, $awal, ['komoditas_id' => '', 'jumlah_dibutuhkan' => '', 'stok_dilaporkan' => '']);
        $detail[0] = ['komoditas_id' => $this->komoditas()->id, 'jumlah_dibutuhkan' => 'seribu', 'stok_dilaporkan' => ''];

        $isi = $this->from($formulir)->followingRedirects()
            ->put(route('panel.wilayah.laporan.update', $laporan), $this->dataUbah(['detail' => $detail]))
            ->assertOk()->assertSee('value="seribu"', false)->getContent();

        $this->assertSame($awal, $hitung($isi));
    }
}
