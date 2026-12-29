<?php

namespace App\Models;

use App\Models\Concerns\ValidatesOnSave;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Cadangan extends Model
{
    use ValidatesOnSave;

    public const STATUS_AKTIF = 'AKTIF';

    public const STATUS_SELESAI = 'SELESAI';

    public const STATUS_BATAL = 'BATAL';

    protected $table = 'cadangan';

    protected $fillable = [
        'stok_id',
        'pengiriman_id',
        'jumlah',
        'status',
        'dibuat_pada',
        'selesai_pada',
        'is_contoh',
    ];

    protected function casts(): array
    {
        return [
            'jumlah' => 'decimal:3',
            'dibuat_pada' => 'datetime',
            'selesai_pada' => 'datetime',
            'is_contoh' => 'boolean',
        ];
    }

    protected function aturanSimpan(): array
    {
        return [
            'stok_id' => ['required', 'integer'],
            'pengiriman_id' => ['required', 'integer'],
            'jumlah' => ['required', 'numeric', 'min:0'],
            'status' => ['required', 'string'],
        ];
    }

    public function stok(): BelongsTo
    {
        return $this->belongsTo(Stok::class, 'stok_id');
    }

    public function pengiriman(): BelongsTo
    {
        return $this->belongsTo(Pengiriman::class, 'pengiriman_id');
    }

    public function scopeAktif(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_AKTIF);
    }

    public function scopeBatal(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_BATAL);
    }

    public function adalahAktif(): bool
    {
        return $this->status === self::STATUS_AKTIF;
    }
}
