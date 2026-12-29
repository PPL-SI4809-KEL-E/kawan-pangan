<?php

namespace App\Http\Requests;

use App\Models\Pengiriman;
use App\Support\AngkaIndonesia;
use Illuminate\Foundation\Http\FormRequest;

class RencanaPengirimanRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', Pengiriman::class) ?? false;
    }

    protected function prepareForValidation(): void
    {
        $detail = $this->input('detail');
        if (! is_array($detail)) {
            return;
        }

        $this->merge(['detail' => array_map(
            fn ($baris) => is_array($baris) && array_key_exists('jumlah_dikirim', $baris)
                ? ['jumlah_dikirim' => AngkaIndonesia::baca($baris['jumlah_dikirim'])] + $baris
                : $baris,
            array_values($detail),
        )]);
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'laporan_id' => ['required', 'integer', 'exists:laporan,id'],
            'gudang_asal_id' => ['required', 'integer', 'exists:gudang,id'],
            'petugas_id' => ['required', 'integer', 'exists:users,id'],
            'jadwal_berangkat' => ['required', 'date'],
            'estimasi_tiba' => ['nullable', 'date', 'after_or_equal:jadwal_berangkat'],
            'detail' => ['required', 'array', 'min:1'],
            'detail.*.komoditas_id' => ['required', 'integer', 'distinct', 'exists:komoditas,id'],
            'detail.*.jumlah_dikirim' => ['required', 'numeric', 'gt:0', 'decimal:0,3', 'max:99999999999'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'laporan_id.required' => 'Pilih laporan kebutuhan yang sudah diverifikasi.',
            'laporan_id.exists' => 'Laporan kebutuhan tidak ditemukan.',
            'gudang_asal_id.required' => 'Pilih gudang asal pengiriman.',
            'gudang_asal_id.exists' => 'Gudang asal tidak ditemukan.',
            'petugas_id.required' => 'Pilih petugas pengantar dari instansi terkait.',
            'petugas_id.exists' => 'Petugas pengantar tidak ditemukan.',
            'jadwal_berangkat.required' => 'Isi jadwal keberangkatan pengiriman.',
            'jadwal_berangkat.date' => 'Format jadwal keberangkatan tidak valid.',
            'estimasi_tiba.date' => 'Format estimasi tiba tidak valid.',
            'estimasi_tiba.after_or_equal' => 'Estimasi tiba tidak boleh lebih awal daripada jadwal berangkat.',
            'detail.required' => 'Tambahkan minimal satu item komoditas untuk dikirim.',
            'detail.min' => 'Tambahkan minimal satu item komoditas untuk dikirim.',
            'detail.*.komoditas_id.required' => 'Pilih komoditas pada setiap baris item.',
            'detail.*.komoditas_id.distinct' => 'Komoditas tidak boleh duplikat dalam satu rencana pengiriman.',
            'detail.*.komoditas_id.exists' => 'Komoditas tidak ditemukan pada data master.',
            'detail.*.jumlah_dikirim.required' => 'Isi jumlah dikirim pada setiap baris item.',
            'detail.*.jumlah_dikirim.numeric' => 'Jumlah dikirim harus berupa angka.',
            'detail.*.jumlah_dikirim.gt' => 'Jumlah dikirim harus lebih besar dari nol.',
            'detail.*.jumlah_dikirim.decimal' => 'Jumlah dikirim paling banyak 3 angka di belakang koma.',
            'detail.*.jumlah_dikirim.max' => 'Jumlah dikirim terlalu besar.',
        ];
    }
}
