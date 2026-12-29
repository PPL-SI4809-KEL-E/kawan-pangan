<?php

namespace App\Services\Peta;

use App\Models\CakupanGudang;
use App\Models\Gudang;
use App\Models\Stok;
use App\Models\Wilayah;
use App\Services\LayananEstimasiStok;
use App\Services\LayananStok;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Layanan pemetaan gudang aktif unik, sebaran marker + radius, dan kelengkapan riwayat gudang untuk peta.
 */
class PemetaanGudangPeta
{
    /** Radius jangkauan bawaan (km) bila gudang belum mengisi radius_km (PSKE-145). */
    public const RADIUS_BAWAAN_KM = 15.0;

    public function __construct(private readonly LayananStok $layananStok) {}

    /**
     * Petakan daftar ID gudang aktif yang unik untuk setiap kode wilayah pada level tertentu.
     *
     * @param  array<int, string>  $kodeList
     * @return array{0: array<string, array<int, int>>, 1: EloquentCollection<int, Gudang>, 2: array<string, int>}
     */
    public function petakanGudangUnikPerWilayah(int $level, ?string $kodeInduk, array $kodeList): array
    {
        $gudangSet = [];
        $kodeLookup = array_flip($kodeList);

        $gudangList = Gudang::query()
            ->where('aktif', true)
            ->with('instansi:id,nama')
            ->withCount('cakupan')
            ->when($kodeInduk !== null, function ($q) use ($kodeInduk) {
                $q->where(function ($sub) use ($kodeInduk) {
                    $sub->where('kode_wilayah', $kodeInduk)
                        ->orWhere('kode_wilayah', 'like', $kodeInduk.'.%')
                        ->orWhereHas('cakupan', fn ($c) => $c
                            ->where('kode_kecamatan', $kodeInduk)
                            ->orWhere('kode_kecamatan', 'like', $kodeInduk.'.%'));
                });
            })
            ->get(['id', 'nama', 'kode_wilayah', 'instansi_id', 'alamat', 'latitude', 'longitude', 'radius_km'])
            ->keyBy('id');

        foreach ($gudangList as $gudang) {
            $targetKode = $this->ekstrakKodePadaLevel((string) $gudang->kode_wilayah, $level);
            if ($targetKode !== null && isset($kodeLookup[$targetKode])) {
                $gudangSet[$targetKode][$gudang->id] = true;
            }
        }

        $cakupanList = CakupanGudang::query()
            ->whereIn('gudang_id', $gudangList->keys())
            ->when($kodeInduk !== null, fn ($q) => $q->where(function ($sub) use ($kodeInduk) {
                $sub->where('kode_kecamatan', $kodeInduk)
                    ->orWhere('kode_kecamatan', 'like', $kodeInduk.'.%');
            }))
            ->get(['gudang_id', 'kode_kecamatan', 'is_utama']);

        $gudangUtamaKecamatan = [];
        foreach ($cakupanList as $cakupan) {
            if (! $gudangList->has($cakupan->gudang_id)) {
                continue;
            }

            $targetKode = $this->ekstrakKodePadaLevel((string) $cakupan->kode_kecamatan, $level);
            if ($targetKode !== null && isset($kodeLookup[$targetKode])) {
                $gudangSet[$targetKode][$cakupan->gudang_id] = true;
            }

            if ($cakupan->is_utama && ! isset($gudangUtamaKecamatan[$cakupan->kode_kecamatan])) {
                $gudangUtamaKecamatan[$cakupan->kode_kecamatan] = (int) $cakupan->gudang_id;
            }
        }

        $gudangPerWilayah = [];
        foreach ($gudangSet as $kode => $idsMap) {
            $ids = array_keys($idsMap);
            sort($ids);
            $gudangPerWilayah[$kode] = $ids;
        }

        return [$gudangPerWilayah, $gudangList, $gudangUtamaKecamatan];
    }

    /**
     * Jumlah penduduk seluruh wilayah pada level peta yang dilayani tiap gudang.
     * Dihitung lintas induk agar stok gudang provinsi tidak dianggap milik satu kabupaten atau kecamatan saja.
     *
     * @param  EloquentCollection<int, Gudang>  $gudangMap
     * @return array<int, int>
     */
    public function pendudukTerlayaniPerGudang(int $level, EloquentCollection $gudangMap): array
    {
        $kodePerGudang = [];
        foreach ($gudangMap as $gudang) {
            $kode = $this->ekstrakKodePadaLevel((string) $gudang->kode_wilayah, $level);
            if ($kode !== null) {
                $kodePerGudang[$gudang->id][$kode] = true;
            }
        }

        $cakupanList = CakupanGudang::query()
            ->whereIn('gudang_id', $gudangMap->modelKeys())
            ->toBase()
            ->get(['gudang_id', 'kode_kecamatan']);
        foreach ($cakupanList as $cakupan) {
            // Data impor bisa memakai kode kabupaten bila daftar kecamatannya belum ada; penduduknya tetap dihitung.
            $kode = $this->ekstrakKodePadaLevel((string) $cakupan->kode_kecamatan, $level) ?? $cakupan->kode_kecamatan;
            $kodePerGudang[$cakupan->gudang_id][$kode] = true;
        }

        $semuaKode = array_map('strval', array_keys(array_replace([], ...array_values($kodePerGudang))));
        $penduduk = Wilayah::query()
            ->whereIn('kode', $semuaKode)
            ->pluck('jumlah_penduduk', 'kode')
            ->all();

        return array_map(
            fn (array $kodeSet): int => (int) array_sum(array_intersect_key($penduduk, $kodeSet)),
            $kodePerGudang,
        );
    }

    /**
     * Bagian stok tersedia milik satu wilayah, sebanding dengan penduduknya di antara semua wilayah yang dilayani gudang.
     *
     * @param  iterable<Stok>  $daftarStok
     * @param  array<int, int>  $pendudukPerGudang
     */
    public function bagianStokWilayah(iterable $daftarStok, int $pendudukWilayah, array $pendudukPerGudang): ?float
    {
        $bagian = null;
        foreach ($daftarStok as $stok) {
            $pendudukTerlayani = $pendudukPerGudang[$stok->gudang_id] ?? 0;
            if ($pendudukTerlayani <= 0) {
                continue;
            }

            $tersedia = (float) $this->layananStok->hitungStokTersedia($stok, gunakanAgregat: true);
            $bagian = ($bagian ?? 0.0) + $tersedia * $pendudukWilayah / $pendudukTerlayani;
        }

        return $bagian === null ? null : round($bagian, 3);
    }

    /**
     * PSKE-145 (PBI-28): Susun daftar marker gudang aktif beserta radius jangkauan untuk level peta terbuka.
     *
     * @param  EloquentCollection<int, Gudang>  $gudangMap
     * @return array<int, array<string, mixed>>
     */
    public function susunSebaranGudang(EloquentCollection $gudangMap): array
    {
        return $gudangMap->values()
            ->filter(fn (Gudang $g) => $g->latitude !== null && $g->longitude !== null)
            ->map(function (Gudang $g): array {
                $radiusRaw = $g->radius_km !== null ? (float) $g->radius_km : null;
                $pakaiBawaan = $radiusRaw === null || $radiusRaw <= 0.0;

                return [
                    'id' => (int) $g->id,
                    'nama' => $g->nama,
                    'instansi' => $g->instansi?->nama,
                    'kode_wilayah' => $g->kode_wilayah,
                    'alamat' => $g->alamat,
                    'lat' => (float) $g->latitude,
                    'lng' => (float) $g->longitude,
                    'radius_km' => $pakaiBawaan ? self::RADIUS_BAWAAN_KM : round($radiusRaw, 2),
                    'radius_bawaan' => $pakaiBawaan,
                    'jumlah_cakupan' => (int) ($g->cakupan_count ?? 0),
                ];
            })
            ->values()
            ->all();
    }

    /**
     * Susun label ringkas gudang utama atau jumlah gudang unik yang melayani suatu wilayah.
     *
     * @param  array<int, int>  $gudangIds
     */
    public function labelGudangWilayah(Wilayah $wilayah, array $gudangIds, KonteksAgregasiPeta $konteks): string
    {
        $jumlahGudang = count($gudangIds);
        if ($jumlahGudang === 0) {
            return 'Belum ada gudang melayani';
        }

        if ($konteks->level === 3 && isset($konteks->gudangUtamaKecamatan[$wilayah->kode])) {
            $utamaId = $konteks->gudangUtamaKecamatan[$wilayah->kode];
            $namaUtama = $konteks->gudangMap->get($utamaId)?->nama ?? 'Gudang utama';

            return $jumlahGudang > 1
                ? "{$namaUtama} (+".($jumlahGudang - 1).' pendukung)'
                : $namaUtama;
        }

        if ($jumlahGudang === 1) {
            return $konteks->gudangMap->get($gudangIds[0])?->nama ?? '1 gudang melayani';
        }

        return "{$jumlahGudang} gudang unik melayani";
    }

    /**
     * Hitung gudang yang seluruh baris stok aktifnya memenuhi minimum riwayat.
     *
     * @param  array<int, int>  $gudangIds
     * @param  Collection<int, Collection<int, Stok>>  $stokGrouped
     */
    public function hitungJumlahGudangLengkap(array $gudangIds, Collection $stokGrouped, Carbon $acuan): int
    {
        $periode = LayananEstimasiStok::periodeRiwayat();
        $lengkap = 0;

        foreach ($gudangIds as $gudangId) {
            $stokGudang = $stokGrouped->get($gudangId, collect());
            if ($stokGudang->isEmpty()) {
                continue;
            }

            $semuaLengkap = $stokGudang->every(
                fn (Stok $stok): bool => LayananEstimasiStok::umurRiwayat($stok, $acuan) >= $periode,
            );

            if ($semuaLengkap) {
                $lengkap++;
            }
        }

        return $lengkap;
    }

    private function ekstrakKodePadaLevel(string $kode, int $level): ?string
    {
        $bagian = explode('.', $kode);
        if (count($bagian) < $level) {
            return null;
        }

        return implode('.', array_slice($bagian, 0, $level));
    }
}
