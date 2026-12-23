<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Notifikasi di dalam aplikasi. Saat ini dipakai untuk hasil pemeriksaan laporan (PBI-20).
 */
class Notifikasi extends Model
{
    public const JENIS_STATUS_LAPORAN = 'STATUS_LAPORAN';

    protected $table = 'notifikasi';

    protected $fillable = ['penerima_id', 'jenis', 'pesan', 'tautan', 'dibaca', 'dibuat_pada'];

    protected function casts(): array
    {
        return [
            'dibaca' => 'boolean',
            'dibuat_pada' => 'datetime',
        ];
    }

    public function penerima(): BelongsTo
    {
        return $this->belongsTo(User::class, 'penerima_id');
    }
}
