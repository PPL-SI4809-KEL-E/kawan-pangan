<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Kontak extends Model
{
    protected $table = 'kontak';

    protected $fillable = [
        'kode_wilayah',
        'instansi_id',
        'nama',
        'jabatan',
        'telepon',
        'email',
        'is_contoh',
    ];

    protected function casts(): array
    {
        return [
            'is_contoh' => 'boolean',
        ];
    }

    public function wilayah(): BelongsTo
    {
        return $this->belongsTo(Wilayah::class, 'kode_wilayah', 'kode');
    }

    public function instansi(): BelongsTo
    {
        return $this->belongsTo(Instansi::class, 'instansi_id');
    }
}
