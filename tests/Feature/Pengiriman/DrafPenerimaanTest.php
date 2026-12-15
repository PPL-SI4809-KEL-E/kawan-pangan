<?php

namespace Tests\Feature\Pengiriman;

use App\Models\Gudang;
use App\Models\MutasiStok;
use App\Models\Pengiriman;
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
        $this->get($this->url)->assertOk()->assertSee('0.125')->assertSee('Diperiksa')->assertSee('1 foto tersimpan');
        $this->assertSame([$foto], $this->kiriman->fresh()->draf_penerimaan['foto']);
        $this->assertSame(Pengiriman::STATUS_TIBA, $this->kiriman->fresh()->status);
        $this->assertSame($stok, DB::table('stok')->orderBy('id')->pluck('jumlah_fisik_layak', 'id')->all());
        $this->assertDatabaseCount('penerimaan', 0);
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
        $this->put($this->url, $data + ['foto' => [UploadedFile::fake()->image('a.png')->size(5121)]])->assertSessionHasErrors('foto.0');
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
        $gudang->update(['aktif' => true, 'kode_wilayah' => $this->kiriman->gudangAsal->kode_wilayah]);
        $this->assertNotSame($this->kiriman->kode_wilayah_tujuan, $gudang->kode_wilayah);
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
