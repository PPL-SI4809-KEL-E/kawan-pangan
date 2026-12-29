<?php

namespace App\Services;

use App\Enums\Role;
use App\Enums\StatusAkun;
use App\Models\Notifikasi;
use App\Models\Stok;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * PBI-29 / PSKE-160 · Kirim notifikasi ke pengelola instansi saat status stok gudang
 * berubah menjadi KRITIS, tanpa notifikasi berulang selama status tetap KRITIS.
 */
class LayananNotifikasiStok
{
    public function statusStok(int $stokId, LayananEstimasiStok $estimasi): ?string
    {
        $acuan = Carbon::today();
        $baris = $estimasi->denganTotalPeriode(Stok::query()->whereKey($stokId), $acuan)->get();

        if ($baris->isEmpty()) {
            return null;
        }

        return $estimasi->ringkas($baris, $acuan)['status'] ?? null;
    }

    public function beritahuJikaJadiKritis(Stok $stok, ?string $statusSebelum, ?string $statusSesudah): void
    {
        if ($statusSebelum === LayananEstimasiStok::STATUS_KRITIS || $statusSesudah !== LayananEstimasiStok::STATUS_KRITIS) {
            return;
        }

        $stok->loadMissing(['gudang:id,instansi_id,nama', 'komoditas:id,nama']);
        $gudang = $stok->gudang;
        $komoditas = $stok->komoditas;

        if (! $gudang || ! $komoditas || ! $gudang->instansi_id) {
            return;
        }

        $penerimaIds = User::query()
            ->where('role', Role::BadanResmi->value)
            ->where('status', StatusAkun::Aktif->value)
            ->where('jabatan', User::JABATAN_PENGELOLA)
            ->where('instansi_id', $gudang->instansi_id)
            ->pluck('id');

        if ($penerimaIds->isEmpty()) {
            return;
        }

        $pesan = Str::limit("Stok {$komoditas->nama} di {$gudang->nama} berstatus kritis.", 255, '');
        $tautan = route('panel.instansi.stok.index', ['gudang' => $gudang->id], false);
        $waktu = now();

        foreach ($penerimaIds as $penerimaId) {
            Notifikasi::create([
                'penerima_id' => $penerimaId,
                'jenis' => Notifikasi::JENIS_STOK_KRITIS,
                'pesan' => $pesan,
                'tautan' => $tautan,
                'dibaca' => false,
                'dibuat_pada' => $waktu,
            ]);
        }
    }
}
