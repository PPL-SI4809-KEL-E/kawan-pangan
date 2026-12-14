<?php

namespace App\Services;

use App\Models\Pengiriman;
use DateTimeInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

class LayananRencanaPengiriman
{
    public const PREFIX_RESI = 'KP';

    /**
     * Hasilkan nomor resi unik berformat KP-YYYYMMDD-XXXXXX yang belum tercatat pada tabel pengiriman.
     */
    public function buatNomorResiUnik(?DateTimeInterface $waktu = null): string
    {
        $tanggal = ($waktu !== null ? Carbon::instance($waktu) : Carbon::now())->format('Ymd');

        do {
            $kodeAcak = Str::upper(Str::random(6));
            $nomorResi = sprintf('%s-%s-%s', self::PREFIX_RESI, $tanggal, $kodeAcak);
        } while (Pengiriman::where('no_resi', $nomorResi)->exists());

        return $nomorResi;
    }
}
