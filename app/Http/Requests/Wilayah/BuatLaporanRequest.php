<?php

namespace App\Http\Requests\Wilayah;

use App\Models\Laporan;
use Illuminate\Validation\Rule;

/**
 * PSKE-115 & PSKE-116 · Validasi buat/ajukan laporan kebutuhan oleh Kepala Wilayah.
 */
class BuatLaporanRequest extends LaporanRequest
{
    public const MAKS_LAMPIRAN = 5;

    public const MAKS_UKURAN_KB = 5120;

    public function authorize(): bool
    {
        return $this->user()?->can('create', Laporan::class) ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return array_merge($this->aturanDasar(), [
            'aksi' => ['nullable', 'string', Rule::in(['draf', 'ajukan'])],
            'lampiran' => ['nullable', 'array', 'max:'.self::MAKS_LAMPIRAN],
            'lampiran.*' => ['file', 'mimes:pdf,jpg,jpeg', 'max:'.self::MAKS_UKURAN_KB],
        ]);
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return array_merge(parent::messages(), [
            'lampiran.max' => 'Maksimal '.self::MAKS_LAMPIRAN.' berkas lampiran per laporan.',
            'lampiran.*.file' => 'Lampiran harus berupa berkas yang valid.',
            'lampiran.*.mimes' => 'Lampiran harus berformat PDF atau JPG.',
            'lampiran.*.max' => 'Ukuran setiap lampiran maksimal 5 MB.',
        ]);
    }
}
