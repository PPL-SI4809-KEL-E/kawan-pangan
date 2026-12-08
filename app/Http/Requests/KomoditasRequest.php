<?php

namespace App\Http\Requests;

use App\Models\Komoditas;
use Closure;
use Illuminate\Foundation\Http\FormRequest;

class KomoditasRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Semua rute dilindungi middleware SuperadminAktif.
        return true;
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('nama'))) {
            $this->merge(['nama' => Komoditas::rapikanNama($this->input('nama'))]);
        }

        // Kebutuhan per kapita: terima koma desimal (0,205) dan kosong berarti belum diatur.
        $kebutuhan = $this->input('kebutuhan_per_kapita_harian');
        if (is_string($kebutuhan)) {
            $kebutuhan = trim($kebutuhan);
            $this->merge(['kebutuhan_per_kapita_harian' => $kebutuhan === '' ? null : str_replace(',', '.', $kebutuhan)]);
        }
    }

    public function rules(): array
    {
        return [
            'nama' => ['bail', 'required', 'string', 'max:150', function (string $attribute, mixed $value, Closure $fail) {
                $id = $this->route('komoditas')?->id;
                if (Komoditas::where('nama_unik', mb_strtolower($value, 'UTF-8'))
                    ->when($id, fn ($query) => $query->where('id', '!=', $id))->exists()) {
                    $fail('Nama komoditas sudah digunakan.');
                }
            }],
            'satuan' => ['required', 'string', 'max:30'],
            'kebutuhan_per_kapita_harian' => ['nullable', 'numeric', 'gt:0', 'max:1000', 'decimal:0,3'],
        ];
    }

    public function messages(): array
    {
        return [
            'nama.required' => 'Nama komoditas wajib diisi.',
            'nama.string' => 'Nama komoditas harus berupa teks.',
            'nama.max' => 'Nama komoditas maksimal 150 karakter.',
            'satuan.required' => 'Satuan wajib diisi.',
            'satuan.string' => 'Satuan harus berupa teks.',
            'satuan.max' => 'Satuan maksimal 30 karakter.',
            'kebutuhan_per_kapita_harian.numeric' => 'Kebutuhan per kapita harus berupa angka.',
            'kebutuhan_per_kapita_harian.gt' => 'Kebutuhan per kapita harus lebih dari 0.',
            'kebutuhan_per_kapita_harian.max' => 'Kebutuhan per kapita maksimal 1000 per orang per hari.',
            'kebutuhan_per_kapita_harian.decimal' => 'Kebutuhan per kapita maksimal 3 angka di belakang koma.',
        ];
    }
}
