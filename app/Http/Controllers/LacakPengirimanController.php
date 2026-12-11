<?php

namespace App\Http\Controllers;

use App\Models\Pengiriman;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * PBI-25 · Lacak pengiriman publik dengan nomor resi (PSKE-143).
 *
 * Halaman ini terbuka tanpa login. Yang ditampilkan hanya data operasional
 * pengiriman (status, asal, tujuan, muatan, waktu). Nama, akun, foto, catatan,
 * dan koordinat petugas tidak pernah dikirim ke tampilan.
 */
class LacakPengirimanController extends Controller
{
    public const PANJANG_MAKS_RESI = 50;

    public function index(Request $request): Response
    {
        $resi = $this->rapikanResi($request->query('resi'));
        $pengiriman = null;
        $tidakDitemukan = false;
        $formatSalah = false;

        if ($resi !== null) {
            if (! preg_match('/^[A-Z0-9][A-Z0-9\-\/]{2,'.(self::PANJANG_MAKS_RESI - 1).'}$/', $resi)) {
                $formatSalah = true;
            } else {
                $pengiriman = Pengiriman::query()
                    ->where('no_resi', $resi)
                    ->with([
                        'gudangAsal:id,nama,kode_wilayah,instansi_id',
                        'gudangAsal.instansi:id,nama',
                        'gudangAsal.wilayah:kode,nama',
                        'wilayahTujuan:kode,nama,kode_induk',
                        'wilayahTujuan.induk:kode,nama',
                        'detail:id,pengiriman_id,komoditas_id,jumlah_dikirim',
                        'detail.komoditas:id,nama,satuan',
                        // Hanya kolom publik checkpoint: tanpa petugas_id, foto, catatan, dan koordinat.
                        'checkpoints' => fn ($q) => $q->select(['id', 'pengiriman_id', 'jenis', 'lokasi', 'waktu']),
                    ])
                    ->first();

                $tidakDitemukan = $pengiriman === null;
            }
        }

        $status = match (true) {
            $tidakDitemukan => 404,
            $formatSalah => 422,
            default => 200,
        };

        return response()->view('lacak.index', [
            'resi' => $resi,
            'pengiriman' => $pengiriman,
            'tidakDitemukan' => $tidakDitemukan,
            'formatSalah' => $formatSalah,
        ], $status);
    }

    /**
     * Rapikan input resi: buang spasi dan ubah ke huruf besar, supaya
     * "krm-2026-0001 " tetap cocok dengan KRM-2026-0001.
     */
    private function rapikanResi(mixed $nilai): ?string
    {
        if (! is_string($nilai)) {
            return null;
        }

        $nilai = strtoupper((string) preg_replace('/\s+/', '', $nilai));

        return $nilai === '' ? null : mb_substr($nilai, 0, self::PANJANG_MAKS_RESI + 1);
    }
}
