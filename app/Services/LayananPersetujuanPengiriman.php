<?php

namespace App\Services;

use App\Enums\StatusAkun;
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
}
