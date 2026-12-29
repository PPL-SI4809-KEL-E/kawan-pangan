<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\Artikel;
use App\Models\Instansi;
use App\Models\Kontak;
use App\Models\User;
use App\Models\Wilayah;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class KelolaArtikelDanKontakTest extends TestCase
{
    use RefreshDatabase;

    private Wilayah $wilayah;

    private Instansi $instansiA;

    private Instansi $instansiB;

    private User $superadmin;

    private User $pengelolaA;

    private User $petugasA;

    private User $kepalaWilayah;

    protected function setUp(): void
    {
        parent::setUp();

        $this->wilayah = Wilayah::create([
            'kode' => '32',
            'nama' => 'Jawa Barat',
            'tingkat' => 'provinsi',
        ]);

        $this->instansiA = Instansi::create(['nama' => 'Dinas Pangan A', 'alamat' => 'Jl. Pangan No. 1', 'latitude' => -6.914744, 'longitude' => 107.609810]);
        $this->instansiB = Instansi::create(['nama' => 'Dinas Pangan B', 'alamat' => 'Jl. Pangan No. 2', 'latitude' => -6.917464, 'longitude' => 107.619123]);

        $this->superadmin = User::factory()->create([
            'role' => Role::Superadmin,
            'status' => 'AKTIF',
        ]);

        $this->pengelolaA = User::factory()->create([
            'role' => Role::BadanResmi,
            'status' => 'AKTIF',
            'instansi_id' => $this->instansiA->id,
            'jabatan' => User::JABATAN_PENGELOLA,
        ]);

        $this->petugasA = User::factory()->create([
            'role' => Role::BadanResmi,
            'status' => 'AKTIF',
            'instansi_id' => $this->instansiA->id,
            'jabatan' => User::JABATAN_PETUGAS,
        ]);

        $this->kepalaWilayah = User::factory()->create([
            'role' => Role::KepalaWilayah,
            'status' => 'AKTIF',
            'kode_wilayah' => $this->wilayah->kode,
        ]);
    }

    public function test_pengelola_badan_resmi_dapat_crud_artikel(): void
    {
        $resCreate = $this->actingAs($this->pengelolaA)->post(route('panel.instansi.artikel.store'), [
            'judul' => 'Panduan Stok Pangan',
            'isi' => 'Isi panduan lengkap.',
            'kategori' => 'Edukasi',
            'terbit' => '1',
            'penulis_id' => $this->superadmin->id,
        ]);
        $resCreate->assertRedirect(route('panel.instansi.artikel.index'));

        $artikel = Artikel::firstOrFail();
        $this->assertSame($this->pengelolaA->id, $artikel->penulis_id);
        $this->assertTrue($artikel->terbit);
        $this->assertNotNull($artikel->diterbitkan_pada);

        $this->actingAs($this->pengelolaA)
            ->get(route('panel.instansi.artikel.show', $artikel))
            ->assertOk()
            ->assertSee('Panduan Stok Pangan');

        $this->actingAs($this->pengelolaA)->put(route('panel.instansi.artikel.update', $artikel), [
            'judul' => 'Panduan Stok Pangan Revisi',
            'isi' => 'Isi revisi.',
            'kategori' => 'Distribusi',
        ])->assertRedirect(route('panel.instansi.artikel.index'));

        $artikel->refresh();
        $this->assertSame('Panduan Stok Pangan Revisi', $artikel->judul);
        $this->assertFalse($artikel->terbit);
        $this->assertNull($artikel->diterbitkan_pada);

        $this->actingAs($this->pengelolaA)
            ->delete(route('panel.instansi.artikel.destroy', $artikel))
            ->assertRedirect(route('panel.instansi.artikel.index'));
        $this->assertDatabaseMissing('artikel', ['id' => $artikel->id]);
    }

    public function test_artikel_menolak_isian_tidak_valid_dan_role_lain(): void
    {
        $this->actingAs($this->pengelolaA)->post(route('panel.instansi.artikel.store'), [
            'judul' => '',
            'isi' => '',
            'kategori' => str_repeat('a', 101),
        ])->assertSessionHasErrors(['judul', 'isi', 'kategori']);

        foreach ([$this->superadmin, $this->petugasA, $this->kepalaWilayah] as $userLain) {
            $this->actingAs($userLain)
                ->get(route('panel.instansi.artikel.index'))
                ->assertForbidden();
        }
    }

    public function test_pengelola_dan_superadmin_dapat_crud_kontak_sesuai_cakupan(): void
    {
        $this->actingAs($this->pengelolaA)->post(route('panel.instansi.kontak.store'), [
            'kode_wilayah' => $this->wilayah->kode,
            'nama' => 'Budi Santoso',
            'jabatan' => 'Koordinator',
            'telepon' => '08123456789',
            'email' => 'budi@example.com',
        ])->assertRedirect(route('panel.instansi.kontak.index'));

        $kontakA = Kontak::where('nama', 'Budi Santoso')->firstOrFail();
        $this->assertSame($this->instansiA->id, $kontakA->instansi_id);

        $kontakB = Kontak::create([
            'kode_wilayah' => $this->wilayah->kode,
            'instansi_id' => $this->instansiB->id,
            'nama' => 'Siti Aminah',
        ]);

        $this->actingAs($this->pengelolaA)
            ->get(route('panel.instansi.kontak.edit', $kontakB))
            ->assertForbidden();
        $this->actingAs($this->pengelolaA)
            ->delete(route('panel.instansi.kontak.destroy', $kontakB))
            ->assertForbidden();

        $this->actingAs($this->superadmin)
            ->put(route('admin.kontak.update', $kontakB), [
                'kode_wilayah' => $this->wilayah->kode,
                'instansi_id' => $this->instansiB->id,
                'nama' => 'Siti Aminah Update',
            ])->assertRedirect(route('admin.kontak.index'));
        $this->assertDatabaseHas('kontak', ['id' => $kontakB->id, 'nama' => 'Siti Aminah Update']);

        foreach ([$this->petugasA, $this->kepalaWilayah] as $userLain) {
            $this->actingAs($userLain)
                ->get(route('panel.instansi.kontak.index'))
                ->assertForbidden();
        }
    }

    public function test_kontak_menolak_isian_tidak_valid(): void
    {
        $this->actingAs($this->superadmin)->post(route('admin.kontak.store'), [
            'kode_wilayah' => '99.99.99',
            'nama' => '',
            'telepon' => str_repeat('0', 15),
            'email' => 'bukan-email',
        ])->assertSessionHasErrors(['kode_wilayah', 'nama', 'telepon', 'email']);

        $this->actingAs($this->superadmin)->post(route('admin.kontak.store'), [
            'kode_wilayah' => $this->wilayah->kode,
            'nama' => str_repeat('a', 61),
            'jabatan' => str_repeat('b', 51),
            'email' => str_repeat('c', 40).'@example.com',
        ])->assertSessionHasErrors(['nama', 'jabatan', 'email']);

        $this->actingAs($this->superadmin)->post(route('admin.kontak.store'), [
            'kode_wilayah' => $this->wilayah->kode,
            'nama' => 'Budi 123',
            'telepon' => '0812abc',
        ])->assertSessionHasErrors(['nama', 'telepon']);

        $this->actingAs($this->superadmin)->post(route('admin.kontak.store'), [
            'kode_wilayah' => $this->wilayah->kode,
            'nama' => 'Posko Pangan',
            'telepon' => '---',
        ])->assertSessionHasErrors(['telepon']);
    }

    public function test_halaman_publik_artikel_dan_kontak_tanpa_login(): void
    {
        $terbit = Artikel::create([
            'penulis_id' => $this->pengelolaA->id,
            'judul' => 'Artikel Publik',
            'isi' => '<script>alert("xss")</script> Konten aman.',
            'terbit' => true,
            'diterbitkan_pada' => now(),
        ]);

        $draf = Artikel::create([
            'penulis_id' => $this->pengelolaA->id,
            'judul' => 'Artikel Draf Rahasia',
            'isi' => 'Belum terbit.',
            'terbit' => false,
        ]);

        Kontak::create([
            'kode_wilayah' => $this->wilayah->kode,
            'instansi_id' => $this->instansiA->id,
            'nama' => 'Posko Pangan Soreang',
            'telepon' => '022-5891234',
        ]);

        $this->get(route('artikel.index'))
            ->assertOk()
            ->assertSee('Artikel Publik')
            ->assertDontSee('Artikel Draf Rahasia');

        $this->get(route('artikel.show', $terbit))
            ->assertOk()
            ->assertSee('Artikel Publik')
            ->assertSee('&lt;script&gt;alert(&quot;xss&quot;)&lt;/script&gt;', false)
            ->assertDontSee('<script>alert("xss")</script>', false);

        $this->get(route('artikel.show', $draf))->assertNotFound();

        $this->get(route('kontak.index'))
            ->assertOk()
            ->assertSee('Posko Pangan Soreang');
    }
}
