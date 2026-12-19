<?php

namespace App\Http\Controllers;

use App\Models\Laporan;
use App\Models\Pengiriman;
use App\Services\LayananRekomendasiGudang;
use App\Services\LayananRencanaPengiriman;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class RencanaPengirimanController extends Controller
{
    public function __construct(
        private readonly LayananRencanaPengiriman $layananRencana,
        private readonly LayananRekomendasiGudang $layananRekomendasi,
    ) {}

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
