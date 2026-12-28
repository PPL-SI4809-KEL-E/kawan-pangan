<?php

namespace App\Services;

use App\Models\AmbangStatus;
use App\Models\Komoditas;
use App\Models\MutasiStok;
use App\Models\Stok;
use App\Models\Wilayah;
use App\Services\Peta\AgregasiWilayahPeta;
use App\Services\Peta\KonteksAgregasiPeta;
use App\Services\Peta\PemetaanGudangPeta;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;
use InvalidArgumentException;

/**
 * Layanan agregasi peta choropleth dengan drill-down per level (PSKE-69).
 *
 * - PSKE-70: Data diambil per level yang dibuka (Provinsi / Kab-Kota / Kecamatan), bukan nasional sekaligus.
 * - PSKE-71: Warna dan status wilayah dihitung dari rekap gudang unik yang melayani wilayah tersebut.
 * - PSKE-72: Seluruh query dilakukan secara batch (tanpa N+1) agar respons <= 2 detik p95.
 */
class LayananPetaChoropleth
{
    public const LEVEL_NAMA = [
        1 => 'Provinsi',
        2 => 'Kabupaten/Kota',
        3 => 'Kecamatan',
    ];

    /** Radius jangkauan bawaan (km) bila gudang belum mengisi radius_km (PSKE-145). */
    public const RADIUS_BAWAAN_KM = PemetaanGudangPeta::RADIUS_BAWAAN_KM;

    private LayananEstimasiStok $layananEstimasi;

    private PemetaanGudangPeta $pemetaanGudang;

    private AgregasiWilayahPeta $agregasiWilayah;

    public function __construct(
        LayananEstimasiStok $layananEstimasi,
        PemetaanGudangPeta $pemetaanGudang,
        AgregasiWilayahPeta $agregasiWilayah,
    ) {
        $this->layananEstimasi = $layananEstimasi;
        $this->pemetaanGudang = $pemetaanGudang;
        $this->agregasiWilayah = $agregasiWilayah;
    }

    /**
     * Ambil payload peta lengkap untuk tepat satu level dan induk tertentu.
     *
     * @return array<string, mixed>
     */
    public function ambilLevel(
        int $level = 1,
        ?string $kodeInduk = null,
        ?int $komoditasId = null,
        ?Carbon $tanggalAcuan = null,
    ): array {
        [$kodeInduk, $indukModel] = $this->validasiDanCariInduk($level, $kodeInduk);
        $acuan = $tanggalAcuan ?? Carbon::today();

        $daftarWilayah = Wilayah::query()
            ->where('level', $level)
            ->when($kodeInduk !== null, fn ($q) => $q->where('kode_induk', $kodeInduk))
            ->orderBy('nama')
            ->get(['kode', 'nama', 'level', 'kode_induk', 'jumlah_penduduk', 'lat', 'lng', 'is_contoh']);

        $meta = $this->siapkanMetaLevel($level, $kodeInduk, $indukModel, $komoditasId);
        if ($daftarWilayah->isEmpty()) {
            return $this->susunPayloadLevel($meta, [], []);
        }

        $konteks = $this->bangunKonteksAgregasi($meta, $daftarWilayah, $acuan);
        $hasilWilayah = $daftarWilayah
            ->map(fn (Wilayah $wilayah) => $this->agregasiWilayah->susunRingkasan($wilayah, $konteks))
            ->values()
            ->all();

        $daftarGudangPeta = $this->pemetaanGudang->susunSebaranGudang($konteks->gudangMap);

        return $this->susunPayloadLevel($meta, $daftarGudangPeta, $hasilWilayah);
    }

    /**
     * Cek aman apakah tabel wilayah tersedia dan berisi data (untuk rute beranda publik).
     */
    public function tersediaUntukBeranda(): bool
    {
        return Schema::hasTable('wilayah')
            && Schema::hasTable('gudang')
            && Schema::hasTable('stok')
            && Wilayah::where('level', 1)->exists();
    }

    /**
     * @return array<string, mixed>
     */
    private function siapkanMetaLevel(int $level, ?string $kodeInduk, ?Wilayah $indukModel, ?int $komoditasId): array
    {
        $daftarKomoditas = Komoditas::where('aktif', true)
            ->orderBy('nama')
            ->get(['id', 'nama', 'satuan', 'kebutuhan_per_kapita_harian']);

        return [
            'level' => $level,
            'kode_induk' => $kodeInduk,
            'induk_model' => $indukModel,
            'komoditas_id' => $komoditasId,
            'breadcrumbs' => $this->bangunBreadcrumbs($level, $indukModel),
            'daftar_komoditas' => $daftarKomoditas,
        ];
    }

    /**
     * @return array{0: ?string, 1: ?Wilayah}
     */
    private function validasiDanCariInduk(int $level, ?string $kodeInduk): array
    {
        if (! in_array($level, [1, 2, 3], true)) {
            throw new InvalidArgumentException('Level peta harus 1 (Provinsi), 2 (Kabupaten/Kota), atau 3 (Kecamatan).');
        }

        if ($level === 1) {
            return [null, null];
        }

        if ($kodeInduk === null || trim($kodeInduk) === '') {
            throw new InvalidArgumentException('kode_induk wajib diisi untuk level '.$level.'.');
        }

        $indukModel = Wilayah::where('kode', $kodeInduk)
            ->where('level', $level - 1)
            ->first();

        if (! $indukModel) {
            throw new InvalidArgumentException("Wilayah induk {$kodeInduk} untuk level {$level} tidak ditemukan.");
        }

        return [$kodeInduk, $indukModel];
    }

    /**
     * @param  array<string, mixed>  $meta
     * @param  Collection<int, Wilayah>  $daftarWilayah
     */
    private function bangunKonteksAgregasi(array $meta, Collection $daftarWilayah, Carbon $acuan): KonteksAgregasiPeta
    {
        $level = (int) $meta['level'];
        $kodeInduk = $meta['kode_induk'];
        /** @var ?Wilayah $indukModel */
        $indukModel = $meta['induk_model'];
        $komoditasId = $meta['komoditas_id'];

        $kodeList = $daftarWilayah->pluck('kode')->all();
        $jumlahAnakMap = $level < 3
            ? Wilayah::whereIn('kode_induk', $kodeList)
                ->selectRaw('kode_induk, COUNT(*) as total')
                ->groupBy('kode_induk')
                ->pluck('total', 'kode_induk')
                ->all()
            : [];

        $pemetaanGudang = $this->pemetaanGudang->petakanGudangUnikPerWilayah($level, $kodeInduk, $kodeList);
        $semuaGudangIds = collect($pemetaanGudang[0])
            ->flatMap(fn (array $ids) => $ids)
            ->unique()
            ->values()
            ->all();

        return new KonteksAgregasiPeta([
            'level' => $level,
            'label_induk' => $indukModel?->nama ?? 'Indonesia',
            'pemetaan_gudang' => $pemetaanGudang,
            'stok_mutasi' => $this->ambilStokDanMutasi($semuaGudangIds, $komoditasId, $acuan),
            'komoditas_teoretis' => $meta['daftar_komoditas']->filter(
                fn (Komoditas $komoditas): bool => $komoditas->kebutuhan_per_kapita_harian > 0
                    && ($komoditasId === null || (int) $komoditas->id === $komoditasId),
            ),
            'jumlah_anak_map' => $jumlahAnakMap,
            'acuan' => $acuan,
            'ambang' => AmbangStatus::aktif(),
        ]);
    }

    /**
     * @param  array<int, int>  $semuaGudangIds
     * @return array{0: Collection<int, Collection<int, Stok>>, 1: Collection<int, Collection<int, object>>}
     */
    private function ambilStokDanMutasi(array $semuaGudangIds, ?int $komoditasId, Carbon $acuan): array
    {
        if (empty($semuaGudangIds)) {
            return [collect(), collect()];
        }

        $stokQuery = Stok::query()
            ->whereIn('gudang_id', $semuaGudangIds)
            ->when($komoditasId !== null, fn ($q) => $q->where('komoditas_id', $komoditasId))
            ->with('komoditas:id,nama,satuan,kebutuhan_per_kapita_harian,aktif');

        $stokGrouped = $this->layananEstimasi
            ->denganTotalPeriode($stokQuery, $acuan)
            ->get()
            ->filter(fn (Stok $s) => $s->komoditas && ($komoditasId !== null || $s->komoditas->aktif))
            ->groupBy('gudang_id');

        $mutasiPerGudang = MutasiStok::query()
            ->join('stok', 'stok.id', '=', 'mutasi_stok.stok_id')
            ->join('komoditas', 'komoditas.id', '=', 'stok.komoditas_id')
            ->whereIn('stok.gudang_id', $semuaGudangIds)
            ->when($komoditasId !== null, fn ($q) => $q->where('stok.komoditas_id', $komoditasId))
            ->orderByDesc('mutasi_stok.waktu')
            ->limit(150)
            ->get([
                'stok.gudang_id',
                'mutasi_stok.jenis',
                'mutasi_stok.jumlah',
                'mutasi_stok.waktu',
                'komoditas.nama as nama_komoditas',
                'komoditas.satuan as satuan_komoditas',
            ])
            ->groupBy('gudang_id');

        return [$stokGrouped, $mutasiPerGudang];
    }

    /**
     * @param  array<string, mixed>  $meta
     * @param  array<int, array<string, mixed>>  $daftarGudangPeta
     * @param  array<int, array<string, mixed>>  $hasilWilayah
     * @return array<string, mixed>
     */
    private function susunPayloadLevel(array $meta, array $daftarGudangPeta, array $hasilWilayah): array
    {
        $level = (int) $meta['level'];
        $kodeInduk = $meta['kode_induk'];
        /** @var ?Wilayah $indukModel */
        $indukModel = $meta['induk_model'];
        $belumTercakup = collect($hasilWilayah)->where('belum_tercakup', true)->count();

        return [
            'level' => $level,
            'level_nama' => self::LEVEL_NAMA[$level],
            'kode_induk' => $kodeInduk,
            'induk' => $indukModel ? ['kode' => $indukModel->kode, 'nama' => $indukModel->nama] : null,
            'breadcrumbs' => $meta['breadcrumbs'],
            'komoditas_id' => $meta['komoditas_id'],
            'daftar_komoditas' => $meta['daftar_komoditas']->map->only(['id', 'nama', 'satuan'])->values()->all(),
            'periode_riwayat_hari' => LayananEstimasiStok::periodeRiwayat(),
            'geojson_url' => $this->urlGeoJson($level, $kodeInduk),
            'gudang' => $daftarGudangPeta,
            'ringkasan_cakupan' => [
                'jumlah_gudang' => count($daftarGudangPeta),
                'tercakup' => count($hasilWilayah) - $belumTercakup,
                'belum_tercakup' => $belumTercakup,
            ],
            'wilayah' => $hasilWilayah,
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function bangunBreadcrumbs(int $level, ?Wilayah $indukModel): array
    {
        $crumbs = [
            ['level' => 1, 'kode' => null, 'nama' => 'Indonesia'],
        ];

        if ($level === 2 && $indukModel) {
            $crumbs[] = ['level' => 2, 'kode' => $indukModel->kode, 'nama' => $indukModel->nama];
        } elseif ($level === 3 && $indukModel) {
            $provinsi = $indukModel->kode_induk
                ? Wilayah::where('kode', $indukModel->kode_induk)->first(['kode', 'nama'])
                : null;
            if ($provinsi) {
                $crumbs[] = ['level' => 2, 'kode' => $provinsi->kode, 'nama' => $provinsi->nama];
            }
            $crumbs[] = ['level' => 3, 'kode' => $indukModel->kode, 'nama' => $indukModel->nama];
        }

        return $crumbs;
    }

    private function urlGeoJson(int $level, ?string $kodeInduk): ?string
    {
        return match ($level) {
            1 => '/geojson/provinsi.json',
            2 => $kodeInduk ? "/geojson/kabupaten/{$kodeInduk}.json" : null,
            3 => $kodeInduk ? "/geojson/kecamatan/{$kodeInduk}.json" : null,
            default => null,
        };
    }
}
