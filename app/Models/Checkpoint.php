<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Checkpoint extends Model
{
    public const JENIS_BERANGKAT = 'BERANGKAT';

    public const JENIS_PERJALANAN = 'PERJALANAN';

    public const JENIS_TIBA = 'TIBA';

    protected $table = 'checkpoint';

    protected $fillable = [
        'pengiriman_id',
        'jenis',
        'lokasi',
        'lat',
        'lng',
        'waktu',
        'foto',
        'catatan',
        'petugas_id',
    ];

    protected function casts(): array
    {
        return [
            'lat' => 'decimal:7',
            'lng' => 'decimal:7',
            'waktu' => 'datetime',
        ];
    }

    public function pengiriman(): BelongsTo
    {
        return $this->belongsTo(Pengiriman::class, 'pengiriman_id');
    }

    public function petugas(): BelongsTo
    {
        return $this->belongsTo(User::class, 'petugas_id');
    }

    public function labelJenis(): string
    {
        return match ($this->jenis) {
            self::JENIS_BERANGKAT => 'Berangkat dari gudang',
            self::JENIS_TIBA => 'Tiba di tujuan',
            default => 'Checkpoint perjalanan',
        };
    }
}
