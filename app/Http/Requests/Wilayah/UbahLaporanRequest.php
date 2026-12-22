<?php

namespace App\Http\Requests\Wilayah;

use App\Models\Laporan;

/**
 * PSKE-120 · Validasi ubah laporan DRAF oleh Kepala Wilayah.
 *
 * Laporan wilayah lain ditolak di sini sebelum validasi. Syarat status DRAF
 * dicek di controller supaya pengguna diarahkan kembali ke detail dengan pesan.
 */
class UbahLaporanRequest extends LaporanRequest
{
    public function authorize(): bool
    {
        $laporan = $this->route('laporan');

        return $laporan instanceof Laporan && $this->user()->can('view', $laporan);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return $this->aturanDasar();
    }
}
