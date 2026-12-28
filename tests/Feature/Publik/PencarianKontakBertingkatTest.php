<?php

namespace Tests\Feature\Publik;

use App\Models\Kontak;
use App\Models\User;
use App\Models\Wilayah;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * PBI-26 · Pencarian kontak Provinsi, Kab/Kota, Kecamatan, Desa (PSKE-151).
 */
class PencarianKontakBertingkatTest extends TestCase
{
    use RefreshDatabase;

    private const JALUR_DESA = [
        'provinsi' => '32', 'kabupaten' => '32.04', 'kecamatan' => '32.04.12', 'desa' => '32.04.12.2001',
    ];

    protected function setUp(): void
    {
        parent::setUp();

        foreach ([
            '32' => 'Jawa Barat', '32.04' => 'Kab. Bandung', '32.04.12' => 'Dayeuhkolot',
            '32.04.12.2001' => 'Citeureup', '32.17' => 'Kab. Bandung Barat', '33' => 'Jawa Tengah',
        ] as $kode => $nama) {
            // Kunci '32' dibaca PHP sebagai integer, jadi dikembalikan ke string.
            $kode = (string) $kode;
            Wilayah::create(['kode' => $kode, 'nama' => $nama, 'kode_induk' => Wilayah::indukDariKode($kode)]);
        }

        // Nama sengaja tidak urut dengan tingkat wilayah agar urutan hasil benar-benar teruji.
        foreach ([
            '32' => 'A Kontak Provinsi', '32.04' => 'B Kontak Kabupaten', '32.04.12' => 'C Kontak Kecamatan',
            '32.04.12.2001' => 'D Kontak Desa', '32.17' => 'E Kontak Tetangga', '33' => 'F Kontak Jateng',
        ] as $kode => $nama) {
            Kontak::create(['kode_wilayah' => $kode, 'nama' => $nama, 'telepon' => '022-589 1234']);
        }
    }

    public function test_memilih_desa_menampilkan_kontak_terdekat_dulu_lalu_tingkat_atasnya(): void
    {
        $this->get(route('kontak.index', self::JALUR_DESA))
            ->assertOk()
            ->assertSeeInOrder(['D Kontak Desa', 'C Kontak Kecamatan', 'B Kontak Kabupaten', 'A Kontak Provinsi'])
            ->assertDontSee('E Kontak Tetangga')
            ->assertDontSee('F Kontak Jateng')
            ->assertSee('tel:0225891234', false);
    }

    public function test_memilih_kabupaten_menyertakan_wilayah_di_bawahnya(): void
    {
        $this->get(route('kontak.index', ['provinsi' => '32', 'kabupaten' => '32.04']))
            ->assertOk()
            ->assertSeeInOrder(['B Kontak Kabupaten', 'C Kontak Kecamatan', 'D Kontak Desa', 'A Kontak Provinsi'])
            ->assertDontSee('E Kontak Tetangga');
    }

    public function test_desa_tanpa_kontak_tetap_mendapat_kontak_tingkat_atas(): void
    {
        Kontak::where('kode_wilayah', '32.04.12.2001')->delete();

        $this->get(route('kontak.index', self::JALUR_DESA))
            ->assertOk()
            ->assertDontSee('D Kontak Desa')
            ->assertSee('C Kontak Kecamatan');
    }

    public function test_wilayah_tanpa_kontak_sama_sekali_menampilkan_pesan_kosong(): void
    {
        Wilayah::create(['kode' => '34', 'nama' => 'DI Yogyakarta', 'kode_induk' => null]);

        $this->get(route('kontak.index', ['provinsi' => '34']))
            ->assertOk()
            ->assertSee('0 kontak untuk')
            ->assertSee('Tidak ada kontak yang cocok. Coba pilih tingkat wilayah di atasnya.')
            ->assertDontSee('A Kontak Provinsi')
            ->assertSee('Hapus pencarian');
    }

    public function test_tingkat_yang_tidak_sesuai_induknya_diabaikan(): void
    {
        $this->get(route('kontak.index', ['provinsi' => '33', 'kabupaten' => '32.04']))
            ->assertOk()
            ->assertSee('F Kontak Jateng')
            ->assertDontSee('B Kontak Kabupaten');

        $this->get(route('kontak.index', ['provinsi' => '%']))
            ->assertOk()
            ->assertSee('A Kontak Provinsi')
            ->assertSee('F Kontak Jateng');
    }

    public function test_kata_kunci_digabung_dengan_wilayah(): void
    {
        $this->get(route('kontak.index', ['provinsi' => '32', 'q' => 'Kecamatan']))
            ->assertOk()
            ->assertSee('C Kontak Kecamatan')
            ->assertDontSee('B Kontak Kabupaten');

        $this->get(route('kontak.index', ['provinsi' => '33', 'q' => 'Kecamatan']))
            ->assertOk()
            ->assertSee('Tidak ada kontak yang cocok.');
    }

    public function test_opsi_wilayah_bertingkat_terbuka_untuk_tamu_dan_pengguna_masuk(): void
    {
        $this->getJson(route('kontak.opsi-wilayah'))
            ->assertOk()
            ->assertExactJson(['data' => [['kode' => '32', 'nama' => 'Jawa Barat'], ['kode' => '33', 'nama' => 'Jawa Tengah']]]);

        $this->actingAs(User::factory()->create(['status' => 'AKTIF']))
            ->getJson(route('kontak.opsi-wilayah', ['induk' => '32.04']))
            ->assertOk()
            ->assertExactJson(['data' => [['kode' => '32.04.12', 'nama' => 'Dayeuhkolot']]]);

        $this->getJson(route('kontak.opsi-wilayah', ['induk' => '99']))->assertOk()->assertExactJson(['data' => []]);
    }

    public function test_dropdown_terisi_sesuai_pilihan_tanpa_javascript(): void
    {
        $this->get(route('kontak.index', ['provinsi' => '32', 'kabupaten' => '32.04']))
            ->assertOk()
            ->assertSee('<option value="32.04" selected>Kab. Bandung</option>', false)
            ->assertSee('<option value="32.04.12" >Dayeuhkolot</option>', false);
    }
}
