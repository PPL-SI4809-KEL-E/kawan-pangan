<?php

namespace App\Services\Peta;

use App\Models\AmbangStatus;
use App\Models\Komoditas;
use App\Models\Laporan;
use App\Models\Stok;
use App\Models\Wilayah;
use App\Services\LayananEstimasiStok;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Penyedia data titik koordinat desa/kelurahan (level 4) beserta ringkasan
 * indikator stok, kebutuhan, dan laporan untuk marker peta publik.
 */
class LayananMarkerDesaPeta
{
    /** Status laporan yang dihitung sebagai laporan kebutuhan aktif di peta. */
    public const STATUS_LAPORAN_AKTIF = [
        Laporan::STATUS_DIAJUKAN,
        Laporan::STATUS_DIVERIFIKASI,
        Laporan::STATUS_DITERIMA_SEBAGIAN,
    ];

    private const PRIORITAS_STATUS = [
        'kritis' => 4,
        'waspada' => 3,
        'aman' => 2,
        'netral' => 1,
    ];

    private const PRIORITAS_URGENSI = [
        'DARURAT' => 4,
        'TINGGI' => 3,
        'SEDANG' => 2,
        'RENDAH' => 1,
    ];

    public function __construct(
        private readonly LayananEstimasiStok $layananEstimasi,
        private readonly PemetaanGudangPeta $pemetaanGudang,
    ) {}

    /**
     * Ambil daftar marker desa yang memiliki koordinat valid beserta daftar kecamatan untuk filter.
     *
     * @return array<string, mixed>
     */
    public function ambilMarkerDesa(
        ?string $kodeKecamatan = null,
        ?string $kodeInduk = null,
        ?int $komoditasId = null,
        ?Carbon $tanggalAcuan = null,
    ): array {
        $kodeKecamatan = $this->normalisasiKode($kodeKecamatan);
        $kodeInduk = $this->normalisasiKode($kodeInduk);

        $daftarWilayahDesa = $this->ambilWilayahDesaBerkoordinat($kodeKecamatan, $kodeInduk);
        $daftarKecamatan = $this->ambilDaftarKecamatan($kodeInduk, $kodeKecamatan);

        if ($daftarWilayahDesa->isEmpty()) {
            return [
                'kode_kecamatan' => $kodeKecamatan,
                'kode_induk' => $kodeInduk,
                'komoditas_id' => $komoditasId,
                'total_desa' => 0,
                'daftar_kecamatan' => $daftarKecamatan,
                'desa' => [],
            ];
        }

        $acuan = $tanggalAcuan ?? Carbon::today();
        $ambang = AmbangStatus::aktif();
        $kodeKecamatanUnik = $daftarWilayahDesa->pluck('kode_induk')->filter()->unique()->values()->all();
        [$ringkasanStokKecamatan, $stokPerKecamatan, $pendudukPerGudang] = $this->hitungRingkasanStokPerKecamatan(
            $kodeKecamatanUnik,
            $komoditasId,
            $acuan,
            $ambang,
        );

        $perKapitaKomoditas = $this->ambilPerKapitaKomoditas($komoditasId);
        $konteks = [
            'nama_kecamatan' => Wilayah::query()->whereIn('kode', $kodeKecamatanUnik)->pluck('nama', 'kode')->all(),
            'stok_kecamatan' => $ringkasanStokKecamatan,
            'baris_stok' => $stokPerKecamatan,
            'penduduk_gudang' => $pendudukPerGudang,
            'per_kapita' => $perKapitaKomoditas,
            'satuan' => Komoditas::query()->whereKey(array_keys($perKapitaKomoditas))->pluck('satuan', 'id')->all(),
            'laporan_desa' => $this->hitungRingkasanLaporanPerDesa($daftarWilayahDesa->pluck('kode')->all(), $komoditasId),
            'ambang' => $ambang,
        ];

        $daftarDesa = $daftarWilayahDesa
            ->map(fn (Wilayah $desa): array => $this->susunItemDesa($desa, $konteks))
            ->values()
            ->all();

        return [
            'kode_kecamatan' => $kodeKecamatan,
            'kode_induk' => $kodeInduk,
            'komoditas_id' => $komoditasId,
            'total_desa' => count($daftarDesa),
            'daftar_kecamatan' => $daftarKecamatan,
            'desa' => $daftarDesa,
        ];
    }

    /**
     * Validasi filter kecamatan/induk lalu ambil daftar wilayah desa (level 4) yang berkoordinat.
     *
     * @return Collection<int, Wilayah>
     */
    private function ambilWilayahDesaBerkoordinat(?string $kodeKecamatan, ?string $kodeInduk): Collection
    {
        if ($kodeKecamatan !== null && ! Wilayah::where('kode', $kodeKecamatan)->where('level', 3)->exists()) {
            throw new InvalidArgumentException("Kecamatan {$kodeKecamatan} tidak ditemukan.");
        }

        if ($kodeInduk !== null && ! Wilayah::where('kode', $kodeInduk)->whereIn('level', [1, 2, 3])->exists()) {
            throw new InvalidArgumentException("Wilayah induk {$kodeInduk} tidak ditemukan.");
        }

        return Wilayah::query()
            ->where('level', 4)
            ->whereNotNull('lat')
            ->whereNotNull('lng')
            ->when($kodeKecamatan !== null, fn ($q) => $q->where('kode_induk', $kodeKecamatan))
            ->when($kodeKecamatan === null && $kodeInduk !== null, function ($q) use ($kodeInduk): void {
                if (Wilayah::levelDariKode($kodeInduk) === 3) {
                    $q->where('kode_induk', $kodeInduk);
                } else {
                    $q->where('kode', 'like', $kodeInduk.'.%');
                }
            })
            ->orderBy('nama')
            ->get(['kode', 'nama', 'kode_induk', 'jumlah_penduduk', 'lat', 'lng', 'is_contoh']);
    }

    /**
     * Susun payload satu titik marker desa beserta ketiga indikatornya.
     *
     * @param  array<string, mixed>  $konteks
     * @return array<string, mixed>
     */
    private function susunItemDesa(Wilayah $desa, array $konteks): array
    {
        $kodeKec = (string) $desa->kode_induk;
        $stokKec = $konteks['stok_kecamatan'][$kodeKec] ?? [
            'status' => 'netral',
            'hari' => null,
            'stok_kg' => 0.0,
            'rekap_satuan' => [],
            'jumlah_gudang' => 0,
        ];

        $penduduk = $desa->jumlah_penduduk !== null ? (int) $desa->jumlah_penduduk : null;
        $laporanDesa = $konteks['laporan_desa'][$desa->kode] ?? [
            'status' => 'netral',
            'jumlah_aktif' => 0,
            'jumlah_kritis' => 0,
            'urgensi_tertinggi' => null,
            'kebutuhan_laporan' => 0.0,
        ];

        $bagianStok = $this->hitungBagianStokDesa(
            $konteks['baris_stok'][$kodeKec] ?? collect(),
            (int) $penduduk,
            $konteks['penduduk_gudang'],
        );

        $indikatorKebutuhan = $this->susunIndikatorKebutuhan(
            $penduduk,
            $bagianStok,
            (float) array_sum(array_column($stokKec['rekap_satuan'], 'stok_tersedia')),
            (float) $laporanDesa['kebutuhan_laporan'],
            $konteks,
        );

        return [
            'id' => $desa->kode,
            'kode_wilayah' => $desa->kode,
            'nama' => $desa->nama,
            'kode_kecamatan' => $kodeKec,
            'nama_kecamatan' => $konteks['nama_kecamatan'][$kodeKec] ?? $kodeKec,
            'lat' => (float) $desa->lat,
            'lng' => (float) $desa->lng,
            'jumlah_penduduk' => $penduduk,
            'is_contoh' => (bool) $desa->is_contoh,
            'status' => $stokKec['status'],
            'indikator_stok' => $stokKec,
            'indikator_kebutuhan' => $indikatorKebutuhan,
            'indikator_laporan' => [
                'status' => $laporanDesa['status'],
                'jumlah_aktif' => $laporanDesa['jumlah_aktif'],
                'jumlah_kritis' => $laporanDesa['jumlah_kritis'],
                'urgensi_tertinggi' => $laporanDesa['urgensi_tertinggi'],
            ],
        ];
    }

    /**
     * Ambil daftar kecamatan yang memiliki desa berkoordinat pada cakupan induk terkait.
     *
     * @return list<array{kode: string, nama: string, kode_induk: ?string, jumlah_desa: int}>
     */
    private function ambilDaftarKecamatan(?string $kodeInduk, ?string $kodeKecamatan): array
    {
        $hitungDesaPerKecamatan = Wilayah::query()
            ->where('level', 4)
            ->whereNotNull('lat')
            ->whereNotNull('lng')
            ->when($kodeInduk !== null, function ($q) use ($kodeInduk): void {
                if (Wilayah::levelDariKode($kodeInduk) === 3) {
                    $q->where('kode_induk', $kodeInduk);
                } else {
                    $q->where('kode', 'like', $kodeInduk.'.%');
                }
            })
            ->selectRaw('kode_induk, COUNT(*) as total')
            ->groupBy('kode_induk')
            ->pluck('total', 'kode_induk')
            ->all();

        $kodeKandidat = array_keys($hitungDesaPerKecamatan);
        if ($kodeKecamatan !== null && ! in_array($kodeKecamatan, $kodeKandidat, true)) {
            $kodeKandidat[] = $kodeKecamatan;
        }

        if ($kodeKandidat === []) {
            return [];
        }

        return Wilayah::query()
            ->where('level', 3)
            ->whereIn('kode', $kodeKandidat)
            ->orderBy('nama')
            ->get(['kode', 'nama', 'kode_induk'])
            ->map(fn (Wilayah $kec): array => [
                'kode' => $kec->kode,
                'nama' => $kec->nama,
                'kode_induk' => $kec->kode_induk,
                'jumlah_desa' => (int) ($hitungDesaPerKecamatan[$kec->kode] ?? 0),
            ])
            ->values()
            ->all();
    }

    /**
     * Hitung ringkasan status stok kecamatan induk untuk seluruh desa secara batch,
     * beserta baris stok per kecamatan dan penduduk terlayani per gudang untuk indikator kebutuhan.
     *
     * @param  list<string>  $kodeKecamatanList
     * @return array{
     *     0: array<string, array{status: string, hari: ?float, stok_kg: float, rekap_satuan: list<array{satuan: string, stok_tersedia: float}>, jumlah_gudang: int}>,
     *     1: array<string, Collection<int, Stok>>,
     *     2: array<int, int>,
     * }
     */
    private function hitungRingkasanStokPerKecamatan(
        array $kodeKecamatanList,
        ?int $komoditasId,
        Carbon $acuan,
        AmbangStatus $ambang,
    ): array {
        if ($kodeKecamatanList === []) {
            return [[], [], []];
        }

        [$gudangPerKecamatan, $gudangMap] = $this->pemetaanGudang->petakanGudangUnikPerWilayah(3, null, $kodeKecamatanList);
        $semuaGudangIds = collect($gudangPerKecamatan)
            ->flatMap(fn (array $ids) => $ids)
            ->unique()
            ->values()
            ->all();

        $stokGrouped = $semuaGudangIds === []
            ? collect()
            : $this->layananEstimasi
                ->denganTotalPeriode(
                    Stok::query()
                        ->whereIn('gudang_id', $semuaGudangIds)
                        ->when($komoditasId !== null, fn ($q) => $q->where('komoditas_id', $komoditasId))
                        ->with('komoditas:id,nama,satuan,aktif'),
                    $acuan,
                )
                ->get()
                ->filter(fn (Stok $s) => $s->komoditas && ($komoditasId !== null || $s->komoditas->aktif))
                ->groupBy('gudang_id');

        $hasil = [];
        $stokPerKecamatan = [];
        foreach ($kodeKecamatanList as $kodeKec) {
            $gudangIds = $gudangPerKecamatan[$kodeKec] ?? [];
            $stokWilayah = collect($gudangIds)
                ->flatMap(fn (int $id) => $stokGrouped->get($id, collect()));
            $stokPerKecamatan[$kodeKec] = $stokWilayah;

            $statusTerburuk = 'netral';
            $skorTerburuk = self::PRIORITAS_STATUS['netral'];
            $hariMinimum = null;
            $rekapSatuan = [];

            foreach ($stokWilayah->groupBy('komoditas_id') as $group) {
                $ringkas = $this->layananEstimasi->ringkas($group, $acuan, $ambang);
                $status = $this->normalisasiStatusStok($ringkas['status']);
                $skor = self::PRIORITAS_STATUS[$status] ?? 1;

                if ($skor > $skorTerburuk) {
                    $skorTerburuk = $skor;
                    $statusTerburuk = $status;
                }

                if ($ringkas['hari'] !== null && is_finite($ringkas['hari'])) {
                    $hariMinimum = $hariMinimum === null
                        ? (float) $ringkas['hari']
                        : min($hariMinimum, (float) $ringkas['hari']);
                }

                $satuan = $group->first()->komoditas->satuan;
                $kunciSatuan = mb_strtolower(trim($satuan), 'UTF-8');
                $rekapSatuan[$kunciSatuan] ??= ['satuan' => $satuan, 'stok_tersedia' => 0.0];
                $rekapSatuan[$kunciSatuan]['stok_tersedia'] += (float) $ringkas['stok_tersedia'];
            }

            $hasil[$kodeKec] = [
                'status' => $statusTerburuk,
                'hari' => $hariMinimum !== null ? round($hariMinimum, 1) : null,
                'stok_kg' => round($rekapSatuan['kg']['stok_tersedia'] ?? 0.0, 2),
                'rekap_satuan' => array_map(fn (array $r): array => [
                    'satuan' => $r['satuan'],
                    'stok_tersedia' => round($r['stok_tersedia'], 2),
                ], array_values($rekapSatuan)),
                'jumlah_gudang' => count($gudangIds),
            ];
        }

        return [
            $hasil,
            $stokPerKecamatan,
            $this->pemetaanGudang->pendudukTerlayaniPerGudang(3, $gudangMap->only($semuaGudangIds)),
        ];
    }

    /**
     * Bagian stok desa per komoditas dari gudang yang melayani kecamatannya.
     *
     * @param  Collection<int, Stok>  $stokKecamatan
     * @param  array<int, int>  $pendudukPerGudang
     * @return array<int, ?float>
     */
    private function hitungBagianStokDesa(Collection $stokKecamatan, int $penduduk, array $pendudukPerGudang): array
    {
        return $stokKecamatan
            ->groupBy('komoditas_id')
            ->map(fn (Collection $group): ?float => $this->pemetaanGudang->bagianStokWilayah($group, $penduduk, $pendudukPerGudang))
            ->all();
    }

    /**
     * Ambil kebutuhan per kapita harian per komoditas (komoditas aktif atau komoditas terpilih).
     *
     * @return array<int, float>
     */
    private function ambilPerKapitaKomoditas(?int $komoditasId): array
    {
        return Komoditas::query()
            ->when(
                $komoditasId !== null,
                fn ($q) => $q->whereKey($komoditasId),
                fn ($q) => $q->where('aktif', true),
            )
            ->where('kebutuhan_per_kapita_harian', '>', 0)
            ->pluck('kebutuhan_per_kapita_harian', 'id')
            ->map(fn ($nilai): float => (float) $nilai)
            ->all();
    }

    /**
     * Hitung ringkasan laporan aktif dan total kebutuhan laporan per kode desa secara batch.
     *
     * @param  list<string>  $kodeDesaList
     * @return array<string, array{status: string, jumlah_aktif: int, jumlah_kritis: int, urgensi_tertinggi: ?string, kebutuhan_laporan: float}>
     */
    private function hitungRingkasanLaporanPerDesa(array $kodeDesaList, ?int $komoditasId): array
    {
        if ($kodeDesaList === []) {
            return [];
        }

        $laporanList = Laporan::query()
            ->whereIn('kode_wilayah', $kodeDesaList)
            ->whereIn('status', self::STATUS_LAPORAN_AKTIF)
            ->get(['id', 'kode_wilayah', 'urgensi']);

        if ($laporanList->isEmpty()) {
            return [];
        }

        $kebutuhanPerLaporan = DB::table('detail_laporan')
            ->whereIn('laporan_id', $laporanList->pluck('id')->all())
            ->when($komoditasId !== null, fn ($q) => $q->where('komoditas_id', $komoditasId))
            ->selectRaw('laporan_id, SUM(jumlah_dibutuhkan) as total')
            ->groupBy('laporan_id')
            ->pluck('total', 'laporan_id')
            ->all();

        $hasil = [];
        foreach ($laporanList->groupBy('kode_wilayah') as $kodeDesa => $kelompok) {
            /** @var Collection<int, Laporan> $kelompok */
            $jumlahAktif = $kelompok->count();
            $jumlahKritis = $kelompok->filter(
                fn (Laporan $l) => in_array(strtoupper((string) $l->urgensi), ['DARURAT', 'TINGGI'], true),
            )->count();

            $urgensiTertinggi = null;
            $skorUrgensi = 0;
            $totalKebutuhan = 0.0;

            foreach ($kelompok as $lap) {
                $urg = strtoupper((string) $lap->urgensi);
                $skor = self::PRIORITAS_URGENSI[$urg] ?? 1;
                if ($skor > $skorUrgensi) {
                    $skorUrgensi = $skor;
                    $urgensiTertinggi = $urg;
                }
                $totalKebutuhan += (float) ($kebutuhanPerLaporan[$lap->id] ?? 0);
            }

            $statusLaporan = match ($urgensiTertinggi) {
                'DARURAT', 'TINGGI' => 'kritis',
                'SEDANG' => 'waspada',
                'RENDAH' => 'aman',
                default => 'netral',
            };

            $hasil[(string) $kodeDesa] = [
                'status' => $statusLaporan,
                'jumlah_aktif' => $jumlahAktif,
                'jumlah_kritis' => $jumlahKritis,
                'urgensi_tertinggi' => $urgensiTertinggi,
                'kebutuhan_laporan' => round($totalKebutuhan, 2),
            ];
        }

        return $hasil;
    }

    /**
     * Susun ringkasan indikator kebutuhan pangan desa dari kebutuhan harian penduduk & laporan aktif.
     * Statusnya mengikuti komoditas dengan ketahanan terpendek, sama seperti indikator kecamatan.
     *
     * @param  array<int, ?float>  $bagianStok
     * @param  array<string, mixed>  $konteks
     * @return array{status: string, kebutuhan_harian: ?float, rekap_kebutuhan: list<array{satuan: string, kebutuhan_harian: float}>, kebutuhan_laporan: float, hari_teoretis: ?float}
     */
    private function susunIndikatorKebutuhan(
        ?int $penduduk,
        array $bagianStok,
        float $stokTersediaKecamatan,
        float $kebutuhanLaporan,
        array $konteks,
    ): array {
        $perKapitaKomoditas = $konteks['per_kapita'];
        $satuanKomoditas = $konteks['satuan'];
        /** @var AmbangStatus $ambang */
        $ambang = $konteks['ambang'];
        $rekapKebutuhan = [];
        $hariTeoretis = null;

        if ($penduduk !== null && $penduduk > 0) {
            foreach ($perKapitaKomoditas as $komoditasId => $perKapita) {
                $kebutuhan = $penduduk * $perKapita;
                $satuan = $satuanKomoditas[$komoditasId] ?? 'kg';
                $kunciSatuan = mb_strtolower(trim($satuan), 'UTF-8');
                $rekapKebutuhan[$kunciSatuan] ??= ['satuan' => $satuan, 'kebutuhan_harian' => 0.0];
                $rekapKebutuhan[$kunciSatuan]['kebutuhan_harian'] += $kebutuhan;

                if (isset($bagianStok[$komoditasId])) {
                    $hari = $this->layananEstimasi->hitungKetahanan($bagianStok[$komoditasId], $kebutuhan);
                    $hariTeoretis = $hariTeoretis === null ? $hari : min($hariTeoretis, $hari);
                }
            }
        }

        $status = match (true) {
            $hariTeoretis !== null => $this->normalisasiStatusStok($this->layananEstimasi->tentukanStatus($hariTeoretis, $ambang)),
            $kebutuhanLaporan > $stokTersediaKecamatan => 'kritis',
            $kebutuhanLaporan > 0.0 => 'waspada',
            default => 'netral',
        };

        return [
            'status' => $status,
            'kebutuhan_harian' => isset($rekapKebutuhan['kg']) ? round($rekapKebutuhan['kg']['kebutuhan_harian'], 2) : null,
            'rekap_kebutuhan' => array_map(fn (array $r): array => [
                'satuan' => $r['satuan'],
                'kebutuhan_harian' => round($r['kebutuhan_harian'], 2),
            ], array_values($rekapKebutuhan)),
            'kebutuhan_laporan' => round($kebutuhanLaporan, 2),
            'hari_teoretis' => $hariTeoretis === null ? null : round($hariTeoretis, 1),
        ];
    }

    private function normalisasiStatusStok(string $status): string
    {
        return match ($status) {
            LayananEstimasiStok::STATUS_KRITIS => 'kritis',
            LayananEstimasiStok::STATUS_WASPADA => 'waspada',
            LayananEstimasiStok::STATUS_AMAN => 'aman',
            default => 'netral',
        };
    }

    private function normalisasiKode(?string $kode): ?string
    {
        if ($kode === null) {
            return null;
        }

        $bersih = trim($kode);

        return $bersih === '' ? null : $bersih;
    }
}
