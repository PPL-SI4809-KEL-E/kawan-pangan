<?php

namespace Tests\Feature\Pengiriman;

use App\Models\Gudang;
use App\Models\Laporan;
use App\Models\MutasiStok;
use App\Models\Pengiriman;
use App\Models\Stok;
use App\Models\User;
use Database\Seeders\DataSimulasiSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class DrafPenerimaanTest extends TestCase
{
    use RefreshDatabase;

    private Pengiriman $kiriman;

    private string $url;

    private int $item;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seed(DataSimulasiSeeder::class);
        $this->kiriman = Pengiriman::firstOrFail();
        $this->kiriman->update(['status' => Pengiriman::STATUS_TIBA]);
        $this->item = $this->kiriman->detail()->sole()->id;
        $this->url = route('panel.wilayah.penerimaan.edit', $this->kiriman);
        $this->actingAs(User::factory()->kepalaWilayah($this->kiriman->kode_wilayah_tujuan)->create());
        Storage::fake('local');
    }

    public function test_draf_mempertahankan_stok_status_dan_foto_saat_diedit(): void
    {
        $stok = DB::table('stok')->orderBy('id')->pluck('jumlah_fisik_layak', 'id')->all();
        $this->get(route('panel.wilayah.penerimaan.index'))->assertOk()->assertSee($this->kiriman->no_resi);
        $data = ['item' => [$this->item => ['jumlah' => '0.125', 'alasan' => 'Lainnya']]];
        $this->from($this->url)->put($this->url, $data + ['foto' => [UploadedFile::fake()->image('bukti.jpg')]])
            ->assertRedirect($this->url)->assertSessionHasNoErrors();
        $foto = $this->kiriman->fresh()->draf_penerimaan['foto'][0];
        Storage::disk('local')->assertExists($foto);
        $this->put($this->url, $data + ['catatan' => 'Diperiksa'])->assertSessionHasNoErrors();
        $this->get($this->url)->assertOk()->assertSee('0,125')->assertSee('Diperiksa')->assertSee('1 foto tersimpan');
        $this->assertSame([$foto], $this->kiriman->fresh()->draf_penerimaan['foto']);
        $this->assertSame(Pengiriman::STATUS_TIBA, $this->kiriman->fresh()->status);
        $this->assertSame($stok, DB::table('stok')->orderBy('id')->pluck('jumlah_fisik_layak', 'id')->all());
        $this->assertDatabaseCount('penerimaan', 0);
    }

    public function test_jumlah_dikirim_tampil_dengan_format_angka_indonesia(): void
    {
        foreach (['600' => 'Dikirim 600 kg', '1250.5' => 'Dikirim 1.250,5 kg'] as $jumlah => $teks) {
            $this->kiriman->detail()->update(['jumlah_dikirim' => $jumlah]);
            $this->get($this->url)->assertOk()->assertSee($teks);
        }
    }

    public function test_validasi_item_alasan_jumlah_dan_bukti(): void
    {
        $id = $this->item;
        $this->put($this->url, ['item' => [$id => ['jumlah' => '0']]])->assertSessionHasErrors("item.$id.alasan");
        foreach (['-1', '1.2345', '100000000000'] as $invalid) {
            $this->put($this->url, ['item' => [$id => ['jumlah' => $invalid]]])->assertSessionHasErrors("item.$id.jumlah");
        }
        $this->put($this->url, ['item' => [99999 => ['jumlah' => '0']]])->assertSessionHasErrors('item');
        $data = ['item' => [$id => ['jumlah' => null]]];
        $this->put($this->url, $data + ['foto' => [UploadedFile::fake()->create('a.pdf')]])->assertSessionHasErrors('foto.0');
        $this->put($this->url, $data + ['foto' => [UploadedFile::fake()->image('a.png')->size(102401)]])->assertSessionHasErrors('foto.0');
        $this->put($this->url, $data + ['foto' => array_fill(0, 4, UploadedFile::fake()->image('a.jpg'))])->assertSessionHasErrors('foto');
        $this->assertNull($this->kiriman->fresh()->draf_penerimaan);
    }

    public function test_hanya_tiba_dan_wilayah_tujuan_boleh_mengisi(): void
    {
        $this->kiriman->update(['status' => Pengiriman::STATUS_DISETUJUI]);
        $this->get($this->url)->assertStatus(409);
        $this->put($this->url)->assertStatus(409);
        $this->kiriman->update(['status' => Pengiriman::STATUS_TIBA]);
        $this->actingAs(User::factory()->kepalaWilayah('99')->create());
        $this->get(route('panel.wilayah.penerimaan.index'))->assertDontSee($this->kiriman->no_resi);
        $this->get($this->url)->assertForbidden();
        $this->put($this->url)->assertForbidden();
        $this->put($this->url, ['final' => '1'])->assertForbidden();
    }

    public function test_konfirmasi_memakai_foto_draf_dan_mencatat_stok_sekali(): void
    {
        $laporan = Laporan::create([
            'kode_laporan' => 'LAP-UJI-PENERIMAAN',
            'pelapor_id' => auth()->id(),
            'kode_wilayah' => $this->kiriman->kode_wilayah_tujuan,
            'jenis' => 'KEKURANGAN_STOK',
            'deskripsi' => 'Uji konfirmasi penerimaan.',
            'urgensi' => 'SEDANG',
            'status' => Laporan::STATUS_DIVERIFIKASI,
            'dibuat_pada' => now(),
        ]);
        $this->kiriman->update(['laporan_id' => $laporan->id]);
        $gudang = $this->buatGudangTujuan();
        $detail = $this->kiriman->detail()->sole();
        $isian = [
            'item' => [$this->item => ['jumlah' => '5,125', 'alasan' => 'Kurang dari surat jalan']],
            'gudang_tujuan_id' => $gudang->id,
        ];
        $this->put($this->url, $isian + ['foto' => [
            UploadedFile::fake()->image('satu.jpg'),
            UploadedFile::fake()->image('dua.png'),
            UploadedFile::fake()->image('tiga.jpg'),
        ]])->assertSessionHasNoErrors();
        $foto = $this->kiriman->fresh()->draf_penerimaan['foto'];
        $payload = $isian + ['final' => '1'];
        $tujuan = route('panel.wilayah.penerimaan.index');
        $this->put($this->url, $payload)->assertRedirect($tujuan)->assertSessionHasNoErrors();
        $this->put($this->url, $payload)->assertRedirect($tujuan)->assertSessionHasNoErrors();

        $this->assertDatabaseCount('penerimaan', 1);
        $penerimaan = DB::table('penerimaan')->sole();
        $this->assertSame($foto[0], $penerimaan->bukti_foto);
        $this->assertSame(array_slice($foto, 1), json_decode($penerimaan->bukti_foto_lainnya, true));
        Storage::disk('local')->assertExists($foto);
        $this->assertDatabaseHas('detail_penerimaan', [
            'penerimaan_id' => $penerimaan->id,
            'komoditas_id' => $detail->komoditas_id,
            'jumlah_dikirim' => $detail->jumlah_dikirim,
            'jumlah_diterima' => '5.125',
            'alasan_selisih' => 'Kurang dari surat jalan',
        ]);
        $saldo = Stok::where('gudang_id', $gudang->id)->where('komoditas_id', $detail->komoditas_id)->sole();
        $this->assertSame('5.125', $saldo->jumlah_fisik_layak);
        $this->assertSame(1, MutasiStok::where('stok_id', $saldo->id)->where('pengiriman_id', $this->kiriman->id)->count());
        $this->assertSame(Pengiriman::STATUS_SELESAI, $this->kiriman->fresh()->status);
        $this->assertNull($this->kiriman->fresh()->draf_penerimaan);
        $this->assertSame(Laporan::STATUS_SELESAI, $laporan->fresh()->status);
    }

    public function test_konfirmasi_memerlukan_jumlah_foto_dan_gudang_yang_sah(): void
    {
        $id = $this->item;
        $gudang = $this->buatGudangTujuan();
        $payload = ['final' => '1', 'gudang_tujuan_id' => $gudang->id];
        $this->put($this->url, $payload + ['item' => [$id => []]])->assertSessionHasErrors("item.$id.jumlah");
        $isian = ['item' => [$id => ['jumlah' => '1', 'alasan' => 'Lainnya']]];
        $this->put($this->url, $payload + $isian)->assertSessionHasErrors('foto');
        $gudang->update(['aktif' => false]);
        $this->put($this->url, $payload + $isian + ['foto' => [UploadedFile::fake()->image('bukti.png')]])
            ->assertSessionHasErrors('gudang_tujuan_id');
        $gudang->update(['aktif' => true, 'kode_wilayah' => '32.73.01']);
        $this->put($this->url, $payload + $isian + ['foto' => [UploadedFile::fake()->image('bukti.png')]])
            ->assertSessionHasErrors('gudang_tujuan_id');
        $this->assertDatabaseCount('penerimaan', 0);
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_konfirmasi_jumlah_nol_mencatat_selisih_tanpa_mutasi_masuk(): void
    {
        $this->put($this->url, [
            'final' => '1',
            'item' => [$this->item => ['jumlah' => '0', 'alasan' => 'Lainnya']],
            'foto' => [UploadedFile::fake()->image('bukti.png')],
        ])->assertSessionHasNoErrors();

        $this->assertDatabaseHas('detail_penerimaan', ['jumlah_diterima' => 0, 'alasan_selisih' => 'Lainnya']);
        $this->assertDatabaseMissing('mutasi_stok', ['pengiriman_id' => $this->kiriman->id, 'jenis' => MutasiStok::JENIS_PENERIMAAN]);
    }

    public function test_penerimaan_kurang_membuat_laporan_diterima_sebagian_lalu_selesai_setelah_susulan(): void
    {
        $detail = $this->kiriman->detail()->sole();
        $laporan = Laporan::create([
            'kode_laporan' => 'LAP-SEBAGIAN', 'pelapor_id' => auth()->id(), 'kode_wilayah' => $this->kiriman->kode_wilayah_tujuan,
            'jenis' => 'KEKURANGAN_STOK', 'urgensi' => 'SEDANG', 'status' => Laporan::STATUS_DIVERIFIKASI, 'dibuat_pada' => now(),
        ]);
        $laporan->detail()->create(['komoditas_id' => $detail->komoditas_id, 'jumlah_dibutuhkan' => '10']);
        $this->kiriman->update(['laporan_id' => $laporan->id]);
        $susulan = $this->kiriman->replicate(['draf_penerimaan'])->fill(['no_resi' => 'RESI-SUSULAN']);
        $susulan->save();
        $itemSusulan = $susulan->detail()->create(['komoditas_id' => $detail->komoditas_id, 'jumlah_dikirim' => '4']);
        $gudang = $this->buatGudangTujuan();
        $terima = fn (Pengiriman $kiriman, int $item, string $jumlah) => $this->put(route('panel.wilayah.penerimaan.simpan', $kiriman), [
            'final' => '1',
            'item' => [$item => ['jumlah' => $jumlah, 'alasan' => 'Lainnya']],
            'gudang_tujuan_id' => $gudang->id,
            'foto' => [UploadedFile::fake()->image('bukti.png')],
        ])->assertSessionHasNoErrors();

        $terima($this->kiriman, $this->item, '6');
        $this->assertSame(Laporan::STATUS_DITERIMA_SEBAGIAN, $laporan->fresh()->status);

        $terima($susulan, $itemSusulan->id, '4');
        $this->assertSame(Laporan::STATUS_SELESAI, $laporan->fresh()->status);
    }

    public function test_tujuan_desa_bisa_diterima_gudang_kecamatan_tetapi_bukan_gudang_asal(): void
    {
        $gudang = $this->buatGudangTujuan();
        $gudang->update(['kode_wilayah' => '32.04.12']);
        $isian = ['final' => '1', 'item' => [$this->item => ['jumlah' => '1', 'alasan' => 'Lainnya']]];
        $foto = fn () => ['foto' => [UploadedFile::fake()->image('bukti.png')]];

        $this->get($this->url)->assertSee('Gudang penerima uji')->assertDontSee('>'.$this->kiriman->gudangAsal->nama.'</option>', false);
        $this->put($this->url, $isian + $foto() + ['gudang_tujuan_id' => $this->kiriman->gudang_asal_id])->assertSessionHasErrors('gudang_tujuan_id');
        $this->put($this->url, $isian + $foto() + ['gudang_tujuan_id' => $gudang->id])->assertSessionHasNoErrors();
        $this->assertSame('1.000', Stok::where('gudang_id', $gudang->id)->sole()->jumlah_fisik_layak);
    }

    public function test_tanpa_gudang_penerima_konfirmasi_tetap_tercatat_tanpa_mutasi_masuk(): void
    {
        $this->put($this->url, [
            'final' => '1',
            'item' => [$this->item => ['jumlah' => '1', 'alasan' => 'Lainnya']],
            'foto' => [UploadedFile::fake()->image('bukti.png')],
        ])->assertSessionHasNoErrors();

        $this->assertSame(Pengiriman::STATUS_SELESAI, $this->kiriman->fresh()->status);
        $this->assertDatabaseMissing('mutasi_stok', ['pengiriman_id' => $this->kiriman->id, 'jenis' => MutasiStok::JENIS_PENERIMAAN]);
    }

    private function buatGudangTujuan(): Gudang
    {
        return Gudang::create([
            'nama' => 'Gudang penerima uji',
            'kode_wilayah' => $this->kiriman->kode_wilayah_tujuan,
            'instansi_id' => $this->kiriman->gudangAsal->instansi_id,
            'alamat' => 'Jalan Uji No. 1',
            'latitude' => -7,
            'longitude' => 107,
            'aktif' => true,
        ]);
    }
}
