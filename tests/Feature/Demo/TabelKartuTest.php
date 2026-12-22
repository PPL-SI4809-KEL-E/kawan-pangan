<?php

namespace Tests\Feature\Demo;

use App\Console\Commands\IsiDataDemo;
use App\Enums\Role;
use App\Enums\StatusAkun;
use App\Models\Gudang;
use App\Models\User;
use DOMDocument;
use DOMXPath;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * PSKE-147 · Temuan T-10: di HP setiap baris tabel jadi kartu, jadi setiap sel wajib punya label kolom.
 */
class TabelKartuTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function setiap_sel_tabel_master_dan_akun_punya_label_kolom(): void
    {
        $this->withoutVite();
        $this->artisan('kawan:data-demo', ['--password' => 'DemoPangan2026'])->assertSuccessful();

        $admin = User::factory()->create(['role' => Role::Superadmin, 'status' => StatusAkun::Aktif]);
        $pengelola = User::query()->where('email', IsiDataDemo::AKUN_DEMO['pengelola']['email'])->firstOrFail();
        $gudang = Gudang::query()->whereHas('cakupan')->firstOrFail();

        foreach ([
            [$admin, route('admin.akun.index', ['status' => 'SEMUA'])],
            [$admin, route('admin.gudang.index')],
            [$admin, route('admin.instansi.index')],
            [$admin, route('admin.komoditas.index')],
            [$admin, route('admin.wilayah.index')],
            [$admin, route('admin.gudang.cakupan.index', $gudang)],
            [$pengelola, route('panel.instansi')],
        ] as [$akun, $alamat]) {
            $html = $this->actingAs($akun)->get($alamat)->assertOk()->getContent();

            $dokumen = new DOMDocument;
            @$dokumen->loadHTML('<?xml encoding="utf-8"?>'.$html);
            $xpath = new DOMXPath($dokumen);
            $kelasKartu = 'contains(concat(" ", @class, " "), " table-kartu ")';

            $this->assertGreaterThan(0, $xpath->query("//table[$kelasKartu]/tbody/tr/td[@data-label]")->length, $alamat);
            $this->assertSame(0, $xpath->query("//table[$kelasKartu]/tbody/tr/td[not(@data-label) and not(@colspan)]")->length, $alamat);
            $this->assertSame(0, $xpath->query('//table[@class="table"]')->length, $alamat);
        }
    }
}
