<?php

namespace App\Services\Peta;

use App\Models\AmbangStatus;
use App\Models\Gudang;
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
    /**
     * @param  array<string, array<int, int>>  $gudangPerWilayah
     * @param  EloquentCollection<int, Gudang>  $gudangMap
     * @param  array<string, int>  $gudangUtamaKecamatan
     * @param  Collection<int, Collection<int, Stok>>  $stokGrouped
     * @param  Collection<int, Collection<int, object>>  $mutasiPerGudang
     * @param  array<string, int>  $jumlahAnakMap
     */
    public function __construct(
        public int $level,
        public string $labelInduk,
        public array $gudangPerWilayah,
        public EloquentCollection $gudangMap,
        public array $gudangUtamaKecamatan,
        public Collection $stokGrouped,
        public Collection $mutasiPerGudang,
        public array $jumlahAnakMap,
        public Carbon $acuan,
        public AmbangStatus $ambang,
    ) {}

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
     * @param  array<int, int>  $gudangIds
     * @return Collection<int, Stok>
     */
    public function stokUntukGudang(array $gudangIds): Collection
    {
        return collect($gudangIds)
            ->flatMap(fn (int $id) => $this->stokGrouped->get($id, collect()));
    }
}
