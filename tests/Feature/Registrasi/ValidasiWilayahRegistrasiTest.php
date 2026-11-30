<?php

namespace Tests\Feature\Registrasi;

use App\Models\Instansi;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * PSKE-101 · kode_wilayah pendaftar Kepala Wilayah wajib ada di master wilayah
 * dan setingkat kecamatan atau desa/kelurahan.
 */
class ValidasiWilayahRegistrasiTest extends TestCase
{
    use DataRegistrasi, RefreshDatabase;

    private const PESAN = 'Wilayah tugas tidak ditemukan. Pilih kecamatan atau desa/kelurahan dari daftar.';

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Storage::fake('local');
    }

    public function test_kode_wilayah_karangan_ditolak(): void
    {
        $this->post('/registrasi', $this->dataValid(['wilayah_kecamatan' => 'NGAWUR', 'wilayah_desa' => '']))
            ->assertSessionHasErrors(['kode_wilayah' => self::PESAN]);

        $this->assertDatabaseCount('users', 0);
    }

    public function test_kode_desa_yang_tidak_ada_di_master_ditolak(): void
    {
        $this->post('/registrasi', $this->dataValid(['wilayah_desa' => '32.04.12.9999']))
            ->assertSessionHasErrors(['kode_wilayah' => self::PESAN]);

        $this->assertDatabaseCount('users', 0);
    }

    public function test_wilayah_di_atas_kecamatan_ditolak(): void
    {
        // Kode kabupaten yang dikirim lewat field kecamatan tetap ditolak karena levelnya 2.
        $this->post('/registrasi', $this->dataValid(['wilayah_kecamatan' => '32.04', 'wilayah_desa' => '']))
            ->assertSessionHasErrors(['kode_wilayah' => self::PESAN]);
        $this->post('/registrasi', $this->dataValid(['wilayah_kecamatan' => '32', 'wilayah_desa' => '']))
            ->assertSessionHasErrors(['kode_wilayah' => self::PESAN]);

        $this->assertDatabaseCount('users', 0);
    }

    public function test_desa_dan_kecamatan_yang_ada_di_master_diterima(): void
    {
        $this->post('/registrasi', $this->dataValid())->assertSessionHasNoErrors();
        $this->assertSame('32.04.12.2001', User::where('email', 'budi@desa.id')->value('kode_wilayah'));

        $this->post('/registrasi', $this->dataValid(['email' => 'camat@kecamatan.id', 'wilayah_desa' => '']))
            ->assertSessionHasNoErrors();
        $this->assertSame('32.04.12', User::where('email', 'camat@kecamatan.id')->value('kode_wilayah'));
    }

    public function test_badan_resmi_tidak_divalidasi_ke_master_wilayah(): void
    {
        $instansi = Instansi::create(['nama' => 'Instansi Contoh', 'alamat' => 'Jalan Contoh', 'latitude' => 0, 'longitude' => 0]);

        $this->post('/registrasi', $this->dataValid([
            'role' => 'BADAN_RESMI',
            'instansi_id' => (string) $instansi->id,
            'wilayah_kecamatan' => 'NGAWUR',
            'wilayah_desa' => '',
        ]))->assertSessionHasNoErrors();

        $this->assertNull(User::where('email', 'budi@desa.id')->value('kode_wilayah'));
    }
}
