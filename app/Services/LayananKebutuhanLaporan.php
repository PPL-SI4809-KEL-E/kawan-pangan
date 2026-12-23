<?php

namespace App\Services;

use App\Models\Laporan;
use App\Models\Pengiriman;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Hitung kebutuhan laporan per komoditas secara kumulatif: berapa yang sudah diterima,
 * berapa yang masih dalam pengiriman, dan berapa yang belum dibuatkan rencana.
 *
 * Dipakai rencana pengiriman (PBI-21), penerimaan (PBI-23), dan pantauan laporan (PBI-19).
 */
class LayananKebutuhanLaporan
{
    /**
     * @return Collection<int, array{dibutuhkan: string, diterima: string, berjalan: string, sisa: string, belum_direncanakan: string}>
     */
    public function ringkas(Laporan $laporan): Collection
    {
        $diterima = $this->jumlahkan(
            DB::table('detail_penerimaan')
                ->join('penerimaan', 'penerimaan.id', '=', 'detail_penerimaan.penerimaan_id')
                ->join('pengiriman', 'pengiriman.id', '=', 'penerimaan.pengiriman_id')
                ->where('pengiriman.laporan_id', $laporan->id)
                ->get(['komoditas_id', 'jumlah_diterima as jumlah'])
        );
        $berjalan = $this->jumlahkan(
            DB::table('detail_pengiriman')
                ->join('pengiriman', 'pengiriman.id', '=', 'detail_pengiriman.pengiriman_id')
                ->where('pengiriman.laporan_id', $laporan->id)
                ->whereNotIn('pengiriman.status', [Pengiriman::STATUS_SELESAI, Pengiriman::STATUS_DIBATALKAN])
                ->get(['komoditas_id', 'jumlah_dikirim as jumlah'])
        );
        $dibutuhkan = $this->jumlahkan(
            DB::table('detail_laporan')
                ->where('laporan_id', $laporan->id)
                ->orderBy('id')
                ->get(['komoditas_id', 'jumlah_dibutuhkan as jumlah'])
        );

        return collect($dibutuhkan)->map(function (string $butuh, int $komoditasId) use ($diterima, $berjalan): array {
            $masuk = $diterima[$komoditasId] ?? '0.000';
            $jalan = $berjalan[$komoditasId] ?? '0.000';
            $sisa = $this->minimalNol(bcsub($butuh, $masuk, 3));

            return [
                'dibutuhkan' => $butuh,
                'diterima' => $masuk,
                'berjalan' => $jalan,
                'sisa' => $sisa,
                'belum_direncanakan' => $this->minimalNol(bcsub($sisa, $jalan, 3)),
            ];
        });
    }

    /**
     * Laporan tanpa rincian item dianggap terpenuhi karena tidak ada kebutuhan yang bisa dihitung.
     */
    public function terpenuhi(Laporan $laporan): bool
    {
        return $this->ringkas($laporan)->every(fn (array $item): bool => bccomp($item['sisa'], '0', 3) === 0);
    }

    /**
     * @param  Collection<int, object>  $baris
     * @return array<int, string>
     */
    private function jumlahkan(Collection $baris): array
    {
        $total = [];
        foreach ($baris as $item) {
            $id = (int) $item->komoditas_id;
            $total[$id] = bcadd($total[$id] ?? '0', number_format((float) $item->jumlah, 3, '.', ''), 3);
        }

        return $total;
    }

    private function minimalNol(string $nilai): string
    {
        return bccomp($nilai, '0', 3) < 0 ? '0.000' : $nilai;
    }
}
