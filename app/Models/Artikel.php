<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Artikel extends Model
{
    protected $table = 'artikel';

    protected $fillable = [
        'penulis_id',
        'judul',
        'isi',
        'kategori',
        'terbit',
        'diterbitkan_pada',
        'is_contoh',
    ];

    protected function casts(): array
    {
        return [
            'terbit' => 'boolean',
            'diterbitkan_pada' => 'datetime',
            'is_contoh' => 'boolean',
        ];
    }

    public function penulis(): BelongsTo
    {
        return $this->belongsTo(User::class, 'penulis_id');
    }

    public function scopeTerbit(Builder $query): Builder
    {
        return $query->where('terbit', true);
    }
}
