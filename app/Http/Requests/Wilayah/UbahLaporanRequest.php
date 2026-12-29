<?php

namespace App\Http\Requests\Wilayah;

use App\Models\Laporan;
use App\Support\AngkaIndonesia;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * PSKE-120 · Validasi ubah laporan DRAF oleh Kepala Wilayah.
 *
 * Laporan wilayah lain ditolak di sini sebelum validasi. Syarat status DRAF
 * dicek di controller supaya pengguna diarahkan kembali ke detail dengan pesan.
 */
class UbahLaporanRequest extends FormRequest
{
    public const MAKS_ITEM = 20;

    public function authorize(): bool
    {
        $laporan = $this->route('laporan');

        return $laporan instanceof Laporan && $this->user()->can('view', $laporan);
    }

    /**
     * Baris item yang komoditas dan jumlahnya sama-sama kosong dianggap baris cadangan
     * di form, jadi dibuang sebelum validasi.
     */
    protected function prepareForValidation(): void
    {
        $detail = collect($this->input('detail', []))
            ->filter(fn ($baris) => is_array($baris))
            ->reject(fn ($baris) => blank($baris['komoditas_id'] ?? null) && blank($baris['jumlah_dibutuhkan'] ?? null))
            ->map(fn ($baris) => [
                'komoditas_id' => $baris['komoditas_id'] ?? null,
                'jumlah_dibutuhkan' => AngkaIndonesia::baca($baris['jumlah_dibutuhkan'] ?? null),
                'stok_dilaporkan' => AngkaIndonesia::baca($baris['stok_dilaporkan'] ?? null),
            ])
            // Nomor baris asli dipertahankan supaya pesan salah isi muncul di baris yang benar.
            ->all();

        $this->merge(['detail' => $detail]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'jenis' => ['required', 'string', Rule::in(array_keys(Laporan::PILIHAN_JENIS))],
            'urgensi' => ['required', 'string', Rule::in(array_keys(Laporan::PILIHAN_URGENSI))],
            'deskripsi' => ['nullable', 'string', 'max:2000'],
            'detail' => ['required', 'array', 'min:1', 'max:'.self::MAKS_ITEM],
            'detail.*.komoditas_id' => ['required', 'integer', 'distinct', Rule::exists('komoditas', 'id')],
            'detail.*.jumlah_dibutuhkan' => ['bail', 'required', 'numeric', 'gt:0', 'max:99999999999', 'decimal:0,3'],
            'detail.*.stok_dilaporkan' => ['bail', 'nullable', 'numeric', 'min:0', 'max:99999999999', 'decimal:0,3'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'jenis.in' => 'Pilih jenis laporan dari daftar.',
            'urgensi.in' => 'Pilih urgensi dari daftar.',
            'detail.required' => 'Isi minimal satu item komoditas.',
            'detail.min' => 'Isi minimal satu item komoditas.',
            'detail.max' => 'Maksimal '.self::MAKS_ITEM.' item komoditas per laporan.',
            'detail.*.komoditas_id.required' => 'Pilih komoditas untuk setiap item yang diisi.',
            'detail.*.komoditas_id.distinct' => 'Komoditas yang sama tidak boleh dipilih dua kali.',
            'detail.*.komoditas_id.exists' => 'Komoditas tidak ditemukan.',
            'detail.*.jumlah_dibutuhkan.required' => 'Isi jumlah dibutuhkan untuk setiap item.',
            'detail.*.jumlah_dibutuhkan.numeric' => 'Jumlah dibutuhkan harus berupa angka, misalnya 1000 atau 12,5.',
            'detail.*.jumlah_dibutuhkan.max' => 'Jumlah dibutuhkan terlalu besar.',
            'detail.*.jumlah_dibutuhkan.gt' => 'Jumlah dibutuhkan harus lebih dari 0.',
            'detail.*.jumlah_dibutuhkan.decimal' => 'Jumlah dibutuhkan maksimal 3 angka desimal.',
            'detail.*.stok_dilaporkan.numeric' => 'Stok dilaporkan harus berupa angka, misalnya 1000 atau 12,5.',
            'detail.*.stok_dilaporkan.max' => 'Stok dilaporkan terlalu besar.',
            'detail.*.stok_dilaporkan.min' => 'Stok dilaporkan tidak boleh negatif.',
            'detail.*.stok_dilaporkan.decimal' => 'Stok dilaporkan maksimal 3 angka desimal.',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'detail.*.komoditas_id' => 'komoditas',
            'detail.*.jumlah_dibutuhkan' => 'jumlah dibutuhkan',
            'detail.*.stok_dilaporkan' => 'stok dilaporkan',
        ];
    }
}
