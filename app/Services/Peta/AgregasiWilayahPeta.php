<?php

namespace App\Services\Peta;

use App\Models\AmbangStatus;
use App\Models\Komoditas;
use App\Models\MutasiStok;
use App\Models\Stok;
use App\Models\Wilayah;
use App\Services\LayananEstimasiStok;
use App\Support\AngkaIndonesia;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Penyusun ringkasan stok, status, skenario teoretis, dan aktivitas mutasi per wilayah pada peta.
 */
class AgregasiWilayahPeta
{
    private const PRIORITAS_STATUS = [
        'kritis' => 5,
        'waspada' => 4,
        'aman' => 3,
        'riwayat_kurang' => 2,
        'tanpa_data' => 1,
    ];

    private readonly LayananEstimasiStok $layananEstimasi;

    private readonly PemetaanGudangPeta $pemetaanGudang;

    public function __construct(
        LayananEstimasiStok $layananEstimasi,
        PemetaanGudangPeta $pemetaanGudang,
    ) {
        $this->layananEstimasi = $layananEstimasi;
        $this->pemetaanGudang = $pemetaanGudang;
    }

    /**
     * @return array<string, mixed>
     */
    public function susunRingkasan(Wilayah $wilayah, KonteksAgregasiPeta $konteks): array
    {
        $gudangIds = $konteks->gudangIdsUntuk($wilayah->kode);
        $jumlahPenduduk = $wilayah->jumlah_penduduk !== null ? (int) $wilayah->jumlah_penduduk : null;
        $agregat = $this->agregasiKomoditas($konteks->stokUntukGudang($gudangIds), $jumlahPenduduk, $konteks);

        $jumlahGudang = count($gudangIds);
        $jumlahGudangLengkap = $this->pemetaanGudang->hitungJumlahGudangLengkap($gudangIds, $konteks->stokGrouped, $konteks->acuan);
        $teksKelengkapan = $jumlahGudang > 0
            ? "{$jumlahGudangLengkap} dari {$jumlahGudang} gudang lengkap"
            : 'Belum ada gudang melayani';

        $rekapSatuanList = $this->formatRekapSatuan($agregat['rekap_satuan']);
        $rekapKg = $agregat['rekap_satuan']['kg'] ?? null;
        $jumlahAnak = $konteks->jumlahAnakUntuk($wilayah->kode);
        $stokKg = $rekapKg !== null ? round($rekapKg['stok_tersedia'], 2) : 0.0;
        $laporanWilayah = $konteks->laporanUntuk($wilayah->kode);
        $indikatorKebutuhan = $this->susunRingkasanIndikatorKebutuhan(
            $agregat['teoretis'],
            $stokKg,
            (float) $laporanWilayah['kebutuhan_laporan'],
        );
        $statusStokIndikator = in_array($agregat['status'], ['kritis', 'waspada', 'aman'], true)
            ? $agregat['status']
            : 'netral';

        return [
            'id' => $wilayah->kode,
            'kode_wilayah' => $wilayah->kode,
            'nama' => $wilayah->nama,
            'kode_induk' => $wilayah->kode_induk,
            'level' => (int) $wilayah->level,
            'kota' => $konteks->level === 1 ? 'Provinsi' : $konteks->labelInduk,
            'jumlah_penduduk' => $jumlahPenduduk,
            'lat' => $wilayah->lat !== null ? (float) $wilayah->lat : null,
            'lng' => $wilayah->lng !== null ? (float) $wilayah->lng : null,
            'status' => $agregat['status'],
            'hari' => $agregat['hari_minimum'] !== null ? round($agregat['hari_minimum'], 1) : null,
            'stok_kg' => $stokKg,
            'stok_fisik_kg' => $rekapKg !== null ? round($rekapKg['stok_fisik'], 2) : 0.0,
            'cadangan_kg' => $rekapKg !== null ? round($rekapKg['cadangan_aktif'], 2) : 0.0,
            'indikator_stok' => [
                'status' => $statusStokIndikator,
                'hari' => $agregat['hari_minimum'] !== null ? round($agregat['hari_minimum'], 1) : null,
                'stok_kg' => $stokKg,
            ],
            'indikator_kebutuhan' => $indikatorKebutuhan,
            'indikator_laporan' => [
                'status' => $laporanWilayah['status'],
                'jumlah_aktif' => $laporanWilayah['jumlah_aktif'],
                'jumlah_kritis' => $laporanWilayah['jumlah_kritis'],
                'urgensi_tertinggi' => $laporanWilayah['urgensi_tertinggi'],
            ],
            'rekap_satuan' => $rekapSatuanList,
            'jumlah_gudang' => $jumlahGudang,
            'belum_tercakup' => $jumlahGudang === 0,
            'jumlah_gudang_lengkap' => $jumlahGudangLengkap,
            'kelengkapan_gudang' => [
                'lengkap' => $jumlahGudangLengkap,
                'total' => $jumlahGudang,
                'teks' => $teksKelengkapan,
            ],
            'gudang' => $this->pemetaanGudang->labelGudangWilayah($wilayah, $gudangIds, $konteks),
            'jumlah_anak' => $jumlahAnak,
            'bisa_drill_down' => $konteks->level < 3 && $jumlahAnak > 0,
            'is_contoh' => (bool) $wilayah->is_contoh,
            'diperbarui' => $agregat['terakhir_diperbarui']?->toIso8601String(),
            'komoditas' => $agregat['komoditas'],
            'skenario_teoretis' => [
                'label' => 'Skenario kebutuhan teoretis',
                'keterangan' => 'Dihitung dari jumlah penduduk × kebutuhan per kapita harian (terpisah dari realisasi penyaluran gudang). Stok gudang dibagi menurut penduduk semua wilayah yang dilayaninya.',
                'jumlah_penduduk' => $jumlahPenduduk,
                'komoditas' => $agregat['teoretis'],
            ],
            'aktivitas' => $this->formatAktivitas($gudangIds, $konteks->mutasiPerGudang),
        ];
    }

    /**
     * @param  Collection<int, Stok>  $stokWilayah
     * @return array{
     *     status: string,
     *     hari_minimum: ?float,
     *     terakhir_diperbarui: ?Carbon,
     *     rekap_satuan: array<string, array<string, mixed>>,
     *     komoditas: array<int, array<string, mixed>>,
     *     teoretis: array<int, array<string, mixed>>,
     * }
     */
    private function agregasiKomoditas(Collection $stokWilayah, ?int $jumlahPenduduk, KonteksAgregasiPeta $konteks): array
    {
        $ringkasanKomoditas = [];
        $rekapSatuan = [];
        $teoretisKomoditas = [];
        $statusTerburuk = 'tanpa_data';
        $skorTerburuk = self::PRIORITAS_STATUS['tanpa_data'];
        $hariMinimum = null;
        $terakhirDiperbarui = null;

        foreach ($stokWilayah->groupBy('komoditas_id') as $group) {
            /** @var Stok $contoh */
            $contoh = $group->first();
            $ringkas = $this->layananEstimasi->ringkas($group, $konteks->acuan, $konteks->ambang);
            $status = $this->normalisasiStatus($ringkas['status']);

            $skor = self::PRIORITAS_STATUS[$status] ?? 1;
            if ($skor > $skorTerburuk) {
                $skorTerburuk = $skor;
                $statusTerburuk = $status;
            }

            if ($ringkas['hari'] !== null && is_finite($ringkas['hari'])) {
                $hariMinimum = $hariMinimum === null ? (float) $ringkas['hari'] : min($hariMinimum, (float) $ringkas['hari']);
            }

            $satuanAsli = $contoh->komoditas->satuan;
            $kunciSatuan = mb_strtolower(trim($satuanAsli), 'UTF-8');
            $rekapSatuan[$kunciSatuan] ??= [
                'satuan' => $satuanAsli,
                'stok_tersedia' => 0.0,
                'stok_fisik' => 0.0,
                'cadangan_aktif' => 0.0,
                'penggunaan_harian' => 0.0,
            ];
            $rekapSatuan[$kunciSatuan]['stok_tersedia'] += (float) $ringkas['stok_tersedia'];
            $rekapSatuan[$kunciSatuan]['stok_fisik'] += (float) $ringkas['stok_fisik'];
            $rekapSatuan[$kunciSatuan]['cadangan_aktif'] += (float) $ringkas['cadangan_aktif'];
            $rekapSatuan[$kunciSatuan]['penggunaan_harian'] += (float) $ringkas['pemakaian_harian'];

            $ringkasanKomoditas[] = [
                'id' => (int) $contoh->komoditas_id,
                'nama' => $contoh->komoditas->nama,
                'satuan' => $satuanAsli,
                'jumlah' => round((float) $ringkas['stok_tersedia'], 2),
                'stok_fisik' => round((float) $ringkas['stok_fisik'], 2),
                'cadangan_aktif' => round((float) $ringkas['cadangan_aktif'], 2),
                'penggunaan_harian' => round((float) $ringkas['pemakaian_harian'], 2),
                'riwayat_hari' => (int) $ringkas['riwayat_hari'],
                'hari' => $ringkas['hari'] === null || is_infinite($ringkas['hari']) ? null : round((float) $ringkas['hari'], 1),
                'perkiraan_habis' => $ringkas['perkiraan_habis'],
                'status' => $status,
            ];

            $teoretisKomoditas[$contoh->komoditas_id] = $this->susunSkenarioTeoretis(
                $contoh->komoditas,
                (float) $ringkas['stok_tersedia'],
                $this->pemetaanGudang->bagianStokWilayah($group, (int) $jumlahPenduduk, $konteks->pendudukPerGudang),
                $jumlahPenduduk,
                $konteks->ambang,
            );

            foreach ($group as $barisStok) {
                if ($barisStok->diperbarui_pada && ($terakhirDiperbarui === null || $barisStok->diperbarui_pada->gt($terakhirDiperbarui))) {
                    $terakhirDiperbarui = $barisStok->diperbarui_pada;
                }
            }
        }

        foreach ($konteks->komoditasTeoretis as $komoditas) {
            $teoretisKomoditas[$komoditas->id] ??= $this->susunSkenarioTeoretis($komoditas, null, null, $jumlahPenduduk, $konteks->ambang);
        }

        return [
            'status' => $statusTerburuk,
            'hari_minimum' => $hariMinimum,
            'terakhir_diperbarui' => $terakhirDiperbarui,
            'rekap_satuan' => $rekapSatuan,
            'komoditas' => $ringkasanKomoditas,
            'teoretis' => array_values($teoretisKomoditas),
        ];
    }

    /**
     * @param  array<string, array<string, mixed>>  $rekapSatuan
     * @return array<int, array<string, mixed>>
     */
    private function formatRekapSatuan(array $rekapSatuan): array
    {
        return collect($rekapSatuan)
            ->map(fn (array $item) => [
                'satuan' => $item['satuan'],
                'stok_tersedia' => round($item['stok_tersedia'], 2),
                'stok_fisik' => round($item['stok_fisik'], 2),
                'cadangan_aktif' => round($item['cadangan_aktif'], 2),
                'penggunaan_harian' => round($item['penggunaan_harian'], 2),
            ])
            ->values()
            ->all();
    }

    /**
     * @param  array<int, int>  $gudangIds
     * @param  Collection<int, Collection<int, object>>  $mutasiPerGudang
     * @return array<int, array<string, string>>
     */
    private function formatAktivitas(array $gudangIds, Collection $mutasiPerGudang): array
    {
        return collect($gudangIds)
            ->flatMap(fn (int $id) => $mutasiPerGudang->get($id, collect()))
            ->sortByDesc('waktu')
            ->take(5)
            ->map(function ($m) {
                $jenisCss = match ($m->jenis) {
                    MutasiStok::JENIS_PENERIMAAN, MutasiStok::JENIS_RETUR => 'masuk',
                    MutasiStok::JENIS_RUSAK => 'rusak',
                    MutasiStok::JENIS_PENYESUAIAN => 'penyesuaian',
                    default => 'keluar',
                };
                $labelAksi = match ($m->jenis) {
                    MutasiStok::JENIS_PENERIMAAN => 'Penerimaan',
                    MutasiStok::JENIS_PENYALURAN => 'Penyaluran',
                    MutasiStok::JENIS_RETUR => 'Retur',
                    MutasiStok::JENIS_RUSAK => 'Rusak',
                    default => 'Penyesuaian',
                };

                return [
                    'jenis' => $jenisCss,
                    'judul' => sprintf('%s %s %s %s', $labelAksi, AngkaIndonesia::tampil($m->jumlah), $m->satuan_komoditas, $m->nama_komoditas),
                    'waktu' => Carbon::parse($m->waktu)->toIso8601String(),
                ];
            })
            ->values()
            ->all();
    }

    /**
     * Susun baris skenario kebutuhan teoretis per komoditas tanpa mencampurkannya dengan penyaluran aktual.
     * Ketahanan memakai bagian stok wilayah karena satu gudang bisa melayani banyak wilayah.
     *
     * @return array<string, mixed>
     */
    private function susunSkenarioTeoretis(
        Komoditas $komoditas,
        ?float $stokTersedia,
        ?float $bagianStok,
        ?int $jumlahPenduduk,
        AmbangStatus $ambang,
    ): array {
        $perKapita = $komoditas->kebutuhan_per_kapita_harian !== null
            ? (float) $komoditas->kebutuhan_per_kapita_harian
            : null;

        $alasanKosong = null;
        if ($jumlahPenduduk === null || $jumlahPenduduk <= 0) {
            $alasanKosong = 'Jumlah penduduk wilayah belum tersedia.';
        } elseif ($perKapita === null || $perKapita <= 0.0) {
            $alasanKosong = 'Standar kebutuhan per kapita belum diatur.';
        }

        if ($alasanKosong !== null) {
            return [
                'id' => (int) $komoditas->id,
                'nama' => $komoditas->nama,
                'satuan' => $komoditas->satuan,
                'kebutuhan_per_kapita_harian' => $perKapita !== null ? round($perKapita, 3) : null,
                'kebutuhan_harian' => null,
                'stok_tersedia' => $stokTersedia === null ? null : round($stokTersedia, 2),
                'bagian_stok' => null,
                'hari' => null,
                'status' => 'tanpa_data',
                'tersedia' => false,
                'pesan' => $alasanKosong,
            ];
        }

        $kebutuhanHarian = $jumlahPenduduk * $perKapita;
        $hariTeoretis = $bagianStok === null ? null : $this->layananEstimasi->hitungKetahanan($bagianStok, $kebutuhanHarian);
        $statusTeoretis = $hariTeoretis === null
            ? 'tanpa_data'
            : $this->normalisasiStatus($this->layananEstimasi->tentukanStatus($hariTeoretis, $ambang));

        return [
            'id' => (int) $komoditas->id,
            'nama' => $komoditas->nama,
            'satuan' => $komoditas->satuan,
            'kebutuhan_per_kapita_harian' => round($perKapita, 3),
            'kebutuhan_harian' => round($kebutuhanHarian, 2),
            'stok_tersedia' => $stokTersedia === null ? null : round($stokTersedia, 2),
            'bagian_stok' => $bagianStok === null ? null : round($bagianStok, 2),
            'hari' => $hariTeoretis === null || is_infinite($hariTeoretis) ? null : round($hariTeoretis, 1),
            'status' => $statusTeoretis,
            'tersedia' => true,
            'pesan' => $stokTersedia === null ? 'Belum ada stok tercatat.' : null,
        ];
    }

    private function normalisasiStatus(string $status): string
    {
        return match ($status) {
            LayananEstimasiStok::STATUS_KRITIS => 'kritis',
            LayananEstimasiStok::STATUS_WASPADA => 'waspada',
            LayananEstimasiStok::STATUS_AMAN => 'aman',
            LayananEstimasiStok::STATUS_RIWAYAT_KURANG => 'riwayat_kurang',
            default => 'tanpa_data',
        };
    }

    /**
     * Ringkas indikator kebutuhan wilayah dari skenario teoretis komoditas dan kebutuhan laporan aktif.
     *
     * @param  array<int, array<string, mixed>>  $teoretisKomoditas
     * @return array{status: string, kebutuhan_harian: ?float, kebutuhan_laporan: float, hari_teoretis: ?float}
     */
    private function susunRingkasanIndikatorKebutuhan(
        array $teoretisKomoditas,
        float $stokKg,
        float $kebutuhanLaporan,
    ): array {
        $statusTerburuk = 'netral';
        $skorTerburuk = 0;
        $hariMinimum = null;
        $totalKebutuhanHarian = 0.0;
        $adaTeoretis = false;

        foreach ($teoretisKomoditas as $item) {
            if (empty($item['tersedia'])) {
                continue;
            }

            $adaTeoretis = true;
            $totalKebutuhanHarian += (float) ($item['kebutuhan_harian'] ?? 0);

            if (isset($item['hari']) && is_numeric($item['hari'])) {
                $hariItem = (float) $item['hari'];
                $hariMinimum = $hariMinimum === null ? $hariItem : min($hariMinimum, $hariItem);
            }

            $statusItem = in_array($item['status'] ?? '', ['kritis', 'waspada', 'aman'], true)
                ? (string) $item['status']
                : 'netral';
            $skor = match ($statusItem) {
                'kritis' => 3,
                'waspada' => 2,
                'aman' => 1,
                default => 0,
            };

            if ($skor > $skorTerburuk) {
                $skorTerburuk = $skor;
                $statusTerburuk = $statusItem;
            }
        }

        if ($statusTerburuk === 'netral' && $kebutuhanLaporan > 0.0) {
            $statusTerburuk = $kebutuhanLaporan > $stokKg ? 'kritis' : 'waspada';
        }

        return [
            'status' => $statusTerburuk,
            'kebutuhan_harian' => $adaTeoretis ? round($totalKebutuhanHarian, 2) : null,
            'kebutuhan_laporan' => round($kebutuhanLaporan, 2),
            'hari_teoretis' => $hariMinimum !== null ? round($hariMinimum, 1) : null,
        ];
    }
}
