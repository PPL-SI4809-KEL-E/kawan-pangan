<?php

namespace App\Support;

/**
 * PSKE-167 · Satu batas ukuran untuk semua berkas yang diunggah.
 * Server PHP juga harus mengizinkannya lewat upload_max_filesize dan post_max_size.
 */
class BatasUnggahan
{
    /** Dalam kilobyte, sesuai aturan validasi "max" untuk berkas. */
    public const KB = 102400;

    public const LABEL = '100 MB';
}
