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
 * PBI-18 (PSKE-94) · Buat draf, unggah lampiran privat, dan ajukan laporan kebutuhan.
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
    private function dataBuat(array $timpa = []): array
    {
        return array_merge([
            'jenis' => 'KEKURANGAN_STOK',
            'urgensi' => 'TINGGI',
            'deskripsi' => 'Beras medium menipis di gudang desa.',
            'detail' => [
                ['komoditas_id' => $this->komoditas()->id, 'jumlah_dibutuhkan' => '150,5', 'stok_dilaporkan' => '20'],
                ['komoditas_id' => '', 'jumlah_dibutuhkan' => '', 'stok_dilaporkan' => ''],
            ],
            'aksi' => 'draf',
        ], $timpa);
    }

    // ── Akses & Form Layar M-09 ──────────────────────────────────

    #[Test]
    public function tamu_dan_role_lain_tidak_bisa_membuka_form_buat_laporan(): void
    {
        $this->get(route('panel.wilayah.laporan.create'))
            ->assertRedirect(route('login'));

        $badanResmi = User::factory()->badanResmi()->create();
        $this->actingAs($badanResmi)
            ->get(route('panel.wilayah.laporan.create'))
            ->assertForbidden();

        $tanpaWilayah = User::factory()->kepalaWilayah()->create(['kode_wilayah' => null]);
        $this->actingAs($tanpaWilayah)
            ->get(route('panel.wilayah.laporan.create'))
            ->assertForbidden();
    }

    #[Test]
    public function kepala_wilayah_dapat_membuka_form_buat_laporan_m09(): void
    {
        $saya = $this->kepalaWilayah('32.04.12');

        $this->actingAs($saya)
            ->get(route('panel.wilayah.laporan.create'))
            ->assertOk()
            ->assertSee('Buat laporan kebutuhan')
            ->assertSee('Dayeuhkolot')
            ->assertSee('Simpan sebagai draf')
            ->assertSee('Simpan &amp; ajukan laporan', false);
    }

    // ── PSKE-115 · Simpan draf ───────────────────────────────────

    #[Test]
    public function simpan_draf_berhasil_dan_wilayah_diambil_dari_akun(): void
    {
        $saya = $this->kepalaWilayah('32.04.12');

        // Kirim kode_wilayah palsu di payload: harus tetap memakai kode_wilayah akun.
        $payload = $this->dataBuat(['kode_wilayah' => '32.73.01']);

        $respon = $this->actingAs($saya)
            ->post(route('panel.wilayah.laporan.store'), $payload);

        $laporan = Laporan::firstOrFail();

        $respon->assertRedirect(route('panel.wilayah.laporan.show', $laporan))
            ->assertSessionHas('sukses');

        $this->assertSame($saya->id, $laporan->pelapor_id);
        $this->assertSame('32.04.12', $laporan->kode_wilayah);
        $this->assertSame(Laporan::STATUS_DRAF, $laporan->status);
        $this->assertNotEmpty($laporan->kode_laporan);
        $this->assertNotNull($laporan->dibuat_pada);
        $this->assertNull($laporan->diajukan_pada);
        $this->assertDatabaseHas('detail_laporan', [
            'laporan_id' => $laporan->id,
            'komoditas_id' => $this->komoditas()->id,
            'jumlah_dibutuhkan' => 150.5,
        ]);

        // Draf masih bisa diubah.
        $this->actingAs($saya)
            ->get(route('panel.wilayah.laporan.edit', $laporan))
            ->assertOk();
    }

    #[Test]
    public function laporan_tanpa_komoditas_atau_jumlah_nol_ditolak(): void
    {
        $saya = $this->kepalaWilayah();

        $this->actingAs($saya)
            ->post(route('panel.wilayah.laporan.store'), $this->dataBuat([
                'detail' => [
                    ['komoditas_id' => '', 'jumlah_dibutuhkan' => '', 'stok_dilaporkan' => ''],
                ],
            ]))
            ->assertSessionHasErrors('detail');

        $this->actingAs($saya)
            ->post(route('panel.wilayah.laporan.store'), $this->dataBuat([
                'detail' => [
                    ['komoditas_id' => $this->komoditas()->id, 'jumlah_dibutuhkan' => '0', 'stok_dilaporkan' => ''],
                ],
            ]))
            ->assertSessionHasErrors('detail.0.jumlah_dibutuhkan');

        $this->assertDatabaseCount('laporan', 0);
    }

    // ── PSKE-116 · Lampiran opsional privat ──────────────────────

    #[Test]
    public function unggah_lampiran_pdf_dan_jpg_tersimpan_di_disk_privat(): void
    {
        $saya = $this->kepalaWilayah();

        $pdf = UploadedFile::fake()->create('surat-permohonan.pdf', 200, 'application/pdf');
        $jpg = UploadedFile::fake()->create('foto-gudang.jpg', 150, 'image/jpeg');

        $this->actingAs($saya)
            ->post(route('panel.wilayah.laporan.store'), $this->dataBuat([
                'lampiran' => [$pdf, $jpg],
            ]))
            ->assertRedirect();

        $laporan = Laporan::firstOrFail();
        $lampiran = $laporan->lampiran()->orderBy('id')->get();

        $this->assertCount(2, $lampiran);
        foreach ($lampiran as $berkas) {
            Storage::disk(LampiranLaporan::DISK)->assertExists($berkas->path_file);
            $this->assertNotNull($berkas->diunggah_pada);
        }
    }

    #[Test]
    public function lampiran_selain_pdf_atau_jpg_ditolak(): void
    {
        $saya = $this->kepalaWilayah();
        $txt = UploadedFile::fake()->create('catatan.txt', 10, 'text/plain');

        $this->actingAs($saya)
            ->post(route('panel.wilayah.laporan.store'), $this->dataBuat([
                'lampiran' => [$txt],
            ]))
            ->assertSessionHasErrors('lampiran.0');

        $this->assertDatabaseCount('laporan', 0);
    }

    // ── PSKE-117 · Ajukan & kunci laporan ────────────────────────

    #[Test]
    public function ajukan_langsung_saat_buat_mengubah_status_ke_diajukan_dan_mengunci_laporan(): void
    {
        $saya = $this->kepalaWilayah();

        $this->actingAs($saya)
            ->post(route('panel.wilayah.laporan.store'), $this->dataBuat(['aksi' => 'ajukan']))
            ->assertRedirect();

        $laporan = Laporan::firstOrFail();
        $this->assertSame(Laporan::STATUS_DIAJUKAN, $laporan->status);
        $this->assertNotNull($laporan->diajukan_pada);

        // Terkunci: tidak boleh diubah atau dihapus lagi.
        $this->assertFalse($saya->can('update', $laporan));
        $this->assertFalse($saya->can('delete', $laporan));
        $this->assertFalse($saya->can('ajukan', $laporan));
    }

    #[Test]
    public function ajukan_dari_draf_mengisi_diajukan_pada_dan_menolak_pengajuan_ulang(): void
    {
        $saya = $this->kepalaWilayah();
        $laporan = $this->buatLaporan($saya);

        $this->actingAs($saya)
            ->post(route('panel.wilayah.laporan.ajukan', $laporan))
            ->assertRedirect(route('panel.wilayah.laporan.show', $laporan))
            ->assertSessionHas('sukses');

        $laporan->refresh();
        $this->assertSame(Laporan::STATUS_DIAJUKAN, $laporan->status);
        $this->assertNotNull($laporan->diajukan_pada);

        // Percobaan ajukan ulang ditolak dengan pesan status.
        $this->actingAs($saya)
            ->post(route('panel.wilayah.laporan.ajukan', $laporan))
            ->assertRedirect(route('panel.wilayah.laporan.show', $laporan))
            ->assertSessionHasErrors('laporan');
    }

    #[Test]
    public function kepala_wilayah_lain_dan_badan_resmi_tidak_boleh_mengajukan_laporan(): void
    {
        $pelapor = $this->kepalaWilayah('32.04.12');
        $laporan = $this->buatLaporan($pelapor);

        $wilayahLain = $this->kepalaWilayah('32.73.01');
        $this->actingAs($wilayahLain)
            ->post(route('panel.wilayah.laporan.ajukan', $laporan))
            ->assertForbidden();

        $badanResmi = User::factory()->badanResmi()->create();
        $this->actingAs($badanResmi)
            ->post(route('panel.wilayah.laporan.ajukan', $laporan))
            ->assertForbidden();

        $this->assertSame(Laporan::STATUS_DRAF, $laporan->fresh()->status);
    }
}
