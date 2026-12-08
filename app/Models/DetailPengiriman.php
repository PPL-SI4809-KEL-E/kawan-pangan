<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DetailPengiriman extends Model
{
    protected $table = 'detail_pengiriman';

    protected $fillable = [
        'pengiriman_id',
        'komoditas_id',
        'jumlah_dikirim',
    ];

    protected function casts(): array
    {
        return [
            'jumlah_dikirim' => 'decimal:3',
        ];
    }

    public function pengiriman(): BelongsTo
    {
        return $this->belongsTo(Pengiriman::class, 'pengiriman_id');
    }

    public function komoditas(): BelongsTo
    {
        return $this->belongsTo(Komoditas::class, 'komoditas_id');
    }
}
