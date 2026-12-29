<?php

namespace Tests\Feature\Notifikasi;

use App\Models\Gudang;
use App\Models\Instansi;
use App\Models\Komoditas;
use App\Models\Laporan;
use App\Models\Notifikasi;
use App\Models\Stok;
use App\Models\User;
use App\Models\Wilayah;
use App\Services\LayananStok;
use App\Services\LayananVerifikasiLaporan;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * PBI-29 / PSKE-162 · Uji fitur notifikasi stok kritis dan notifikasi hasil verifikasi laporan.
 */
class NotifikasiTest extends TestCase
{
    use RefreshDatabase;

    private LayananStok $layananStok;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->layananStok = app(LayananStok::class);
    }

    /**
     * Siapkan stok dengan riwayat penyaluran 30 hari (10 kg/hari) sehingga
     * saldo 200 kg berstatus AMAN (20 hari -> di atas ambang kritis 14 hari).
     *
     * @return array{instansi: Instansi, gudang: Gudang, komoditas: Komoditas, stok: Stok, pengelola: User}
     */
    private function siapkanStokAman(string $kodeWilayah = '32.04.12'): array
    {
        Wilayah::firstOrCreate(['kode' => '32'], ['nama' => 'Jawa Barat', 'kode_induk' => null]);
        Wilayah::firstOrCreate(['kode' => '32.04'], ['nama' => 'Kab. Bandung', 'kode_induk' => '32']);
        Wilayah::firstOrCreate(['kode' => $kodeWilayah], ['nama' => 'Kec. Dayeuhkolot', 'kode_induk' => '32.04']);

        $instansi = Instansi::create(['nama' => 'Bulog Bandung', 'alamat' => 'Jl. Uji', 'latitude' => -7, 'longitude' => 107]);
        $gudang = Gudang::create([
            'instansi_id' => $instansi->id,
            'kode_gudang' => 'GDG-NOTIF-01',
            'nama' => 'Gudang Utama Dayeuhkolot',
            'kode_wilayah' => $kodeWilayah,
            'alamat' => 'Jl. Raya Dayeuhkolot',
            'latitude' => -7,
            'longitude' => 107,
            'aktif' => true,
        ]);
        $komoditas = Komoditas::create([
            'nama' => 'Beras Medium',
            'nama_unik' => 'beras medium',
            'satuan' => 'kg',
        ]);

        $pengelola = User::factory()->pengelola($instansi->id)->create();
        $stok = $this->layananStok->ambilAtauBuatStok($gudang, $komoditas);

        $tigaPuluhHariLalu = Carbon::today()->subDays(29)->setTime(9, 0);
        $this->layananStok->catatPenerimaan($stok, '500', $pengelola, [
            'ref_operasi' => 'REF-AWAL-1',
            'waktu' => $tigaPuluhHariLalu,
        ]);
        $this->layananStok->catatPenyaluran($stok, '300', $pengelola, [
            'ref_operasi' => 'REF-SALUR-1',
            'waktu' => $tigaPuluhHariLalu->copy()->addHour(),
        ]);

        return compact('instansi', 'gudang', 'komoditas', 'stok', 'pengelola');
    }

    #[Test]
    public function pengelola_menerima_satu_notifikasi_saat_stok_menjadi_kritis_tanpa_duplikat(): void
    {
        $data = $this->siapkanStokAman();
        $stok = $data['stok'];
        $pengelola = $data['pengelola'];
        $gudang = $data['gudang'];

        $this->assertDatabaseCount('notifikasi', 0);

        // Turunkan stok hingga di bawah ambang kritis (tersedia 50 kg / 10 kg per hari = 5 hari -> KRITIS).
        $this->layananStok->catatPenyaluran($stok, '150', $pengelola, 'REF-KRITIS-1');

        $this->assertDatabaseCount('notifikasi', 1);
        $notif = Notifikasi::firstOrFail();
        $this->assertSame($pengelola->id, $notif->penerima_id);
        $this->assertSame(Notifikasi::JENIS_STOK_KRITIS, $notif->jenis);
        $this->assertFalse($notif->dibaca);
        $this->assertStringContainsString('Beras Medium', $notif->pesan);
        $this->assertStringContainsString($gudang->nama, $notif->pesan);
        $this->assertSame(route('panel.instansi.stok.index', ['gudang' => $gudang->id], false), $notif->tautan);

        // Mutasi lanjutan saat status masih KRITIS tidak boleh memicu notifikasi baru.
        $this->layananStok->catatPenyaluran($stok, '20', $pengelola, 'REF-KRITIS-2');
        $this->assertDatabaseCount('notifikasi', 1);
    }

    #[Test]
    public function petugas_instansi_lain_dan_kepala_wilayah_tidak_menerima_notifikasi_stok_kritis(): void
    {
        $data = $this->siapkanStokAman();
        $instansiLain = Instansi::create(['nama' => 'Dinas Pangan Lain', 'alamat' => 'Jl. Lain', 'latitude' => -7, 'longitude' => 107]);

        $petugas = User::factory()->badanResmi($data['instansi']->id)->create(['jabatan' => User::JABATAN_PETUGAS]);
        $pengelolaLain = User::factory()->pengelola($instansiLain->id)->create();
        $kepalaWilayah = User::factory()->kepalaWilayah('32.04.12')->create();

        $this->layananStok->catatPenyaluran($data['stok'], '150', $data['pengelola'], 'REF-BATAS-1');

        $penerimaIds = Notifikasi::pluck('penerima_id')->all();
        $this->assertSame([$data['pengelola']->id], $penerimaIds);
        $this->assertNotContains($petugas->id, $penerimaIds);
        $this->assertNotContains($pengelolaLain->id, $penerimaIds);
        $this->assertNotContains($kepalaWilayah->id, $penerimaIds);
    }

    #[Test]
    public function panel_badan_resmi_menampilkan_notifikasi_penanda_belum_dibaca_dan_tautan_stok(): void
    {
        $data = $this->siapkanStokAman();
        $pengelola = $data['pengelola'];
        $gudang = $data['gudang'];

        $this->layananStok->catatPenyaluran($data['stok'], '150', $pengelola, 'REF-PANEL-1');
        $notif = Notifikasi::firstOrFail();

        $tautanStok = route('panel.instansi.stok.index', ['gudang' => $gudang->id], false);

        $this->actingAs($pengelola)
            ->get(route('panel.instansi'))
            ->assertOk()
            ->assertSee('Notifikasi stok kritis')
            ->assertSee('Baru')
            ->assertSee($notif->pesan)
            ->assertSee($tautanStok, false)
            ->assertSee('Tandai dibaca');

        // Pengelola lain dilarang menandai notifikasi milik orang lain.
        $pengelolaLain = User::factory()->pengelola($data['instansi']->id)->create();
        $this->actingAs($pengelolaLain)
            ->post(route('panel.notifikasi.dibaca', $notif))
            ->assertForbidden();

        // Pemilik notifikasi dapat menandai sudah dibaca.
        $this->actingAs($pengelola)
            ->post(route('panel.notifikasi.dibaca', $notif))
            ->assertRedirect();

        $this->assertTrue($notif->fresh()->dibaca);
    }

    #[Test]
    public function notifikasi_hasil_verifikasi_laporan_hanya_dikirim_ke_pelapor_terkait(): void
    {
        Wilayah::firstOrCreate(['kode' => '32'], ['nama' => 'Jawa Barat', 'kode_induk' => null]);
        Wilayah::firstOrCreate(['kode' => '32.04'], ['nama' => 'Kab. Bandung', 'kode_induk' => '32']);
        Wilayah::firstOrCreate(['kode' => '32.04.12'], ['nama' => 'Kec. Dayeuhkolot', 'kode_induk' => '32.04']);

        $instansi = Instansi::create(['nama' => 'Bulog Jabar', 'alamat' => 'Jl. Uji', 'latitude' => -7, 'longitude' => 107]);
        $pengelola = User::factory()->pengelola($instansi->id)->create();
        $pelapor = User::factory()->kepalaWilayah('32.04.12')->create();
        $kepalaLain = User::factory()->kepalaWilayah('32.04.12')->create();

        $laporan = Laporan::create([
            'kode_laporan' => 'LPR-NOTIF-001',
            'pelapor_id' => $pelapor->id,
            'kode_wilayah' => '32.04.12',
            'jenis' => 'KEKURANGAN_STOK',
            'urgensi' => 'TINGGI',
            'status' => Laporan::STATUS_DIAJUKAN,
            'dibuat_pada' => now()->subHour(),
            'diajukan_pada' => now()->subMinutes(30),
        ]);

        app(LayananVerifikasiLaporan::class)->verifikasi($laporan, $pengelola);

        $this->assertDatabaseCount('notifikasi', 1);
        $notif = Notifikasi::firstOrFail();
        $this->assertSame($pelapor->id, $notif->penerima_id);
        $this->assertSame(Notifikasi::JENIS_STATUS_LAPORAN, $notif->jenis);
        $this->assertStringContainsString('LPR-NOTIF-001', $notif->pesan);

        $this->actingAs($pelapor)
            ->get(route('panel.wilayah'))
            ->assertOk()
            ->assertSee('LPR-NOTIF-001');

        $this->actingAs($kepalaLain)
            ->get(route('panel.wilayah'))
            ->assertOk()
            ->assertDontSee('LPR-NOTIF-001');
    }
}
