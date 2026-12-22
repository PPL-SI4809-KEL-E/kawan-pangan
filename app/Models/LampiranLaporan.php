<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * PBI-19 · Berkas lampiran laporan. Disimpan di disk privat dan hanya bisa
 * diunduh lewat route yang dicek LaporanPolicy.
 */
class LampiranLaporan extends Model
{
    public const DISK = 'local';

    protected $table = 'lampiran_laporan';

    protected $fillable = ['laporan_id', 'path_file', 'jenis_file', 'diunggah_pada'];

    protected function casts(): array
    {
        return ['diunggah_pada' => 'datetime'];
    }

    public function laporan(): BelongsTo
    {
        return $this->belongsTo(Laporan::class, 'laporan_id');
    }

    /**
     * Nama berkas yang ditampilkan ke pengguna (tanpa folder penyimpanan).
     */
    public function namaBerkas(): string
    {
        return basename((string) $this->path_file);
    }
}
