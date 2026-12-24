<?php

namespace App\Services;

use App\Enums\StatusAkun;
use App\Models\Cadangan;
use App\Models\Pengiriman;
use App\Models\User;
use Illuminate\Validation\ValidationException;

class LayananPersetujuanPengiriman
{
    public function __construct(protected readonly LayananStok $layananStok = new LayananStok) {}

    /**
     * Pastikan penyetuju adalah Superadmin aktif atau Pengelola Instansi aktif
     * yang berwenang atas gudang asal pengiriman.
     */
    public function validasiPenyetuju(User|int $penyetuju, Pengiriman $pengiriman): User
    {
        $modelPenyetuju = $penyetuju instanceof User
            ? $penyetuju
            : User::find($penyetuju);

        if ($modelPenyetuju === null || $modelPenyetuju->status !== StatusAkun::Aktif) {
            throw ValidationException::withMessages([
                'penyetuju_id' => ['Akun penyetuju tidak ditemukan atau sedang tidak aktif.'],
            ]);
        }

        if ($modelPenyetuju->isSuperadmin()) {
            return $modelPenyetuju;
        }

        if (! $modelPenyetuju->isPengelolaInstansi()) {
            throw ValidationException::withMessages([
                'penyetuju_id' => ['Hanya Pengelola Instansi atau Superadmin yang dapat menyetujui pengiriman.'],
            ]);
        }

        $pengiriman->loadMissing('gudangAsal');
        $instansiGudangId = $pengiriman->gudangAsal?->instansi_id;

        if ($instansiGudangId === null || ! $modelPenyetuju->menguasaiInstansi((int) $instansiGudangId)) {
            throw ValidationException::withMessages([
                'penyetuju_id' => ['Penyetuju hanya dapat menyetujui pengiriman dari gudang milik instansinya.'],
            ]);
        }

        return $modelPenyetuju;
    }

    /**
     * Pastikan pengiriman masih berstatus DIRENCANAKAN, gudang dan instansi asal aktif,
     * memiliki detail komoditas yang valid, dan belum memiliki cadangan stok aktif.
     */
    public function validasiStatusDanDetail(Pengiriman $pengiriman): void
    {
        if ($pengiriman->status !== Pengiriman::STATUS_DIRENCANAKAN) {
            throw ValidationException::withMessages([
                'status' => ['Hanya pengiriman berstatus Direncanakan yang dapat disetujui.'],
            ]);
        }

        $pengiriman->loadMissing(['gudangAsal.instansi', 'detail']);

        if ($pengiriman->gudangAsal === null || ! $pengiriman->gudangAsal->aktif) {
            throw ValidationException::withMessages([
                'gudang_asal_id' => ['Gudang asal pengiriman tidak ditemukan atau sedang tidak aktif.'],
            ]);
        }

        if ($pengiriman->gudangAsal->instansi === null || ! (bool) $pengiriman->gudangAsal->instansi->aktif) {
            throw ValidationException::withMessages([
                'gudang_asal_id' => ['Instansi pemilik gudang asal sedang tidak aktif.'],
            ]);
        }

        if ($pengiriman->detail->isEmpty()) {
            throw ValidationException::withMessages([
                'detail' => ['Pengiriman wajib memiliki minimal satu item komoditas untuk disetujui.'],
            ]);
        }

        foreach ($pengiriman->detail as $item) {
            $jumlah = number_format((float) $item->jumlah_dikirim, 3, '.', '');
            if (bccomp($jumlah, '0.000', 3) <= 0) {
                throw ValidationException::withMessages([
                    'detail' => ['Jumlah dikirim pada setiap komoditas harus lebih besar dari nol.'],
                ]);
            }
        }

        $sudahAdaCadanganAktif = Cadangan::query()
            ->where('pengiriman_id', $pengiriman->id)
            ->aktif()
            ->exists();

        if ($sudahAdaCadanganAktif) {
            throw ValidationException::withMessages([
                'cadangan' => ['Pengiriman ini sudah memiliki cadangan stok aktif.'],
            ]);
        }
    }
}
