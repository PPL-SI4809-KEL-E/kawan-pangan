<?php

namespace Tests\Feature\Panel;

use App\Enums\StatusAkun;
use App\Models\Gudang;
use App\Models\Instansi;
use App\Models\User;
use App\Models\Wilayah;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * PSKE-147 · Halaman yang dipakai saat UAT dan demo tidak boleh menampilkan
 * kode tiket internal (PSKE-xx, PBI-xx, Layar M-xx) ke pengguna.
 */
class LabelInternalTest extends TestCase
{
    use RefreshDatabase;

    private const POLA_KODE_INTERNAL = '/\b(PSKE-\d+|PBI-\d+|Layar M-\d+)\b/';

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    public function test_rincian_akun_tidak_menampilkan_kode_tiket(): void
    {
        $superadmin = User::factory()->superadmin()->create();
        $menunggu = User::factory()->kepalaWilayah()->create(['status' => StatusAkun::Menunggu->value]);
        $aktif = User::factory()->kepalaWilayah()->create();

        // Akun menunggu menampilkan kartu aktivasi dan penolakan, akun aktif menampilkan kartu nonaktifkan.
        foreach ([[$menunggu, 'Tolak Pendaftaran'], [$aktif, 'Nonaktifkan Akun']] as [$akun, $judulKartu]) {
            $html = $this->actingAs($superadmin)
                ->get(route('admin.akun.show', $akun))
                ->assertOk()
                ->assertSee($judulKartu)
                ->getContent();

            $this->assertDoesNotMatchRegularExpression(self::POLA_KODE_INTERNAL, $this->teksTerlihat($html));
        }
    }

    public function test_atur_cakupan_gudang_tidak_menampilkan_kode_tiket(): void
    {
        Wilayah::create(['kode' => '32', 'nama' => 'Jawa Barat']);
        Wilayah::create(['kode' => '32.04', 'nama' => 'Kabupaten Bandung', 'kode_induk' => '32']);
        Wilayah::create(['kode' => '32.04.01', 'nama' => 'Soreang', 'kode_induk' => '32.04']);

        $instansi = Instansi::create([
            'nama' => 'Dinas Ketahanan Pangan',
            'alamat' => 'Jl. Raya Soreang No. 1',
            'latitude' => -7.0305,
            'longitude' => 107.5180,
            'aktif' => true,
        ]);

        $gudang = Gudang::create([
            'nama' => 'Gudang Logistik Soreang',
            'instansi_id' => $instansi->id,
            'kode_wilayah' => '32.04.01',
            'alamat' => 'Kawasan Pergudangan Soreang',
            'latitude' => -7.0310,
            'longitude' => 107.5190,
            'aktif' => true,
        ]);

        $html = $this->actingAs(User::factory()->superadmin()->create())
            ->get(route('admin.gudang.cakupan.index', $gudang))
            ->assertOk()
            ->assertSee('Atur Cakupan Wilayah Gudang')
            ->getContent();

        $this->assertDoesNotMatchRegularExpression(self::POLA_KODE_INTERNAL, $this->teksTerlihat($html));
    }

    /** Buang komentar HTML, script, dan style supaya yang dicek hanya teks yang tampil. */
    private function teksTerlihat(string $html): string
    {
        $html = preg_replace('/<!--.*?-->|<script\b.*?<\/script>|<style\b.*?<\/style>/is', '', $html);

        return strip_tags($html);
    }
}
