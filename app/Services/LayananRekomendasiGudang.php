<?php

namespace App\Services;

use App\Models\CakupanGudang;
use App\Models\Gudang;
use App\Models\Instansi;
use App\Models\Wilayah;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class LayananRekomendasiGudang
{
    public const CAKUPAN_UTAMA = 'UTAMA';

    public const CAKUPAN_PENDUKUNG = 'PENDUKUNG';

    public function __construct(protected readonly LayananStok $layananStok = new LayananStok) {}

    /**
     * Petakan wilayah tujuan (kecamatan atau desa/kelurahan) ke kode kecamatan (level 3).
     * Mengembalikan null jika wilayah tidak ditemukan atau berada di atas tingkat kecamatan.
     */
    public function resolusiKodeKecamatan(Wilayah|string $wilayahTujuan): ?string
    {
        $wilayah = $wilayahTujuan instanceof Wilayah
            ? $wilayahTujuan
            : $this->cariWilayah($wilayahTujuan);

        if ($wilayah === null) {
            return null;
        }

        if ((int) $wilayah->level === 3) {
            return $wilayah->kode;
        }

        if ((int) $wilayah->level === 4) {
            return $wilayah->kode_induk ?: Wilayah::indukDariKode($wilayah->kode);
        }

        return null;
    }

    /**
     * Ambil daftar kandidat gudang aktif yang mencakup kecamatan tujuan,
     * dengan urutan memprioritaskan gudang utama terlebih dahulu.
     *
     * @return Collection<int, array{
     *     gudang: Gudang,
     *     gudang_id: int,
     *     nama_gudang: string,
     *     instansi_id: int,
     *     kode_kecamatan: string,
     *     is_utama: bool,
     *     status_cakupan: string
     * }>
     */
    public function ambilKandidatGudangCakupan(
        Wilayah|string $wilayahTujuan,
        Instansi|int|null $instansi = null,
    ): Collection {
        $kodeKecamatan = $this->resolusiKodeKecamatan($wilayahTujuan);
        if ($kodeKecamatan === null) {
            return collect();
        }

        $instansiId = $instansi instanceof Instansi ? $instansi->id : $instansi;

        return CakupanGudang::query()
            ->with('gudang')
            ->where('kode_kecamatan', $kodeKecamatan)
            ->whereHas('gudang', function (Builder $query) use ($instansiId): void {
                $query->where('aktif', true);

                if ($instansiId !== null) {
                    $query->where('instansi_id', $instansiId);
                }
            })
            ->get()
            ->sortBy([
                fn (CakupanGudang $a, CakupanGudang $b): int => ((int) $b->is_utama) <=> ((int) $a->is_utama),
                fn (CakupanGudang $a, CakupanGudang $b): int => strcmp((string) $a->gudang?->nama, (string) $b->gudang?->nama),
                fn (CakupanGudang $a, CakupanGudang $b): int => (int) $a->gudang_id <=> (int) $b->gudang_id,
            ])
            ->values()
            ->map(function (CakupanGudang $cakupan) use ($kodeKecamatan): array {
                /** @var Gudang $gudang */
                $gudang = $cakupan->gudang;
                $isUtama = (bool) $cakupan->is_utama;

                return [
                    'gudang' => $gudang,
                    'gudang_id' => (int) $gudang->id,
                    'nama_gudang' => (string) $gudang->nama,
                    'instansi_id' => (int) $gudang->instansi_id,
                    'kode_kecamatan' => $kodeKecamatan,
                    'is_utama' => $isUtama,
                    'status_cakupan' => $isUtama ? self::CAKUPAN_UTAMA : self::CAKUPAN_PENDUKUNG,
                ];
            });
    }

    private function cariWilayah(string $kodeWilayah): ?Wilayah
    {
        $kode = trim($kodeWilayah);
        if ($kode === '') {
            return null;
        }

        return Wilayah::find($kode);
    }
}
