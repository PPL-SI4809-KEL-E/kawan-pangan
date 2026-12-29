<?php

namespace App\Http\Controllers;

use App\Models\AmbangStatus;
use App\Models\Artikel;
use App\Services\LayananPetaChoropleth;
use App\Services\Peta\LayananMarkerDesaPeta;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use InvalidArgumentException;

/**
 * Controller untuk PBI-15 · Layar M-02 Peta choropleth dengan drill-down (PSKE-69).
 */
class PetaChoroplethController extends Controller
{
    /** PSKE-151: jumlah artikel terbaru yang tampil di beranda. */
    public const JUMLAH_INFORMASI_BERANDA = 3;

    public function __construct(
        private readonly LayananPetaChoropleth $layananPeta,
        private readonly LayananMarkerDesaPeta $layananMarkerDesa,
    ) {}

    /**
     * Tampilkan beranda publik dengan data awal level 1 (Provinsi) bila basis data siap.
     */
    public function beranda(): View
    {
        $petaAwal = null;

        if ($this->layananPeta->tersediaUntukBeranda()) {
            $petaAwal = $this->layananPeta->ambilLevel(1);
        }

        // PSKE-106: legenda beranda mengikuti ambang status yang diatur Superadmin.
        // Tanpa tabel/baris ambang (misalnya tes tanpa migrasi), pakai nilai awal 14/30.
        $ambang = rescue(fn () => AmbangStatus::query()->find(1), null, false);

        // PSKE-151: informasi pangan terbaru. Beranda tetap terbuka walau tabel artikel belum ada.
        $informasiTerbaru = rescue(
            fn () => Artikel::terbit()
                ->latest('diterbitkan_pada')
                ->latest('id')
                ->limit(self::JUMLAH_INFORMASI_BERANDA)
                ->get(),
            collect(),
            false,
        );

        return view('welcome', [
            'informasiTerbaru' => $informasiTerbaru,
            'petaAwal' => $petaAwal,
            'petaWilayah' => $petaAwal['wilayah'] ?? null,
            'ambang' => [
                'kritis' => (int) ($ambang->kritis_hari ?? 14),
                'aman' => (int) ($ambang->aman_hari ?? 30),
            ],
        ]);
    }

    /**
     * PSKE-70 / PSKE-71 / PSKE-72: Endpoint JSON per level yang dibuka.
     */
    public function apiLevel(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'level' => ['nullable', 'integer', 'in:1,2,3'],
            'kode_induk' => ['nullable', 'string', 'max:20'],
            'komoditas_id' => ['nullable', 'integer', 'exists:komoditas,id'],
            'indikator' => ['nullable', 'string', 'in:stok,kebutuhan,laporan'],
        ]);

        $level = (int) ($validated['level'] ?? 1);
        $kodeInduk = $validated['kode_induk'] ?? null;
        $komoditasId = isset($validated['komoditas_id']) ? (int) $validated['komoditas_id'] : null;
        $indikator = $validated['indikator'] ?? 'stok';

        try {
            $payload = $this->layananPeta->ambilLevel($level, $kodeInduk, $komoditasId, indikator: $indikator);
        } catch (InvalidArgumentException $e) {
            return response()->json([
                'message' => $e->getMessage(),
                'errors' => ['kode_induk' => [$e->getMessage()]],
            ], 422);
        }

        return response()->json($payload);
    }

    /**
     * Endpoint JSON titik koordinat marker desa (level 4) yang dapat difilter per kecamatan.
     */
    public function apiDesa(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'kode_kecamatan' => ['nullable', 'string', 'max:20'],
            'kode_induk' => ['nullable', 'string', 'max:20'],
            'komoditas_id' => ['nullable', 'integer', 'exists:komoditas,id'],
        ]);

        $kodeKecamatan = $validated['kode_kecamatan'] ?? null;
        $kodeInduk = $validated['kode_induk'] ?? null;
        $komoditasId = isset($validated['komoditas_id']) ? (int) $validated['komoditas_id'] : null;

        try {
            $payload = $this->layananMarkerDesa->ambilMarkerDesa($kodeKecamatan, $kodeInduk, $komoditasId);
        } catch (InvalidArgumentException $e) {
            $field = $kodeKecamatan !== null && trim($kodeKecamatan) !== '' ? 'kode_kecamatan' : 'kode_induk';

            return response()->json([
                'message' => $e->getMessage(),
                'errors' => [$field => [$e->getMessage()]],
            ], 422);
        }

        return response()->json($payload);
    }
}
