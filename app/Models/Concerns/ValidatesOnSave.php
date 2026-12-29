<?php

namespace App\Models\Concerns;

use Illuminate\Support\Facades\Validator;

/**
 * Menjalankan validasi atribut model secara otomatis sebelum disimpan.
 */
trait ValidatesOnSave
{
    protected static function bootValidatesOnSave(): void
    {
        static::saving(function (self $model): void {
            Validator::make(
                $model->getAttributes(),
                $model->aturanSimpan()
            )->validate();
        });
    }

    /**
     * Aturan validasi atribut model saat disimpan.
     *
     * @return array<string, mixed>
     */
    abstract protected function aturanSimpan(): array;
}
