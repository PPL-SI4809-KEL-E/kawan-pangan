<?php

namespace App\Http\Controllers;

use App\Http\Requests\RencanaPengirimanRequest;
use App\Models\Laporan;
use App\Models\Pengiriman;
use App\Services\LayananRekomendasiGudang;
use App\Services\LayananRencanaPengiriman;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class RencanaPengirimanController extends Controller
{
    public function __construct(
        private readonly LayananRencanaPengiriman $layananRencana,
        private readonly LayananRekomendasiGudang $layananRekomendasi,
    ) {}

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

        $ruteTujuan = $request->user()->isSuperadmin()
            ? 'admin.pengiriman.index'
            : 'panel.instansi.pengiriman.index';

        return redirect()
            ->route($ruteTujuan)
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
}
