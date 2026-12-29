<?php

namespace App\Http\Requests\Wilayah;

use App\Models\Laporan;
use App\Support\BatasUnggahan;
use Illuminate\Validation\Rule;

/**
 * PSKE-115 / PSKE-116 · Validasi buat laporan kebutuhan beserta lampiran opsional.
 * Aturan item komoditas sama dengan form ubah supaya keduanya tidak berbeda.
 */
class BuatLaporanRequest extends UbahLaporanRequest
{
    public const AKSI_DRAF = 'draf';

    public const AKSI_AJUKAN = 'ajukan';

    public const MAKS_LAMPIRAN = 3;

    public function authorize(): bool
    {
        return $this->user()?->can('create', Laporan::class) ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return parent::rules() + [
            'aksi' => ['required', Rule::in([self::AKSI_DRAF, self::AKSI_AJUKAN])],
            'lampiran' => ['nullable', 'array', 'max:'.self::MAKS_LAMPIRAN],
            'lampiran.*' => ['file', 'mimes:pdf,jpg,jpeg,png', 'max:'.BatasUnggahan::KB],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return parent::messages() + [
            'aksi.*' => 'Pilih simpan sebagai draf atau ajukan laporan.',
            'lampiran.max' => 'Maksimal '.self::MAKS_LAMPIRAN.' berkas lampiran.',
            'lampiran.*.mimes' => 'Lampiran harus berformat PDF, JPG, atau PNG.',
            'lampiran.*.max' => 'Ukuran setiap lampiran maksimal '.BatasUnggahan::LABEL.'.',
            'lampiran.*.uploaded' => 'Lampiran gagal diunggah. Pastikan ukurannya maksimal '.BatasUnggahan::LABEL.'.',
        ];
    }
}
