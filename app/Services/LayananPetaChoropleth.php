<?php

namespace App\Services;

use App\Models\AmbangStatus;
use App\Models\CakupanGudang;
use App\Models\Gudang;
use App\Models\Komoditas;
use App\Models\MutasiStok;
use App\Models\Stok;
use App\Models\Wilayah;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Carbon;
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
    public const RADIUS_BAWAAN_KM = 15.0;

    private const PRIORITAS_STATUS = [
        'kritis' => 5,
        'waspada' => 4,
        'aman' => 3,
        'riwayat_kurang' => 2,
        'tanpa_data' => 1,
    ];

    public function __construct(
        private readonly LayananEstimasiStok $layananEstimasi,
    ) {}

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
        if (! in_array($level, [1, 2, 3], true)) {
            throw new InvalidArgumentException('Level peta harus 1 (Provinsi), 2 (Kabupaten/Kota), atau 3 (Kecamatan).');
        }

        if ($level === 1) {
            $kodeInduk = null;
        } elseif ($kodeInduk === null || trim($kodeInduk) === '') {
            throw new InvalidArgumentException('kode_induk wajib diisi untuk level '.$level.'.');
        }

        $acuan = $tanggalAcuan ?? Carbon::today();
        $indukModel = null;

        if ($kodeInduk !== null) {
            $indukModel = Wilayah::where('kode', $kodeInduk)
                ->where('level', $level - 1)
                ->first();

            if (! $indukModel) {
                throw new InvalidArgumentException("Wilayah induk {$kodeInduk} untuk level {$level} tidak ditemukan.");
            }
        }

        $daftarWilayah = Wilayah::query()
            ->where('level', $level)
            ->when($kodeInduk !== null, fn ($q) => $q->where('kode_induk', $kodeInduk))
            ->orderBy('nama')
            ->get(['kode', 'nama', 'level', 'kode_induk', 'jumlah_penduduk', 'lat', 'lng', 'is_contoh']);

        $breadcrumbs = $this->bangunBreadcrumbs($level, $indukModel);
        $daftarKomoditas = Komoditas::where('aktif', true)
            ->orderBy('nama')
            ->get(['id', 'nama', 'satuan', 'kebutuhan_per_kapita_harian']);

        if ($daftarWilayah->isEmpty()) {
            return [
                'level' => $level,
                'level_nama' => self::LEVEL_NAMA[$level],
                'kode_induk' => $kodeInduk,
                'induk' => $indukModel ? ['kode' => $indukModel->kode, 'nama' => $indukModel->nama] : null,
                'breadcrumbs' => $breadcrumbs,
                'komoditas_id' => $komoditasId,
                'daftar_komoditas' => $daftarKomoditas->map->only(['id', 'nama', 'satuan'])->values()->all(),
                'geojson_url' => $this->urlGeoJson($level, $kodeInduk),
                'gudang' => [],
                'ringkasan_cakupan' => [
                    'jumlah_gudang' => 0,
                    'tercakup' => 0,
                    'belum_tercakup' => 0,
                ],
                'wilayah' => [],
            ];
        }

        // Hitung jumlah anak per wilayah dalam 1 batch query untuk menentukan kemampuan drill-down.
        $kodeList = $daftarWilayah->pluck('kode')->all();
        $jumlahAnakMap = $level < 3
            ? Wilayah::whereIn('kode_induk', $kodeList)
                ->selectRaw('kode_induk, COUNT(*) as total')
                ->groupBy('kode_induk')
                ->pluck('total', 'kode_induk')
                ->all()
            : [];

        // Petakan gudang aktif unik yang melayani tiap wilayah pada level yang dibuka.
        [$gudangPerWilayah, $gudangMap, $gudangUtamaKecamatan] = $this->petakanGudangUnikPerWilayah(
            $level,
            $kodeInduk,
            $kodeList,
        );

        $semuaGudangIds = collect($gudangPerWilayah)
            ->flatMap(fn (array $ids) => $ids)
            ->unique()
            ->values()
            ->all();

        $ambang = AmbangStatus::aktif();
        $stokGrouped = collect();
        $mutasiPerGudang = collect();

        if (! empty($semuaGudangIds)) {
            $stokQuery = Stok::query()
                ->whereIn('gudang_id', $semuaGudangIds)
                ->when($komoditasId !== null, fn ($q) => $q->where('komoditas_id', $komoditasId))
                ->with('komoditas:id,nama,satuan,kebutuhan_per_kapita_harian,aktif');

            $semuaStok = $this->layananEstimasi
                ->denganTotalPeriode($stokQuery, $acuan)
                ->get()
                ->filter(fn (Stok $s) => $s->komoditas && ($komoditasId !== null || $s->komoditas->aktif));

            $stokGrouped = $semuaStok->groupBy('gudang_id');

            // Ambil aktivitas mutasi terkini untuk gudang terlibat (1 query teratas).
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
        }

        $labelInduk = $indukModel?->nama ?? 'Indonesia';
        $hasilWilayah = $daftarWilayah->map(function (Wilayah $wilayah) use (
            $level,
            $labelInduk,
            $gudangPerWilayah,
            $gudangMap,
            $gudangUtamaKecamatan,
            $stokGrouped,
            $mutasiPerGudang,
            $jumlahAnakMap,
            $acuan,
            $ambang,
            $komoditasId,
        ) {
            $gudangIds = $gudangPerWilayah[$wilayah->kode] ?? [];

            return $this->susunRingkasanWilayah(
                wilayah: $wilayah,
                level: $level,
                labelInduk: $labelInduk,
                gudangIds: $gudangIds,
                gudangMap: $gudangMap,
                gudangUtamaKecamatan: $gudangUtamaKecamatan,
                stokGrouped: $stokGrouped,
                mutasiPerGudang: $mutasiPerGudang,
                jumlahAnak: (int) ($jumlahAnakMap[$wilayah->kode] ?? 0),
                acuan: $acuan,
                ambang: $ambang,
                komoditasId: $komoditasId,
            );
        })->values()->all();

        $daftarGudangPeta = $this->susunSebaranGudang($gudangMap);
        $belumTercakup = collect($hasilWilayah)->where('belum_tercakup', true)->count();

        return [
            'level' => $level,
            'level_nama' => self::LEVEL_NAMA[$level],
            'kode_induk' => $kodeInduk,
            'induk' => $indukModel ? ['kode' => $indukModel->kode, 'nama' => $indukModel->nama] : null,
            'breadcrumbs' => $breadcrumbs,
            'komoditas_id' => $komoditasId,
            'daftar_komoditas' => $daftarKomoditas->map->only(['id', 'nama', 'satuan'])->values()->all(),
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
     * Petakan daftar ID gudang aktif yang unik untuk setiap kode wilayah pada level tertentu.
     *
     * @param  array<int, string>  $kodeList
     * @return array{0: array<string, array<int, int>>, 1: EloquentCollection<int, Gudang>, 2: array<string, int>}
     */
    private function petakanGudangUnikPerWilayah(int $level, ?string $kodeInduk, array $kodeList): array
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

    private function ekstrakKodePadaLevel(string $kode, int $level): ?string
    {
        $bagian = explode('.', $kode);
        if (count($bagian) < $level) {
            return null;
        }

        return implode('.', array_slice($bagian, 0, $level));
    }

    /**
     * @param  array<int, int>  $gudangIds
     * @param  EloquentCollection<int, Gudang>  $gudangMap
     * @param  array<string, int>  $gudangUtamaKecamatan
     * @return array<string, mixed>
     */
    private function susunRingkasanWilayah(
        Wilayah $wilayah,
        int $level,
        string $labelInduk,
        array $gudangIds,
        EloquentCollection $gudangMap,
        array $gudangUtamaKecamatan,
        \Illuminate\Support\Collection $stokGrouped,
        \Illuminate\Support\Collection $mutasiPerGudang,
        int $jumlahAnak,
        Carbon $acuan,
        AmbangStatus $ambang,
        ?int $komoditasId,
    ): array {
        $stokWilayah = collect($gudangIds)
            ->flatMap(fn (int $id) => $stokGrouped->get($id, collect()));

        $ringkasanKomoditas = [];
        $rekapSatuan = [];
        $teoretisKomoditas = [];
        $statusTerburuk = 'tanpa_data';
        $skorTerburuk = self::PRIORITAS_STATUS['tanpa_data'];
        $hariMinimum = null;
        $terakhirDiperbarui = null;
        $jumlahPenduduk = $wilayah->jumlah_penduduk !== null ? (int) $wilayah->jumlah_penduduk : null;

        foreach ($stokWilayah->groupBy('komoditas_id') as $group) {
            /** @var Stok $contoh */
            $contoh = $group->first();
            $ringkas = $this->layananEstimasi->ringkas($group, $acuan, $ambang);
            $status = $this->normalisasiStatus($ringkas['status']);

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

            $satuanAsli = $contoh->komoditas->satuan;
            $kunciSatuan = mb_strtolower(trim($satuanAsli), 'UTF-8');
            if (! isset($rekapSatuan[$kunciSatuan])) {
                $rekapSatuan[$kunciSatuan] = [
                    'satuan' => $satuanAsli,
                    'stok_tersedia' => 0.0,
                    'stok_fisik' => 0.0,
                    'cadangan_aktif' => 0.0,
                    'penggunaan_harian' => 0.0,
                ];
            }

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
                'hari' => $ringkas['hari'] === null
                    ? null
                    : (is_infinite($ringkas['hari']) ? null : round((float) $ringkas['hari'], 1)),
                'perkiraan_habis' => $ringkas['perkiraan_habis'],
                'status' => $status,
            ];

            $teoretisKomoditas[] = $this->susunSkenarioTeoretisKomoditas(
                komoditas: $contoh->komoditas,
                stokTersedia: (float) $ringkas['stok_tersedia'],
                jumlahPenduduk: $jumlahPenduduk,
                ambang: $ambang,
            );

            foreach ($group as $barisStok) {
                if ($barisStok->diperbarui_pada && ($terakhirDiperbarui === null || $barisStok->diperbarui_pada->gt($terakhirDiperbarui))) {
                    $terakhirDiperbarui = $barisStok->diperbarui_pada;
                }
            }
        }

        // PSKE-75: hitung gudang lengkap (seluruh baris stok relevan punya riwayat pencatatan >= 30 hari).
        $jumlahGudang = count($gudangIds);
        $jumlahGudangLengkap = $this->hitungJumlahGudangLengkap($gudangIds, $stokGrouped, $acuan);
        $teksKelengkapan = $jumlahGudang > 0
            ? "{$jumlahGudangLengkap} dari {$jumlahGudang} gudang lengkap"
            : 'Belum ada gudang melayani';

        // Susun nama gudang utama / ringkasan gudang unik
        if ($jumlahGudang === 0) {
            $labelGudang = 'Belum ada gudang melayani';
        } elseif ($level === 3 && isset($gudangUtamaKecamatan[$wilayah->kode])) {
            $utamaId = $gudangUtamaKecamatan[$wilayah->kode];
            $namaUtama = $gudangMap->get($utamaId)?->nama ?? 'Gudang utama';
            $labelGudang = $jumlahGudang > 1
                ? "{$namaUtama} (+".($jumlahGudang - 1).' pendukung)'
                : $namaUtama;
        } elseif ($jumlahGudang === 1) {
            $labelGudang = $gudangMap->get($gudangIds[0])?->nama ?? '1 gudang melayani';
        } else {
            $labelGudang = "{$jumlahGudang} gudang unik melayani";
        }

        // Aktivitas terakhir dari gudang-gudang unik
        $aktivitas = collect($gudangIds)
            ->flatMap(fn (int $id) => $mutasiPerGudang->get($id, collect()))
            ->sortByDesc('waktu')
            ->take(5)
            ->map(function ($m) {
                $jenisCss = match ($m->jenis) {
                    MutasiStok::JENIS_PENERIMAAN, MutasiStok::JENIS_RETUR => 'masuk',
                    MutasiStok::JENIS_RUSAK => 'rusak',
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
                    'judul' => sprintf('%s %s %s %s', $labelAksi, number_format((float) $m->jumlah, 0, ',', '.'), $m->satuan_komoditas, $m->nama_komoditas),
                    'waktu' => Carbon::parse($m->waktu)->toIso8601String(),
                ];
            })
            ->values()
            ->all();

        // PSKE-74: rekap total dikelompokkan per satuan; satuan berbeda tidak dijumlahkan.
        $rekapSatuanList = collect($rekapSatuan)
            ->map(fn (array $item) => [
                'satuan' => $item['satuan'],
                'stok_tersedia' => round($item['stok_tersedia'], 2),
                'stok_fisik' => round($item['stok_fisik'], 2),
                'cadangan_aktif' => round($item['cadangan_aktif'], 2),
                'penggunaan_harian' => round($item['penggunaan_harian'], 2),
            ])
            ->values()
            ->all();

        $rekapKg = $rekapSatuan['kg'] ?? null;
        $kotaKonteks = $level === 1 ? 'Provinsi' : $labelInduk;

        return [
            'id' => $wilayah->kode,
            'kode_wilayah' => $wilayah->kode,
            'nama' => $wilayah->nama,
            'kode_induk' => $wilayah->kode_induk,
            'level' => (int) $wilayah->level,
            'kota' => $kotaKonteks,
            'jumlah_penduduk' => $jumlahPenduduk,
            'lat' => $wilayah->lat !== null ? (float) $wilayah->lat : null,
            'lng' => $wilayah->lng !== null ? (float) $wilayah->lng : null,
            'status' => $statusTerburuk,
            'hari' => $hariMinimum !== null ? round($hariMinimum, 1) : null,
            'stok_kg' => $rekapKg !== null ? round($rekapKg['stok_tersedia'], 2) : 0.0,
            'stok_fisik_kg' => $rekapKg !== null ? round($rekapKg['stok_fisik'], 2) : 0.0,
            'cadangan_kg' => $rekapKg !== null ? round($rekapKg['cadangan_aktif'], 2) : 0.0,
            'rekap_satuan' => $rekapSatuanList,
            'jumlah_gudang' => $jumlahGudang,
            'belum_tercakup' => $jumlahGudang === 0,
            'jumlah_gudang_lengkap' => $jumlahGudangLengkap,
            'kelengkapan_gudang' => [
                'lengkap' => $jumlahGudangLengkap,
                'total' => $jumlahGudang,
                'teks' => $teksKelengkapan,
            ],
            'gudang' => $labelGudang,
            'jumlah_anak' => $jumlahAnak,
            'bisa_drill_down' => $level < 3 && $jumlahAnak > 0,
            'is_contoh' => (bool) $wilayah->is_contoh,
            'diperbarui' => $terakhirDiperbarui?->toIso8601String(),
            'komoditas' => $ringkasanKomoditas,
            'skenario_teoretis' => [
                'label' => 'Skenario kebutuhan teoretis',
                'keterangan' => 'Dihitung dari jumlah penduduk × kebutuhan per kapita harian (terpisah dari realisasi penyaluran gudang).',
                'jumlah_penduduk' => $jumlahPenduduk,
                'komoditas' => $teoretisKomoditas,
            ],
            'aktivitas' => $aktivitas,
        ];
    }

    /**
     * PSKE-145 (PBI-28): Susun daftar marker gudang aktif beserta radius jangkauan untuk level peta terbuka.
     *
     * @param  EloquentCollection<int, Gudang>  $gudangMap
     * @return array<int, array<string, mixed>>
     */
    private function susunSebaranGudang(EloquentCollection $gudangMap): array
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
     * Hitung jumlah gudang unik yang seluruh baris stok aktifnya memiliki riwayat pencatatan >= 30 hari.
     *
     * @param  array<int, int>  $gudangIds
     */
    private function hitungJumlahGudangLengkap(array $gudangIds, \Illuminate\Support\Collection $stokGrouped, Carbon $acuan): int
    {
        $acuanAwalHari = $acuan->copy()->startOfDay();
        $lengkap = 0;

        foreach ($gudangIds as $gudangId) {
            $stokGudang = $stokGrouped->get($gudangId, collect());
            if ($stokGudang->isEmpty()) {
                continue;
            }

            $semuaLengkap = $stokGudang->every(function (Stok $barisStok) use ($acuanAwalHari) {
                $mulai = $barisStok->mulai_pencatatan_lengkap ?? $barisStok->penyaluran_pertama;
                if (! $mulai) {
                    return false;
                }

                $umur = (int) Carbon::parse($mulai)->startOfDay()->diffInDays($acuanAwalHari) + 1;

                return $umur >= LayananEstimasiStok::MINIMUM_HARI_RIWAYAT;
            });

            if ($semuaLengkap) {
                $lengkap++;
            }
        }

        return $lengkap;
    }

    /**
     * Susun baris skenario kebutuhan teoretis per komoditas tanpa mencampurkannya dengan penyaluran aktual.
     *
     * @return array<string, mixed>
     */
    private function susunSkenarioTeoretisKomoditas(
        Komoditas $komoditas,
        float $stokTersedia,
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
                'stok_tersedia' => round($stokTersedia, 2),
                'hari' => null,
                'status' => 'tanpa_data',
                'tersedia' => false,
                'pesan' => $alasanKosong,
            ];
        }

        $kebutuhanHarian = $jumlahPenduduk * $perKapita;
        $hariTeoretis = $this->layananEstimasi->hitungKetahanan($stokTersedia, $kebutuhanHarian);
        $statusTeoretis = $stokTersedia <= 0.0
            ? 'kritis'
            : $this->normalisasiStatus($this->layananEstimasi->tentukanStatus($hariTeoretis, $ambang));

        return [
            'id' => (int) $komoditas->id,
            'nama' => $komoditas->nama,
            'satuan' => $komoditas->satuan,
            'kebutuhan_per_kapita_harian' => round($perKapita, 3),
            'kebutuhan_harian' => round($kebutuhanHarian, 2),
            'stok_tersedia' => round($stokTersedia, 2),
            'hari' => is_infinite($hariTeoretis) ? null : round($hariTeoretis, 1),
            'status' => $statusTeoretis,
            'tersedia' => true,
            'pesan' => null,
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
