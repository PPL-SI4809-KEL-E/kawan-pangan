<?php

namespace App\Services\Peta;

use App\Models\AmbangStatus;
use App\Models\Gudang;
use App\Models\Komoditas;
use App\Models\Stok;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Objek konteks agregasi satu level peta choropleth (Introduce Parameter Object).
 * Menyatukan data batch per level agar penyusunan ringkasan wilayah tidak membawa banyak parameter.
 */
final readonly class KonteksAgregasiPeta
{
    public int $level;

    public string $labelInduk;

    /** @var array<string, array<int, int>> */
    public array $gudangPerWilayah;

    /** @var EloquentCollection<int, Gudang> */
    public EloquentCollection $gudangMap;

    /** @var array<string, int> */
    public array $gudangUtamaKecamatan;

    /** @var Collection<int, Collection<int, Stok>> */
    public Collection $stokGrouped;

    /** @var Collection<int, Collection<int, object>> */
    public Collection $mutasiPerGudang;

    /** @var Collection<int, Komoditas> */
    public Collection $komoditasTeoretis;

    /** @var array<int, int> */
    public array $pendudukPerGudang;

    /** @var array<string, int> */
    public array $jumlahAnakMap;

    /** @var array<string, array{status: string, jumlah_aktif: int, jumlah_kritis: int, urgensi_tertinggi: ?string, kebutuhan_laporan: float}> */
    public array $laporanPerWilayah;

    public Carbon $acuan;

    public AmbangStatus $ambang;

    /**
     * @param  array{
     *     level: int,
     *     label_induk: string,
     *     pemetaan_gudang: array{0: array<string, array<int, int>>, 1: EloquentCollection<int, Gudang>, 2: array<string, int>},
     *     stok_mutasi: array{0: Collection<int, Collection<int, Stok>>, 1: Collection<int, Collection<int, object>>},
     *     komoditas_teoretis: Collection<int, Komoditas>,
     *     penduduk_per_gudang: array<int, int>,
     *     jumlah_anak_map: array<string, int>,
     *     laporan_per_wilayah?: array<string, array{status: string, jumlah_aktif: int, jumlah_kritis: int, urgensi_tertinggi: ?string, kebutuhan_laporan: float}>,
     *     acuan: Carbon,
     *     ambang: AmbangStatus,
     * }  $data
     */
    public function __construct(array $data)
    {
        $this->level = $data['level'];
        $this->labelInduk = $data['label_induk'];
        [$this->gudangPerWilayah, $this->gudangMap, $this->gudangUtamaKecamatan] = $data['pemetaan_gudang'];
        [$this->stokGrouped, $this->mutasiPerGudang] = $data['stok_mutasi'];
        $this->komoditasTeoretis = $data['komoditas_teoretis'];
        $this->pendudukPerGudang = $data['penduduk_per_gudang'];
        $this->jumlahAnakMap = $data['jumlah_anak_map'];
        $this->laporanPerWilayah = $data['laporan_per_wilayah'] ?? [];
        $this->acuan = $data['acuan'];
        $this->ambang = $data['ambang'];
    }

    /**
     * @return array<int, int>
     */
    public function gudangIdsUntuk(string $kodeWilayah): array
    {
        return $this->gudangPerWilayah[$kodeWilayah] ?? [];
    }

    public function jumlahAnakUntuk(string $kodeWilayah): int
    {
        return (int) ($this->jumlahAnakMap[$kodeWilayah] ?? 0);
    }

    /**
     * @return array{status: string, jumlah_aktif: int, jumlah_kritis: int, urgensi_tertinggi: ?string, kebutuhan_laporan: float}
     */
    public function laporanUntuk(string $kodeWilayah): array
    {
        return $this->laporanPerWilayah[$kodeWilayah] ?? [
            'status' => 'netral',
            'jumlah_aktif' => 0,
            'jumlah_kritis' => 0,
            'urgensi_tertinggi' => null,
            'kebutuhan_laporan' => 0.0,
        ];
    }

    /**
     * @param  array<int, int>  $gudangIds
     * @return Collection<int, Stok>
     */
    public function stokUntukGudang(array $gudangIds): Collection
    {
        return collect($gudangIds)
            ->flatMap(fn (int $id) => $this->stokGrouped->get($id, collect()));
    }
}
