<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * PBI-19 · Rincian komoditas yang dibutuhkan dalam satu laporan.
 */
class DetailLaporan extends Model
{
    protected $table = 'detail_laporan';

    protected $fillable = ['laporan_id', 'komoditas_id', 'jumlah_dibutuhkan', 'stok_dilaporkan'];

    protected function casts(): array
    {
        return [
            'jumlah_dibutuhkan' => 'decimal:3',
            'stok_dilaporkan' => 'decimal:3',
        ];
    }

    public function laporan(): BelongsTo
    {
        return $this->belongsTo(Laporan::class, 'laporan_id');
    }

    public function komoditas(): BelongsTo
    {
        return $this->belongsTo(Komoditas::class, 'komoditas_id');
    }
}
