<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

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

    /**
     * Cuplikan isi untuk daftar artikel, tanpa penanda subjudul (##) dan poin (-).
     */
    public function cuplikan(int $panjang): string
    {
        return Str::limit((string) preg_replace('/^\s*(#{1,6}|[-*])\s+/m', '', (string) $this->isi), $panjang);
    }

    public function scopeTerbit(Builder $query): Builder
    {
        return $query->where('terbit', true);
    }
}
