<?php

namespace Tests\Feature\Laporan;

use App\Models\LampiranLaporan;
use App\Models\Laporan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * PBI-18 / PSKE-94 · Buat draf, unggah lampiran, dan ajukan laporan kebutuhan.
 */
class BuatAjukanLaporanTest extends TestCase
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
    private function isian(array $timpa = []): array
    {
        return array_merge([
            'aksi' => 'draf',
            'jenis' => 'BENCANA',
            'urgensi' => 'TINGGI',
            'deskripsi' => 'Banjir, 300 KK butuh beras.',
            'detail' => [
                ['komoditas_id' => $this->komoditas()->id, 'jumlah_dibutuhkan' => '1000,5', 'stok_dilaporkan' => '40'],
                ['komoditas_id' => '', 'jumlah_dibutuhkan' => '', 'stok_dilaporkan' => ''],
            ],
        ], $timpa);
    }

    #[Test]
    public function draf_tersimpan_untuk_wilayah_akun_walau_kode_wilayah_dikirim_dari_form(): void
    {
        $kepala = $this->kepalaWilayah('32.04.12');

        $this->actingAs($kepala)->get(route('panel.wilayah.laporan.create'))->assertOk()->assertSee('Dayeuhkolot');
        $this->post(route('panel.wilayah.laporan.store'), $this->isian(['kode_wilayah' => '32.73.01']))
            ->assertSessionHasNoErrors();

        $laporan = Laporan::sole();
        $this->assertSame('32.04.12', $laporan->kode_wilayah);
        $this->assertSame($kepala->id, $laporan->pelapor_id);
        $this->assertSame(Laporan::STATUS_DRAF, $laporan->status);
        $this->assertNull($laporan->diajukan_pada);
        $this->assertSame('1000.500', $laporan->detail()->sole()->jumlah_dibutuhkan);
    }

    #[Test]
    public function angka_dengan_titik_ribuan_tidak_terbaca_sebagai_desimal(): void
    {
        $harapan = ['1.000' => '1000.000', '12.500,5' => '12500.500', '1.250.000' => '1250000.000', '12,125' => '12.125', '0.125' => '0.125'];
        $this->actingAs($this->kepalaWilayah('32.04.12'));

        foreach ($harapan as $ditulis => $tersimpan) {
            $this->post(route('panel.wilayah.laporan.store'), $this->isian(['detail' => [
                ['komoditas_id' => $this->komoditas()->id, 'jumlah_dibutuhkan' => $ditulis, 'stok_dilaporkan' => $ditulis],
            ]]))->assertSessionHasNoErrors();

            $detail = Laporan::latest('id')->first()->detail()->sole();
            $this->assertSame($tersimpan, $detail->jumlah_dibutuhkan, "Ditulis {$ditulis}");
            $this->assertSame($tersimpan, $detail->stok_dilaporkan, "Ditulis {$ditulis}");
        }
    }

    #[Test]
    public function laporan_bisa_langsung_diajukan_dengan_lampiran_privat(): void
    {
        $this->actingAs($this->kepalaWilayah())
            ->post(route('panel.wilayah.laporan.store'), $this->isian([
                'aksi' => 'ajukan',
                'lampiran' => [UploadedFile::fake()->create('surat.pdf', 100, 'application/pdf')],
            ]))
            ->assertSessionHasNoErrors();

        $laporan = Laporan::sole();
        $this->assertSame(Laporan::STATUS_DIAJUKAN, $laporan->status);
        $this->assertNotNull($laporan->diajukan_pada);
        Storage::disk(LampiranLaporan::DISK)->assertExists($laporan->lampiran()->sole()->path_file);
    }

    #[Test]
    public function draf_diajukan_sekali_lalu_terkunci(): void
    {
        $kepala = $this->kepalaWilayah();
        $laporan = $this->buatLaporan($kepala);

        $this->actingAs($kepala)->post(route('panel.wilayah.laporan.ajukan', $laporan))->assertSessionHasNoErrors();
        $this->assertSame(Laporan::STATUS_DIAJUKAN, $laporan->fresh()->status);

        $this->post(route('panel.wilayah.laporan.ajukan', $laporan))->assertSessionHasErrors('laporan');
        $this->get(route('panel.wilayah.laporan.edit', $laporan))->assertRedirect(route('panel.wilayah.laporan.show', $laporan));
    }

    #[Test]
    public function draf_tanpa_item_tidak_bisa_diajukan(): void
    {
        $kepala = $this->kepalaWilayah();
        $laporan = $this->buatLaporan($kepala);
        $laporan->detail()->delete();

        $this->actingAs($kepala)->post(route('panel.wilayah.laporan.ajukan', $laporan))->assertSessionHasErrors('laporan');
        $this->assertSame(Laporan::STATUS_DRAF, $laporan->fresh()->status);
    }

    #[Test]
    public function isian_tidak_sah_ditolak_tanpa_menyimpan_apa_pun(): void
    {
        $this->actingAs($this->kepalaWilayah());
        $url = route('panel.wilayah.laporan.store');

        $this->post($url, $this->isian(['detail' => []]))->assertSessionHasErrors('detail');
        $this->post($url, $this->isian(['detail' => [
            ['komoditas_id' => $this->komoditas()->id, 'jumlah_dibutuhkan' => '0'],
        ]]))->assertSessionHasErrors('detail.0.jumlah_dibutuhkan');
        $this->post($url, $this->isian(['lampiran' => [UploadedFile::fake()->create('a.exe', 10)]]))
            ->assertSessionHasErrors('lampiran.0');

        $this->assertDatabaseCount('laporan', 0);
        $this->assertSame([], Storage::disk(LampiranLaporan::DISK)->allFiles());
    }

    #[Test]
    public function hanya_kepala_wilayah_pemilik_wilayah_yang_bisa_membuat_dan_mengajukan(): void
    {
        $laporan = $this->buatLaporan($this->kepalaWilayah('32.04.12'));

        $this->actingAs($this->kepalaWilayah('32.73.01'))
            ->post(route('panel.wilayah.laporan.ajukan', $laporan))->assertForbidden();
        $this->actingAs(User::factory()->pengelola()->make(['id' => 999, 'instansi_id' => 1]))
            ->get(route('panel.wilayah.laporan.create'))->assertForbidden();

        $this->assertSame(Laporan::STATUS_DRAF, $laporan->fresh()->status);
    }

    #[Test]
    public function lampiran_100_mb_diterima_dan_lebih_dari_itu_ditolak(): void
    {
        $kirim = fn (int $kb) => $this->post(route('panel.wilayah.laporan.store'), $this->isian([
            'lampiran' => [UploadedFile::fake()->create('surat.pdf', $kb, 'application/pdf')],
        ]));

        $this->actingAs($this->kepalaWilayah('32.04.12'));
        $kirim(102401)->assertSessionHasErrors(['lampiran.0' => 'Ukuran setiap lampiran maksimal 100 MB.']);
        $kirim(102400)->assertSessionHasNoErrors();
    }

    #[Test]
    public function baris_komoditas_tidak_bertambah_setiap_kali_validasi_gagal(): void
    {
        $this->actingAs($this->kepalaWilayah('32.04.12'));
        $formulir = route('panel.wilayah.laporan.create');
        $detail = array_fill(0, 3, ['komoditas_id' => '', 'jumlah_dibutuhkan' => '', 'stok_dilaporkan' => '']);
        $detail[0] = ['komoditas_id' => $this->komoditas()->id, 'jumlah_dibutuhkan' => 'seribu', 'stok_dilaporkan' => ''];

        foreach (range(1, 2) as $percobaan) {
            $isi = $this->from($formulir)->followingRedirects()
                ->post(route('panel.wilayah.laporan.store'), $this->isian(['detail' => $detail]))
                ->assertOk()->assertSee('value="seribu"', false)->getContent();

            $this->assertSame(3, substr_count($isi, '[komoditas_id]"'), "Percobaan ke-{$percobaan}");
        }
    }
}
