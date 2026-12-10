<?php

namespace Tests\Feature\Pengiriman;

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
    }
}
