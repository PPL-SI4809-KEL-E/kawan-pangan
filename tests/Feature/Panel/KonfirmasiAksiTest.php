<?php

namespace Tests\Feature\Panel;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * PSKE-175 · Aksi penting wajib meminta konfirmasi, serta pesan hasil saat masuk dan keluar.
 */
class KonfirmasiAksiTest extends TestCase
{
    use RefreshDatabase;

    /** @return array<string, array{string, string}> */
    public static function aksiPenting(): array
    {
        return [
            'keluar dari panel' => ['layouts/partials/sidebar', "route('logout')"],
            'keluar dari beranda' => ['welcome', "route('logout')"],
            'aktifkan akun' => ['admin/akun/show', "route('admin.akun.aktivasi'"],
            'tolak akun' => ['admin/akun/show', "route('admin.akun.tolak'"],
            'nonaktifkan akun' => ['admin/akun/show', "route('admin.akun.nonaktifkan'"],
            'aktifkan lagi akun' => ['admin/akun/show', "route('admin.akun.aktifkan-lagi'"],
            'ubah ambang status' => ['admin/ambang-status/edit', "route('admin.ambang-status.update')"],
            'impor wilayah' => ['admin/wilayah/index', "route('admin.wilayah.impor')"],
            'status gudang' => ['admin/gudang/index', "route('admin.gudang.status'"],
            'ajukan laporan' => ['panel/laporan/show', "route('panel.wilayah.laporan.ajukan'"],
            'verifikasi laporan' => ['panel/verifikasi-laporan/show', "route('panel.instansi.laporan.verifikasi'"],
            'tolak laporan' => ['panel/verifikasi-laporan/show', "route('panel.instansi.laporan.tolak'"],
            'tutup laporan' => ['panel/verifikasi-laporan/show', "route('panel.instansi.laporan.tutup'"],
            'setujui pengiriman' => ['panel/pengiriman/show', "'.setujui'"],
            'berangkatkan pengiriman' => ['panel/pengiriman/show', "route('panel.instansi.pengiriman.berangkat'"],
            'batalkan pengiriman' => ['panel/pengiriman/show', "'.batalkan'"],
            'simpan checkpoint' => ['panel/pengiriman/show', "route('panel.instansi.pengiriman.checkpoint.store'"],
            'catat mutasi' => ['panel/stok/mutasi', "route('panel.instansi.stok.mutasi.store')"],
        ];
    }

    #[DataProvider('aksiPenting')]
    public function test_form_aksi_penting_meminta_konfirmasi(string $view, string $rute): void
    {
        $form = collect(explode("\n", File::get(resource_path("views/{$view}.blade.php"))))
            ->first(fn (string $baris) => str_contains($baris, '<form') && str_contains($baris, $rute));

        $this->assertNotNull($form, "Form {$rute} tidak ditemukan.");
        $this->assertStringContainsString('data-confirm="', $form);
    }

    /** Form dengan beberapa tombol memasang konfirmasi di tombolnya, bukan di draf. */
    public function test_tombol_final_meminta_konfirmasi_dan_draf_tidak(): void
    {
        $laporan = File::get(resource_path('views/panel/laporan/create.blade.php'));
        $this->assertMatchesRegularExpression('/value="ajukan" data-confirm="/', $laporan);
        $this->assertDoesNotMatchRegularExpression('/value="draf"[^>]*data-confirm/', $laporan);

        $penerimaan = File::get(resource_path('views/panel/penerimaan/edit.blade.php'));
        $this->assertMatchesRegularExpression('/name="final" value="1" data-confirm="/', $penerimaan);
        $this->assertSame(1, substr_count($penerimaan, 'data-confirm="'));

        $cakupan = File::get(resource_path('views/gudang/cakupan.blade.php'));
        foreach (['Lepas status', 'Jadikan gudang utama di', 'Layani'] as $pertanyaan) {
            $this->assertStringContainsString('data-confirm="'.$pertanyaan, $cakupan);
        }
    }

    /** Menjaga halaman baru: setiap form hapus wajib memakai pop-up yang sama. */
    public function test_semua_form_hapus_memakai_pop_up_yang_sama(): void
    {
        $jumlah = 0;

        foreach (File::allFiles(resource_path('views')) as $berkas) {
            $isi = $berkas->getContents();
            $this->assertStringNotContainsString('return confirm(', $isi, $berkas->getRelativePathname());

            foreach (array_slice(explode('<form', $isi), 1) as $form) {
                $form = explode('</form>', $form)[0];
                if (str_contains($form, "@method('DELETE')")) {
                    $jumlah++;
                    $this->assertStringContainsString('data-confirm="', $form, $berkas->getRelativePathname());
                }
            }
        }

        $this->assertGreaterThan(0, $jumlah);
    }

    public function test_masuk_dan_keluar_menampilkan_pesan_hasil(): void
    {
        $user = User::factory()->kepalaWilayah()->create(['password' => 'rahasia123']);

        $this->followingRedirects()
            ->post(route('login'), ['email' => $user->email, 'password' => 'rahasia123'])
            ->assertOk()
            ->assertSee("Berhasil masuk sebagai {$user->name}.");

        $this->followingRedirects()
            ->post(route('logout'))
            ->assertOk()
            ->assertSee('Anda telah berhasil keluar.');
        $this->assertGuest();
    }
}
