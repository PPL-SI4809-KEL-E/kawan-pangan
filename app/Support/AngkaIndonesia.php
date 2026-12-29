<?php

namespace App\Support;

/**
 * PSKE-167 · Baca dan tulis angka gaya Indonesia di formulir.
 */
class AngkaIndonesia
{
    /**
     * Titik dibaca sebagai pemisah ribuan (1.000 menjadi 1000) dan koma sebagai desimal (12,5 menjadi 12.5).
     */
    public static function baca(mixed $nilai): mixed
    {
        if (! is_string($nilai)) {
            return $nilai;
        }

        $nilai = trim($nilai);

        if (preg_match('/^[1-9]\d{0,2}(\.\d{3})+(,\d+)?$/', $nilai)) {
            $nilai = str_replace('.', '', $nilai);
        }

        return $nilai === '' ? null : str_replace(',', '.', $nilai);
    }

    /**
     * Isi kolom formulir: tanpa titik ribuan dan tanpa nol berlebih (432.000 dari database menjadi 432).
     */
    public static function isian(mixed $nilai): string
    {
        return $nilai === null || $nilai === ''
            ? ''
            : rtrim(rtrim(number_format((float) $nilai, 3, ',', ''), '0'), ',');
    }

    /**
     * Angka untuk dibaca: 4500 menjadi 4.500.
     */
    public static function tampil(mixed $nilai): string
    {
        return rtrim(rtrim(number_format((float) $nilai, 3, ',', '.'), '0'), ',');
    }
}
