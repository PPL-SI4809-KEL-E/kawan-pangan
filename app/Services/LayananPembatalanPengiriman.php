<?php

namespace App\Services;

use App\Enums\StatusAkun;
use App\Models\Pengiriman;
use App\Models\User;
use Illuminate\Validation\ValidationException;

class LayananPembatalanPengiriman
{
    public const PANJANG_MAKS_ALASAN = 255;

    /**
     * Pastikan pembatal adalah Superadmin aktif atau Pengelola Instansi aktif
     * yang berwenang atas gudang asal pengiriman.
     */
    public function validasiPembatal(User|int $pembatal, Pengiriman $pengiriman): User
    {
        $modelPembatal = $pembatal instanceof User
            ? $pembatal
            : User::find($pembatal);

        if ($modelPembatal === null || $modelPembatal->status !== StatusAkun::Aktif) {
            throw ValidationException::withMessages([
                'pembatal_id' => ['Akun pembatal tidak ditemukan atau sedang tidak aktif.'],
            ]);
        }

        if ($modelPembatal->isSuperadmin()) {
            return $modelPembatal;
        }

        if (! $modelPembatal->isPengelolaInstansi()) {
            throw ValidationException::withMessages([
                'pembatal_id' => ['Hanya Pengelola Instansi atau Superadmin yang dapat membatalkan pengiriman.'],
            ]);
        }

        $pengiriman->loadMissing('gudangAsal');
        $instansiGudangId = $pengiriman->gudangAsal?->instansi_id;

        if ($instansiGudangId === null || ! $modelPembatal->menguasaiInstansi((int) $instansiGudangId)) {
            throw ValidationException::withMessages([
                'pembatal_id' => ['Pembatal hanya dapat membatalkan pengiriman dari gudang milik instansinya.'],
            ]);
        }

        return $modelPembatal;
    }
}
