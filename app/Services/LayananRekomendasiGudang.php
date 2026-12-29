<?php

namespace App\Services;

use App\Models\Cadangan;
use App\Models\CakupanGudang;
use App\Models\Gudang;
use App\Models\Instansi;
use App\Models\Laporan;
use App\Models\Stok;
use App\Models\User;
use App\Models\Wilayah;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

class LayananRekomendasiGudang
{
    public const CAKUPAN_UTAMA = 'UTAMA';

    public const CAKUPAN_PENDUKUNG = 'PENDUKUNG';

    public const CAKUPAN_LUAR = 'LUAR_CAKUPAN';

    /** @var array<string, string> */
    public const LABEL_CAKUPAN = [
        self::CAKUPAN_UTAMA => 'Gudang utama kecamatan',
        self::CAKUPAN_PENDUKUNG => 'Gudang pendukung kecamatan',
        self::CAKUPAN_LUAR => 'Di luar cakupan kecamatan',
    ];

    public const STATUS_REKOMENDASI_CAKUPAN_UTAMA = 'CAKUPAN_UTAMA';

    public const STATUS_REKOMENDASI_CAKUPAN_PENDUKUNG = 'CAKUPAN_PENDUKUNG';

    public const STATUS_REKOMENDASI_FALLBACK_INSTANSI = 'FALLBACK_INSTANSI';

    public const STATUS_REKOMENDASI_PARSIAL = 'STOK_PARSIAL';

    public const STATUS_REKOMENDASI_TIDAK_TERSEDIA = 'TIDAK_TERSEDIA';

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
     * Ambil daftar kandidat gudang aktif milik instansi aktif yang mencakup kecamatan tujuan,
     * dengan urutan memprioritaskan gudang utama terlebih dahulu.
     *
     * @return Collection<int, array{
     *     gudang: Gudang,
     *     gudang_id: int,
     *     nama_gudang: string,
     *     instansi_id: int,
     *     nama_instansi: string,
     *     kode_kecamatan: string,
     *     dalam_cakupan: bool,
     *     sama_kabupaten: bool,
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
            ->with('gudang.instansi')
            ->where('kode_kecamatan', $kodeKecamatan)
            ->whereHas('gudang', function (Builder $query) use ($instansiId): void {
                $query->where('aktif', true)
                    ->whereHas('instansi', fn (Builder $instansiQuery) => $instansiQuery->where('aktif', true));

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
                    'nama_instansi' => (string) ($gudang->instansi?->nama ?? ''),
                    'kode_kecamatan' => $kodeKecamatan,
                    'dalam_cakupan' => true,
                    'sama_kabupaten' => $this->beradaDiKabupatenSama((string) $gudang->kode_wilayah, $kodeKecamatan),
                    'is_utama' => $isUtama,
                    'status_cakupan' => $isUtama ? self::CAKUPAN_UTAMA : self::CAKUPAN_PENDUKUNG,
                ];
            });
    }

    /**
     * Ambil kandidat gudang aktif milik instansi aktif yang berada di luar cakupan kecamatan tujuan
     * sebagai alternatif fallback jika gudang cakupan belum ada atau stoknya kurang.
     *
     * @param  list<int>  $kecualikanGudangIds
     * @return Collection<int, array<string, mixed>>
     */
    public function ambilKandidatGudangLuarCakupan(
        Wilayah|string $wilayahTujuan,
        Instansi|int|null $instansi = null,
        array $kecualikanGudangIds = [],
    ): Collection {
        $kodeKecamatan = $this->resolusiKodeKecamatan($wilayahTujuan);
        if ($kodeKecamatan === null) {
            return collect();
        }

        $instansiId = $instansi instanceof Instansi ? $instansi->id : $instansi;

        return Gudang::query()
            ->with('instansi')
            ->where('aktif', true)
            ->whereHas('instansi', fn (Builder $instansiQuery) => $instansiQuery->where('aktif', true))
            ->when($instansiId !== null, fn (Builder $query) => $query->where('instansi_id', $instansiId))
            ->when($kecualikanGudangIds !== [], fn (Builder $query) => $query->whereNotIn('id', $kecualikanGudangIds))
            ->orderBy('nama')
            ->orderBy('id')
            ->get()
            ->map(function (Gudang $gudang) use ($kodeKecamatan): array {
                return [
                    'gudang' => $gudang,
                    'gudang_id' => (int) $gudang->id,
                    'nama_gudang' => (string) $gudang->nama,
                    'instansi_id' => (int) $gudang->instansi_id,
                    'nama_instansi' => (string) ($gudang->instansi?->nama ?? ''),
                    'kode_kecamatan' => $kodeKecamatan,
                    'dalam_cakupan' => false,
                    'sama_kabupaten' => $this->beradaDiKabupatenSama((string) $gudang->kode_wilayah, $kodeKecamatan),
                    'is_utama' => false,
                    'status_cakupan' => self::CAKUPAN_LUAR,
                ];
            });
    }

    /**
     * Normalisasi daftar kebutuhan komoditas menjadi peta [komoditas_id => jumlah_3_desimal].
     * Mendukung format daftar item [['komoditas_id' => 1, 'jumlah' => 10]] maupun peta [1 => 10].
     *
     * @param  array<int|string, mixed>  $daftarKebutuhan
     * @return array<int, string>
     */
    public function normalisasiKebutuhan(array $daftarKebutuhan): array
    {
        $hasil = [];

        foreach ($daftarKebutuhan as $kunci => $nilai) {
            if (is_array($nilai)) {
                $komoditasIdRaw = $nilai['komoditas_id'] ?? null;
                $jumlahRaw = $nilai['jumlah'] ?? $nilai['jumlah_dibutuhkan'] ?? $nilai['jumlah_dikirim'] ?? null;
            } else {
                $komoditasIdRaw = $kunci;
                $jumlahRaw = $nilai;
            }

            if (is_bool($komoditasIdRaw) || ! is_numeric($komoditasIdRaw) || (int) $komoditasIdRaw <= 0 || (string) (int) $komoditasIdRaw !== trim((string) $komoditasIdRaw)) {
                throw ValidationException::withMessages([
                    'kebutuhan' => ['ID komoditas kebutuhan harus berupa bilangan bulat positif.'],
                ]);
            }

            $komoditasId = (int) $komoditasIdRaw;
            $jumlahFormatted = $this->formatKuantitas($jumlahRaw);

            if (bccomp($jumlahFormatted, '0.000', 3) <= 0) {
                throw ValidationException::withMessages([
                    'kebutuhan' => ['Jumlah kebutuhan komoditas harus lebih besar dari nol.'],
                ]);
            }

            $hasil[$komoditasId] = isset($hasil[$komoditasId])
                ? bcadd($hasil[$komoditasId], $jumlahFormatted, 3)
                : $jumlahFormatted;
        }

        return $hasil;
    }

    /**
     * Evaluasi ketersediaan stok pada satu gudang untuk daftar kebutuhan komoditas,
     * memperhitungkan saldo fisik layak dikurangi cadangan aktif.
     *
     * @param  array<int|string, mixed>  $daftarKebutuhan
     * @return array{
     *     gudang_id: int,
     *     memenuhi_semua: bool,
     *     jumlah_item_terpenuhi: int,
     *     total_item: int,
     *     total_dibutuhkan: string,
     *     total_terpenuhi: string,
     *     total_kekurangan: string,
     *     total_stok_tersedia: string,
     *     rincian_komoditas: list<array{
     *         komoditas_id: int,
     *         jumlah_dibutuhkan: string,
     *         stok_fisik: string,
     *         cadangan_aktif: string,
     *         stok_tersedia: string,
     *         kekurangan: string,
     *         mencukupi: bool
     *     }>
     * }
     */
    public function evaluasiKetersediaanStokGudang(
        Gudang|int $gudang,
        array $daftarKebutuhan,
        ?int $kecualikanPengirimanId = null,
    ): array {
        $gudangId = $gudang instanceof Gudang ? (int) $gudang->id : $gudang;
        $kebutuhan = $this->normalisasiKebutuhan($daftarKebutuhan);

        return $this->evaluasiDariKebutuhanTerformat($gudangId, $kebutuhan, $kecualikanPengirimanId);
    }

    /**
     * Urutkan kandidat gudang cakupan kecamatan tujuan berdasarkan kecukupan stok,
     * prioritas gudang utama, jumlah item terpenuhi, dan sisa stok tersedia.
     *
     * @param  array<int|string, mixed>  $daftarKebutuhan
     * @return Collection<int, array<string, mixed>>
     */
    public function peringkatKandidatCakupan(
        Wilayah|string $wilayahTujuan,
        array $daftarKebutuhan = [],
        Instansi|int|null $instansi = null,
        ?int $kecualikanPengirimanId = null,
    ): Collection {
        $kebutuhan = $this->normalisasiKebutuhan($daftarKebutuhan);
        $kandidat = $this->ambilKandidatGudangCakupan($wilayahTujuan, $instansi);

        if ($kandidat->isEmpty()) {
            return collect();
        }

        return $kandidat
            ->map(function (array $item) use ($kebutuhan, $kecualikanPengirimanId): array {
                $evaluasi = $this->evaluasiDariKebutuhanTerformat(
                    $item['gudang_id'],
                    $kebutuhan,
                    $kecualikanPengirimanId,
                );

                return array_merge($item, $evaluasi);
            })
            ->sort(fn (array $a, array $b): int => $this->bandingkanKandidat($a, $b))
            ->values()
            ->map(function (array $item, int $indeks): array {
                $item['peringkat'] = $indeks + 1;

                return $item;
            });
    }

    /**
     * Ambil kandidat gudang terbaik dari cakupan kecamatan tujuan,
     * atau null jika belum ada gudang aktif yang mencakup kecamatan tersebut.
     *
     * @param  array<int|string, mixed>  $daftarKebutuhan
     * @return array<string, mixed>|null
     */
    public function pilihGudangTerbaikCakupan(
        Wilayah|string $wilayahTujuan,
        array $daftarKebutuhan = [],
        Instansi|int|null $instansi = null,
        ?int $kecualikanPengirimanId = null,
    ): ?array {
        return $this->peringkatKandidatCakupan(
            $wilayahTujuan,
            $daftarKebutuhan,
            $instansi,
            $kecualikanPengirimanId,
        )->first();
    }

    /**
     * Hasilkan rekomendasi gudang asal lengkap beserta daftar kandidat terurut,
     * status rekomendasi, indikator fallback, dan pesan alasan pemilihan.
     *
     * @param  array<int|string, mixed>  $daftarKebutuhan
     * @return array{
     *     kode_kecamatan: string|null,
     *     status_rekomendasi: string,
     *     menggunakan_fallback: bool,
     *     pesan: string,
     *     gudang_rekomendasi: array<string, mixed>|null,
     *     daftar_kandidat: Collection<int, array<string, mixed>>
     * }
     */
    public function rekomendasikanGudang(
        Wilayah|string $wilayahTujuan,
        array $daftarKebutuhan = [],
        Instansi|int|null $instansi = null,
        ?int $kecualikanPengirimanId = null,
        bool $sertakanFallbackInstansi = true,
    ): array {
        $kebutuhan = $this->normalisasiKebutuhan($daftarKebutuhan);
        $kodeKecamatan = $this->resolusiKodeKecamatan($wilayahTujuan);

        if ($kodeKecamatan === null) {
            return [
                'kode_kecamatan' => null,
                'status_rekomendasi' => self::STATUS_REKOMENDASI_TIDAK_TERSEDIA,
                'menggunakan_fallback' => false,
                'pesan' => 'Wilayah tujuan tidak ditemukan atau belum berada pada tingkat kecamatan/desa.',
                'gudang_rekomendasi' => null,
                'daftar_kandidat' => collect(),
            ];
        }

        $kandidatCakupan = $this->ambilKandidatGudangCakupan($kodeKecamatan, $instansi);
        $semuaKandidat = $kandidatCakupan;

        if ($sertakanFallbackInstansi) {
            $idSudahAda = $kandidatCakupan->pluck('gudang_id')->map(fn ($id): int => (int) $id)->all();
            $kandidatFallback = $this->ambilKandidatGudangLuarCakupan($kodeKecamatan, $instansi, $idSudahAda);
            $semuaKandidat = $kandidatCakupan->concat($kandidatFallback);
        }

        if ($semuaKandidat->isEmpty()) {
            return [
                'kode_kecamatan' => $kodeKecamatan,
                'status_rekomendasi' => self::STATUS_REKOMENDASI_TIDAK_TERSEDIA,
                'menggunakan_fallback' => false,
                'pesan' => 'Belum ada gudang aktif yang tersedia untuk memenuhi pengiriman ke wilayah tujuan.',
                'gudang_rekomendasi' => null,
                'daftar_kandidat' => collect(),
            ];
        }

        $daftarTerurut = $semuaKandidat
            ->map(function (array $item) use ($kebutuhan, $kecualikanPengirimanId): array {
                $evaluasi = $this->evaluasiDariKebutuhanTerformat(
                    $item['gudang_id'],
                    $kebutuhan,
                    $kecualikanPengirimanId,
                );

                return array_merge($item, $evaluasi);
            })
            ->sort(fn (array $a, array $b): int => $this->bandingkanKandidat($a, $b))
            ->values()
            ->map(function (array $item, int $indeks): array {
                $item['peringkat'] = $indeks + 1;

                return $item;
            });

        /** @var array<string, mixed> $terbaik */
        $terbaik = $daftarTerurut->first();
        [$statusRekomendasi, $menggunakanFallback, $pesan] = $this->tentukanRingkasanRekomendasi(
            $terbaik,
            $kandidatCakupan->isNotEmpty(),
        );

        return [
            'kode_kecamatan' => $kodeKecamatan,
            'status_rekomendasi' => $statusRekomendasi,
            'menggunakan_fallback' => $menggunakanFallback,
            'pesan' => $pesan,
            'gudang_rekomendasi' => $terbaik,
            'daftar_kandidat' => $daftarTerurut,
        ];
    }

    /**
     * Ambil daftar kebutuhan komoditas yang bernilai positif dari tabel detail_laporan.
     *
     * @return array<int, string>
     */
    public function ambilKebutuhanDariLaporan(Laporan|int $laporan): array
    {
        $model = $laporan instanceof Laporan ? $laporan : Laporan::findOrFail($laporan);

        // Yang sudah diterima atau sedang dikirim tidak dihitung lagi, supaya pengiriman susulan
        // hanya mengisi kekurangannya.
        $daftarItem = (new LayananKebutuhanLaporan)->ringkas($model)
            ->filter(fn (array $item): bool => bccomp($item['belum_direncanakan'], '0', 3) > 0)
            ->map(fn (array $item, int $komoditasId): array => [
                'komoditas_id' => $komoditasId,
                'jumlah_dibutuhkan' => $item['belum_direncanakan'],
            ])
            ->values()
            ->all();

        return $this->normalisasiKebutuhan($daftarItem);
    }

    /**
     * Hasilkan rekomendasi gudang asal langsung dari data laporan kebutuhan
     * menggunakan wilayah tujuan dan detail kebutuhan komoditas pada laporan tersebut.
     *
     * @return array{
     *     laporan_id: int,
     *     kode_laporan: string,
     *     kode_kecamatan: string|null,
     *     status_rekomendasi: string,
     *     menggunakan_fallback: bool,
     *     pesan: string,
     *     gudang_rekomendasi: array<string, mixed>|null,
     *     daftar_kandidat: Collection<int, array<string, mixed>>
     * }
     */
    public function rekomendasikanUntukLaporan(
        Laporan|int $laporan,
        Instansi|int|null $instansi = null,
        ?int $kecualikanPengirimanId = null,
        bool $sertakanFallbackInstansi = true,
    ): array {
        $modelLaporan = $laporan instanceof Laporan
            ? $laporan
            : Laporan::findOrFail($laporan);

        $kebutuhan = $this->ambilKebutuhanDariLaporan($modelLaporan);

        $hasil = $this->rekomendasikanGudang(
            wilayahTujuan: (string) $modelLaporan->kode_wilayah,
            daftarKebutuhan: $kebutuhan,
            instansi: $instansi,
            kecualikanPengirimanId: $kecualikanPengirimanId,
            sertakanFallbackInstansi: $sertakanFallbackInstansi,
        );

        return array_merge([
            'laporan_id' => (int) $modelLaporan->id,
            'kode_laporan' => (string) $modelLaporan->kode_laporan,
        ], $hasil);
    }

    /**
     * Hasilkan rekomendasi gudang asal dengan ruang lingkup instansi mengikuti peran pengguna.
     * Superadmin dapat melihat lintas instansi, Badan Resmi dibatasi pada instansinya sendiri,
     * dan peran lain mengembalikan hasil tidak tersedia secara fail-closed.
     *
     * @param  array<int|string, mixed>  $daftarKebutuhan
     * @return array{
     *     kode_kecamatan: string|null,
     *     status_rekomendasi: string,
     *     menggunakan_fallback: bool,
     *     pesan: string,
     *     gudang_rekomendasi: array<string, mixed>|null,
     *     daftar_kandidat: Collection<int, array<string, mixed>>
     * }
     */
    public function rekomendasikanUntukPengguna(
        User $pengguna,
        Wilayah|string $wilayahTujuan,
        array $daftarKebutuhan = [],
        ?int $kecualikanPengirimanId = null,
        bool $sertakanFallbackInstansi = true,
    ): array {
        $kebutuhan = $this->normalisasiKebutuhan($daftarKebutuhan);

        if ($pengguna->isSuperadmin()) {
            return $this->rekomendasikanGudang(
                wilayahTujuan: $wilayahTujuan,
                daftarKebutuhan: $kebutuhan,
                instansi: null,
                kecualikanPengirimanId: $kecualikanPengirimanId,
                sertakanFallbackInstansi: $sertakanFallbackInstansi,
            );
        }

        if ($pengguna->isBadanResmi() && $pengguna->instansi_id !== null) {
            return $this->rekomendasikanGudang(
                wilayahTujuan: $wilayahTujuan,
                daftarKebutuhan: $kebutuhan,
                instansi: (int) $pengguna->instansi_id,
                kecualikanPengirimanId: $kecualikanPengirimanId,
                sertakanFallbackInstansi: $sertakanFallbackInstansi,
            );
        }

        return [
            'kode_kecamatan' => $this->resolusiKodeKecamatan($wilayahTujuan),
            'status_rekomendasi' => self::STATUS_REKOMENDASI_TIDAK_TERSEDIA,
            'menggunakan_fallback' => false,
            'pesan' => 'Pengguna tidak memiliki instansi pengelola gudang untuk meminta rekomendasi pengiriman.',
            'gudang_rekomendasi' => null,
            'daftar_kandidat' => collect(),
        ];
    }

    /**
     * Hasilkan rekomendasi gudang asal dari data laporan dengan ruang lingkup instansi pengguna.
     *
     * @return array{
     *     laporan_id: int,
     *     kode_laporan: string,
     *     kode_kecamatan: string|null,
     *     status_rekomendasi: string,
     *     menggunakan_fallback: bool,
     *     pesan: string,
     *     gudang_rekomendasi: array<string, mixed>|null,
     *     daftar_kandidat: Collection<int, array<string, mixed>>
     * }
     */
    public function rekomendasikanLaporanUntukPengguna(
        User $pengguna,
        Laporan|int $laporan,
        ?int $kecualikanPengirimanId = null,
        bool $sertakanFallbackInstansi = true,
    ): array {
        $modelLaporan = $laporan instanceof Laporan
            ? $laporan
            : Laporan::findOrFail($laporan);

        $kebutuhan = $this->ambilKebutuhanDariLaporan($modelLaporan);

        $hasil = $this->rekomendasikanUntukPengguna(
            pengguna: $pengguna,
            wilayahTujuan: (string) $modelLaporan->kode_wilayah,
            daftarKebutuhan: $kebutuhan,
            kecualikanPengirimanId: $kecualikanPengirimanId,
            sertakanFallbackInstansi: $sertakanFallbackInstansi,
        );

        return array_merge([
            'laporan_id' => (int) $modelLaporan->id,
            'kode_laporan' => (string) $modelLaporan->kode_laporan,
        ], $hasil);
    }

    /**
     * Bandingkan dua kandidat gudang untuk menentukan urutan rekomendasi.
     *
     * @param  array<string, mixed>  $a
     * @param  array<string, mixed>  $b
     */
    protected function bandingkanKandidat(array $a, array $b): int
    {
        $perbandingan = [
            ((int) $b['memenuhi_semua']) <=> ((int) $a['memenuhi_semua']),
            // Gudang yang stoknya kosong untuk kebutuhan ini tidak boleh mengalahkan gudang yang masih punya isi.
            bccomp((string) $b['total_terpenuhi'], '0', 3) <=> bccomp((string) $a['total_terpenuhi'], '0', 3),
            ((int) ($b['dalam_cakupan'] ?? true)) <=> ((int) ($a['dalam_cakupan'] ?? true)),
            ((int) $b['is_utama']) <=> ((int) $a['is_utama']),
            ((int) ($b['sama_kabupaten'] ?? false)) <=> ((int) ($a['sama_kabupaten'] ?? false)),
            ((int) $b['jumlah_item_terpenuhi']) <=> ((int) $a['jumlah_item_terpenuhi']),
            bccomp((string) $a['total_kekurangan'], (string) $b['total_kekurangan'], 3),
            bccomp((string) $b['total_stok_tersedia'], (string) $a['total_stok_tersedia'], 3),
            strcmp((string) $a['nama_gudang'], (string) $b['nama_gudang']),
            ((int) $a['gudang_id']) <=> ((int) $b['gudang_id']),
        ];

        foreach ($perbandingan as $hasil) {
            if ($hasil !== 0) {
                return $hasil;
            }
        }

        return 0;
    }

    /**
     * Tentukan status rekomendasi, indikator fallback, dan pesan ringkasan berdasarkan kandidat terbaik.
     *
     * @param  array<string, mixed>  $terbaik
     * @return array{0: string, 1: bool, 2: string}
     */
    private function tentukanRingkasanRekomendasi(array $terbaik, bool $adaGudangCakupan): array
    {
        $dalamCakupan = (bool) ($terbaik['dalam_cakupan'] ?? true);
        $isUtama = (bool) ($terbaik['is_utama'] ?? false);
        $memenuhiSemua = (bool) ($terbaik['memenuhi_semua'] ?? false);

        if ($memenuhiSemua) {
            if ($dalamCakupan && $isUtama) {
                return [
                    self::STATUS_REKOMENDASI_CAKUPAN_UTAMA,
                    false,
                    'Gudang utama untuk kecamatan tujuan tersedia dan stok mencukupi seluruh kebutuhan.',
                ];
            }

            if ($dalamCakupan) {
                return [
                    self::STATUS_REKOMENDASI_CAKUPAN_PENDUKUNG,
                    false,
                    'Gudang pendukung untuk kecamatan tujuan direkomendasikan karena stok mencukupi seluruh kebutuhan.',
                ];
            }

            $pesanFallback = $adaGudangCakupan
                ? 'Stok pada gudang cakupan kecamatan tujuan belum mencukupi; direkomendasikan gudang alternatif instansi yang memenuhi kebutuhan.'
                : 'Kecamatan tujuan belum memiliki gudang cakupan; direkomendasikan gudang aktif instansi yang memenuhi kebutuhan.';

            return [
                self::STATUS_REKOMENDASI_FALLBACK_INSTANSI,
                true,
                $pesanFallback,
            ];
        }

        $pesanParsial = $dalamCakupan
            ? 'Belum ada gudang yang memenuhi seluruh kebutuhan; ditampilkan gudang cakupan dengan ketersediaan stok terbaik.'
            : 'Belum ada gudang cakupan maupun gudang instansi yang memenuhi seluruh kebutuhan; ditampilkan alternatif terdekat yang tersedia.';

        return [
            self::STATUS_REKOMENDASI_PARSIAL,
            ! $dalamCakupan,
            $pesanParsial,
        ];
    }

    private function beradaDiKabupatenSama(string $kodeWilayahGudang, string $kodeKecamatanTujuan): bool
    {
        $bagianGudang = explode('.', trim($kodeWilayahGudang));
        $bagianTujuan = explode('.', trim($kodeKecamatanTujuan));

        if (count($bagianGudang) < 2 || count($bagianTujuan) < 2) {
            return false;
        }

        return ($bagianGudang[0].'.'.$bagianGudang[1]) === ($bagianTujuan[0].'.'.$bagianTujuan[1]);
    }

    /**
     * Hitung ringkasan dan rincian ketersediaan stok untuk kebutuhan yang sudah dinormalisasi.
     *
     * @param  array<int, string>  $kebutuhan
     * @return array{
     *     gudang_id: int,
     *     memenuhi_semua: bool,
     *     jumlah_item_terpenuhi: int,
     *     total_item: int,
     *     total_dibutuhkan: string,
     *     total_terpenuhi: string,
     *     total_kekurangan: string,
     *     total_stok_tersedia: string,
     *     rincian_komoditas: list<array{
     *         komoditas_id: int,
     *         jumlah_dibutuhkan: string,
     *         stok_fisik: string,
     *         cadangan_aktif: string,
     *         stok_tersedia: string,
     *         kekurangan: string,
     *         mencukupi: bool
     *     }>
     * }
     */
    private function evaluasiDariKebutuhanTerformat(
        int $gudangId,
        array $kebutuhan,
        ?int $kecualikanPengirimanId = null,
    ): array {
        if ($kebutuhan === []) {
            return [
                'gudang_id' => $gudangId,
                'memenuhi_semua' => true,
                'jumlah_item_terpenuhi' => 0,
                'total_item' => 0,
                'total_dibutuhkan' => '0.000',
                'total_terpenuhi' => '0.000',
                'total_kekurangan' => '0.000',
                'total_stok_tersedia' => '0.000',
                'rincian_komoditas' => [],
            ];
        }

        $daftarStok = Stok::query()
            ->where('gudang_id', $gudangId)
            ->whereIn('komoditas_id', array_keys($kebutuhan))
            ->withSum([
                'cadangan as cadangan_aktif' => function (Builder $query) use ($kecualikanPengirimanId): void {
                    $query->where('status', Cadangan::STATUS_AKTIF);

                    if ($kecualikanPengirimanId !== null) {
                        $query->where('pengiriman_id', '!=', $kecualikanPengirimanId);
                    }
                },
            ], 'jumlah')
            ->get()
            ->keyBy('komoditas_id');

        $rincian = [];
        $jumlahItemTerpenuhi = 0;
        $totalDibutuhkan = '0.000';
        $totalTerpenuhi = '0.000';
        $totalKekurangan = '0.000';
        $totalStokTersedia = '0.000';

        foreach ($kebutuhan as $komoditasId => $jumlahDibutuhkan) {
            /** @var Stok|null $stok */
            $stok = $daftarStok->get($komoditasId);

            if ($stok === null) {
                $stokFisik = '0.000';
                $cadanganAktif = '0.000';
                $stokTersedia = '0.000';
            } else {
                $stokFisik = $this->formatKuantitas($stok->jumlah_fisik_layak);

                if ($kecualikanPengirimanId === null) {
                    $cadanganAktif = $this->formatKuantitas($stok->cadangan_aktif ?? 0);
                    $stokTersedia = $this->layananStok->hitungStokTersedia($stok, gunakanAgregat: true);
                } else {
                    $cadanganAktif = $this->layananStok->totalCadanganAktif($stok, $kecualikanPengirimanId);
                    $stokTersedia = $this->layananStok->hitungStokTersedia($stok, $kecualikanPengirimanId);
                }
            }

            $mencukupi = bccomp($stokTersedia, $jumlahDibutuhkan, 3) >= 0;
            $terpenuhiItem = $mencukupi ? $jumlahDibutuhkan : $stokTersedia;
            $kekuranganItem = $mencukupi ? '0.000' : bcsub($jumlahDibutuhkan, $stokTersedia, 3);

            if ($mencukupi) {
                $jumlahItemTerpenuhi++;
            }

            $totalDibutuhkan = bcadd($totalDibutuhkan, $jumlahDibutuhkan, 3);
            $totalTerpenuhi = bcadd($totalTerpenuhi, $terpenuhiItem, 3);
            $totalKekurangan = bcadd($totalKekurangan, $kekuranganItem, 3);
            $totalStokTersedia = bcadd($totalStokTersedia, $stokTersedia, 3);

            $rincian[] = [
                'komoditas_id' => $komoditasId,
                'jumlah_dibutuhkan' => $jumlahDibutuhkan,
                'stok_fisik' => $stokFisik,
                'cadangan_aktif' => $cadanganAktif,
                'stok_tersedia' => $stokTersedia,
                'kekurangan' => $kekuranganItem,
                'mencukupi' => $mencukupi,
            ];
        }

        $totalItem = count($kebutuhan);

        return [
            'gudang_id' => $gudangId,
            'memenuhi_semua' => $jumlahItemTerpenuhi === $totalItem,
            'jumlah_item_terpenuhi' => $jumlahItemTerpenuhi,
            'total_item' => $totalItem,
            'total_dibutuhkan' => $totalDibutuhkan,
            'total_terpenuhi' => $totalTerpenuhi,
            'total_kekurangan' => $totalKekurangan,
            'total_stok_tersedia' => $totalStokTersedia,
            'rincian_komoditas' => $rincian,
        ];
    }

    private function cariWilayah(string $kodeWilayah): ?Wilayah
    {
        $kode = trim($kodeWilayah);
        if ($kode === '') {
            return null;
        }

        return Wilayah::find($kode);
    }

    private function formatKuantitas(mixed $nilai): string
    {
        if (is_bool($nilai) || (is_float($nilai) && (is_nan($nilai) || is_infinite($nilai)))) {
            throw ValidationException::withMessages([
                'kebutuhan' => ['Nilai kuantitas kebutuhan tidak valid.'],
            ]);
        }

        $str = is_string($nilai) ? trim($nilai) : (is_int($nilai) || is_float($nilai) ? (string) $nilai : '');
        if ($str === '' || ! is_numeric($str)) {
            throw ValidationException::withMessages([
                'kebutuhan' => ['Nilai kuantitas kebutuhan harus berupa angka.'],
            ]);
        }

        return number_format((float) $str, 3, '.', '');
    }
}
