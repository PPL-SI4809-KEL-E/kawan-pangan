<?php

namespace App\Http\Controllers;

use App\Http\Requests\RencanaPengirimanRequest;
use App\Models\Komoditas;
use App\Models\Laporan;
use App\Models\Pengiriman;
use App\Services\LayananRekomendasiGudang;
use App\Services\LayananRencanaPengiriman;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class RencanaPengirimanController extends Controller
{
    public function __construct(
        private readonly LayananRencanaPengiriman $layananRencana,
        private readonly LayananRekomendasiGudang $layananRekomendasi,
    ) {}

    /**
     * Tampilkan daftar pengiriman yang berada dalam ruang lingkup akses pengguna.
     */
    public function index(Request $request): View
    {
        Gate::authorize('viewAny', Pengiriman::class);

        $pengguna = $request->user();
        $daftarPengiriman = Pengiriman::query()
            ->untukPengguna($pengguna)
            ->with(['laporan', 'gudangAsal', 'wilayahTujuan', 'petugas', 'detail.komoditas'])
            ->latest('id')
            ->paginate(20);

        return view('panel.pengiriman.rencana-index', [
            'daftarPengiriman' => $daftarPengiriman,
            'bolehBuatRencana' => $pengguna->can('create', Pengiriman::class),
            'prefixRute' => $this->prefixRute($pengguna->isSuperadmin()),
        ]);
    }

    /**
     * Tampilkan formulir pembuatan rencana pengiriman (layar M-14)
     * lengkap dengan rekomendasi gudang asal dan daftar petugas instansi.
     */
    public function create(Request $request): View
    {
        Gate::authorize('create', Pengiriman::class);

        $pengguna = $request->user();
        $daftarLaporan = $this->layananRencana->ambilLaporanTerverifikasi();
        $daftarGudang = $this->layananRencana->ambilGudangUntukPembuat($pengguna);
        $daftarKomoditas = Komoditas::orderBy('nama')->get(['id', 'nama', 'satuan']);

        $petugasPerInstansi = $daftarGudang
            ->unique('instansi_id')
            ->mapWithKeys(fn ($gudang): array => [
                (int) $gudang->instansi_id => $this->layananRencana->ambilPetugasInstansi($gudang),
            ]);

        $laporanTerpilihId = $request->integer('laporan') ?: null;
        $laporanTerpilih = $laporanTerpilihId !== null
            ? $daftarLaporan->firstWhere('id', $laporanTerpilihId)
            : null;

        $rekomendasiAwal = null;
        $kebutuhanAwal = [];

        if ($laporanTerpilih instanceof Laporan) {
            $rekomendasiAwal = $this->layananRekomendasi->rekomendasikanLaporanUntukPengguna(
                $pengguna,
                $laporanTerpilih,
            );
            $kebutuhanAwal = $this->layananRekomendasi->ambilKebutuhanDariLaporan($laporanTerpilih);
        }

        return view('panel.pengiriman.create', [
            'daftarLaporan' => $daftarLaporan,
            'daftarGudang' => $daftarGudang,
            'daftarKomoditas' => $daftarKomoditas,
            'petugasPerInstansi' => $petugasPerInstansi,
            'laporanTerpilih' => $laporanTerpilih,
            'rekomendasiAwal' => $rekomendasiAwal,
            'kebutuhanAwal' => $kebutuhanAwal,
            'prefixRute' => $this->prefixRute($pengguna->isSuperadmin()),
        ]);
    }

    /**
     * Simpan rencana pengiriman baru berstatus DIRENCANAKAN beserta detail komoditasnya.
     */
    public function store(RencanaPengirimanRequest $request): RedirectResponse
    {
        $data = $request->validated();

        $pengiriman = $this->layananRencana->buatRencanaPengiriman(
            laporan: (int) $data['laporan_id'],
            gudangAsal: (int) $data['gudang_asal_id'],
            pembuat: $request->user(),
            petugas: (int) $data['petugas_id'],
            jadwalBerangkat: (string) $data['jadwal_berangkat'],
            daftarDetail: $data['detail'],
            estimasiTiba: $data['estimasi_tiba'] ?? null,
        );

        return redirect()
            ->route($this->prefixRute($request->user()->isSuperadmin()).'.index')
            ->with('sukses', "Rencana pengiriman berhasil dibuat dengan nomor resi {$pengiriman->no_resi}.");
    }

    /**
     * Kembalikan rekomendasi gudang asal dalam format JSON untuk laporan terverifikasi yang dipilih.
     */
    public function rekomendasi(Request $request, Laporan $laporan): JsonResponse
    {
        Gate::authorize('create', Pengiriman::class);

        $laporanTerverifikasi = $this->layananRencana->validasiLaporanTerverifikasi($laporan);
        $hasil = $this->layananRekomendasi->rekomendasikanLaporanUntukPengguna(
            $request->user(),
            $laporanTerverifikasi,
        );

        $kandidatRingkas = $hasil['daftar_kandidat']
            ->map(fn (array $item): array => $this->ringkasKandidat($item))
            ->values()
            ->all();

        $kebutuhanLaporan = collect($this->layananRekomendasi->ambilKebutuhanDariLaporan($laporanTerverifikasi))
            ->map(fn (string $jumlah, int $komoditasId): array => [
                'komoditas_id' => $komoditasId,
                'jumlah_dikirim' => $jumlah,
            ])
            ->values()
            ->all();

        return response()->json([
            'laporan_id' => $hasil['laporan_id'],
            'kode_laporan' => $hasil['kode_laporan'],
            'kode_kecamatan' => $hasil['kode_kecamatan'],
            'status_rekomendasi' => $hasil['status_rekomendasi'],
            'menggunakan_fallback' => $hasil['menggunakan_fallback'],
            'pesan' => $hasil['pesan'],
            'gudang_rekomendasi' => $hasil['gudang_rekomendasi'] !== null
                ? $this->ringkasKandidat($hasil['gudang_rekomendasi'])
                : null,
            'daftar_kandidat' => $kandidatRingkas,
            'kebutuhan_laporan' => $kebutuhanLaporan,
        ]);
    }

    /**
     * @param  array<string, mixed>  $item
     * @return array<string, mixed>
     */
    private function ringkasKandidat(array $item): array
    {
        unset($item['gudang']);

        return $item;
    }

    private function prefixRute(bool $isSuperadmin): string
    {
        return $isSuperadmin ? 'admin.pengiriman' : 'panel.instansi.pengiriman';
    }
}
