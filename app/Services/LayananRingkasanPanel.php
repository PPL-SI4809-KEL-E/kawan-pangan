<?php

namespace App\Services;

use App\Models\AmbangStatus;
use App\Models\Laporan;
use App\Models\Pengiriman;
use App\Models\Stok;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * PBI-30 / PSKE-146 · Ringkasan prioritas kerja di dashboard setiap peran:
 * stok kritis, laporan kebutuhan, dan pengiriman aktif.
 *
 * Semua angka mengikuti cakupan pengguna dan membawa waktu data terakhir berubah.
 */
class LayananRingkasanPanel
{
    /** Pengiriman yang masih berjalan: sudah disetujui sampai tiba, belum diterima. */
    public const STATUS_PENGIRIMAN_AKTIF = [
        Pengiriman::STATUS_DISETUJUI,
        Pengiriman::STATUS_DIKIRIM,
        Pengiriman::STATUS_TIBA,
    ];

    /** Laporan wilayah yang sudah diajukan dan belum selesai. */
    public const STATUS_LAPORAN_DIPROSES = [
        Laporan::STATUS_DIAJUKAN,
        Laporan::STATUS_DIVERIFIKASI,
        Laporan::STATUS_DITERIMA_SEBAGIAN,
    ];

    public function __construct(private readonly LayananEstimasiStok $estimasi = new LayananEstimasiStok) {}

    /**
     * @return array{
     *     stok: array{kritis: int, waspada: int, total: int, diperbarui: ?Carbon},
     *     laporan: array{jumlah: int, draf: int, diperbarui: ?Carbon},
     *     pengiriman: array{jumlah: int, dalam_perjalanan: int, diperbarui: ?Carbon}
     * }
     */
    public function untuk(User $user, ?Carbon $acuan = null): array
    {
        $acuan ??= Carbon::today();

        return [
            'stok' => $user->isKepalaWilayah()
                ? $this->stokWilayah($user, $acuan)
                : $this->stokGudang($user, $acuan),
            'laporan' => $this->laporan($user),
            'pengiriman' => $this->pengiriman($user),
        ];
    }

    /**
     * Badan Resmi: setiap pasangan gudang–komoditas milik instansinya.
     * Superadmin: seluruh gudang. Perhitungan status sama dengan Daftar stok.
     */
    private function stokGudang(User $user, Carbon $acuan): array
    {
        if (! $user->isSuperadmin() && ! ($user->isBadanResmi() && $user->instansi_id !== null)) {
            return $this->stokKosong();
        }

        $query = Stok::query()
            ->select('stok.*')
            ->join('gudang', 'gudang.id', '=', 'stok.gudang_id')
            ->when(! $user->isSuperadmin(), fn ($q) => $q->where('gudang.instansi_id', $user->instansi_id));

        $baris = $this->estimasi->denganTotalPeriode($query, $acuan)->get();
        $ambang = AmbangStatus::aktif();
        $status = $baris->map(fn (Stok $stok) => $this->estimasi->ringkas([$stok], $acuan, $ambang)['status']);

        return $this->hitungStatus($status, $baris);
    }

    /**
     * Kepala Wilayah: status per komoditas dari gabungan gudang yang melayani wilayahnya,
     * sama dengan perhitungan di peta beranda.
     */
    private function stokWilayah(User $user, Carbon $acuan): array
    {
        $kode = trim((string) $user->kode_wilayah);
        $gudang = $kode === '' ? [] : $this->estimasi->ambilGudangMelayaniWilayah($kode);
        if ($gudang === []) {
            return $this->stokKosong();
        }

        $baris = $this->estimasi->denganTotalPeriode(Stok::query()->whereIn('gudang_id', $gudang), $acuan)->get();
        $ambang = AmbangStatus::aktif();
        $status = $baris->groupBy('komoditas_id')
            ->map(fn (Collection $perKomoditas) => $this->estimasi->ringkas($perKomoditas, $acuan, $ambang)['status'])
            ->values();

        return $this->hitungStatus($status, $baris);
    }

    /**
     * Badan Resmi dan Superadmin: laporan yang menunggu verifikasi.
     * Kepala Wilayah: laporan wilayahnya yang sedang diproses, ditambah jumlah draf.
     */
    private function laporan(User $user): array
    {
        $cakupan = fn () => Laporan::query()->untukPengguna($user);
        $status = $user->isKepalaWilayah() ? self::STATUS_LAPORAN_DIPROSES : [Laporan::STATUS_DIAJUKAN];

        return [
            'jumlah' => $cakupan()->whereIn('status', $status)->count(),
            'draf' => $user->isKepalaWilayah() ? $cakupan()->where('status', Laporan::STATUS_DRAF)->count() : 0,
            'diperbarui' => $this->waktu($cakupan()->max('updated_at')),
        ];
    }

    private function pengiriman(User $user): array
    {
        $cakupan = fn () => Pengiriman::query()->untukPengguna($user);

        return [
            'jumlah' => $cakupan()->whereIn('status', self::STATUS_PENGIRIMAN_AKTIF)->count(),
            'dalam_perjalanan' => $cakupan()->where('status', Pengiriman::STATUS_DIKIRIM)->count(),
            'diperbarui' => $this->waktu($cakupan()->max('updated_at')),
        ];
    }

    /**
     * @param  Collection<int, string>  $status
     * @param  Collection<int, Stok>  $baris
     */
    private function hitungStatus(Collection $status, Collection $baris): array
    {
        return [
            'kritis' => $status->filter(fn ($s) => $s === LayananEstimasiStok::STATUS_KRITIS)->count(),
            'waspada' => $status->filter(fn ($s) => $s === LayananEstimasiStok::STATUS_WASPADA)->count(),
            'total' => $status->count(),
            'diperbarui' => $this->waktu($baris->max('diperbarui_pada')),
        ];
    }

    private function stokKosong(): array
    {
        return ['kritis' => 0, 'waspada' => 0, 'total' => 0, 'diperbarui' => null];
    }

    private function waktu(mixed $nilai): ?Carbon
    {
        return $nilai === null ? null : Carbon::parse($nilai);
    }
}
