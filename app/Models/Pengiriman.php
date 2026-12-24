<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Pengiriman extends Model
{
    public const STATUS_DIRENCANAKAN = 'DIRENCANAKAN';

    public const STATUS_DISETUJUI = 'DISETUJUI';

    public const STATUS_DIKIRIM = 'DIKIRIM';

    public const STATUS_TIBA = 'TIBA';

    public const STATUS_SELESAI = 'SELESAI';

    public const STATUS_DIBATALKAN = 'DIBATALKAN';

    /**
     * Daftar status pengiriman yang masih diperbolehkan untuk dibatalkan.
     *
     * @var list<string>
     */
    public const STATUS_BISA_DIBATALKAN = [
        self::STATUS_DIRENCANAKAN,
        self::STATUS_DISETUJUI,
    ];

    protected $table = 'pengiriman';

    protected $fillable = [
        'no_resi',
        'laporan_id',
        'gudang_asal_id',
        'kode_wilayah_tujuan',
        'pembuat_id',
        'penyetuju_id',
        'petugas_id',
        'jadwal_berangkat',
        'estimasi_tiba',
        'status',
        'disetujui_pada',
        'berangkat_pada',
        'alasan_batal',
        'is_contoh',
    ];

    protected function casts(): array
    {
        return [
            'jadwal_berangkat' => 'datetime',
            'draf_penerimaan' => 'array',
            'estimasi_tiba' => 'datetime',
            'disetujui_pada' => 'datetime',
            'berangkat_pada' => 'datetime',
            'is_contoh' => 'boolean',
        ];
    }

    public function laporan(): BelongsTo
    {
        return $this->belongsTo(Laporan::class, 'laporan_id');
    }

    public function gudangAsal(): BelongsTo
    {
        return $this->belongsTo(Gudang::class, 'gudang_asal_id');
    }

    public function gudang(): BelongsTo
    {
        return $this->belongsTo(Gudang::class, 'gudang_asal_id');
    }

    public function wilayahTujuan(): BelongsTo
    {
        return $this->belongsTo(Wilayah::class, 'kode_wilayah_tujuan', 'kode');
    }

    public function pembuat(): BelongsTo
    {
        return $this->belongsTo(User::class, 'pembuat_id');
    }

    public function penyetuju(): BelongsTo
    {
        return $this->belongsTo(User::class, 'penyetuju_id');
    }

    public function petugas(): BelongsTo
    {
        return $this->belongsTo(User::class, 'petugas_id');
    }

    public function detail(): HasMany
    {
        return $this->hasMany(DetailPengiriman::class, 'pengiriman_id');
    }

    public function checkpoints(): HasMany
    {
        return $this->hasMany(Checkpoint::class, 'pengiriman_id')
            ->orderByDesc('waktu')
            ->orderByDesc('id');
    }

    public function cadangan(): HasMany
    {
        return $this->hasMany(Cadangan::class, 'pengiriman_id');
    }

    public function cadanganAktif(): HasMany
    {
        return $this->hasMany(Cadangan::class, 'pengiriman_id')
            ->where('status', Cadangan::STATUS_AKTIF);
    }

    /**
     * Periksa apakah pengiriman masih berada pada status yang boleh dibatalkan.
     */
    public function bisaDibatalkan(): bool
    {
        return in_array($this->status, self::STATUS_BISA_DIBATALKAN, true);
    }

    /**
     * Label dan kelas badge v3 untuk status pengiriman.
     *
     * @return array{label: string, kelas: string}
     */
    public function infoStatus(): array
    {
        return match ($this->status) {
            self::STATUS_DISETUJUI => ['label' => 'Siap berangkat', 'kelas' => 'badge-info'],
            self::STATUS_DIKIRIM => ['label' => 'Dalam perjalanan', 'kelas' => 'badge-waspada'],
            self::STATUS_TIBA => ['label' => 'Tiba di tujuan', 'kelas' => 'badge-aman'],
            self::STATUS_SELESAI => ['label' => 'Selesai diterima', 'kelas' => 'badge-aman'],
            self::STATUS_DIBATALKAN => ['label' => 'Dibatalkan', 'kelas' => 'badge-kritis'],
            default => ['label' => 'Direncanakan', 'kelas' => 'badge-netral'],
        };
    }

    /**
     * Filter pengiriman sesuai hak akses pengguna.
     */
    public function scopeUntukPengguna(Builder $query, User $user): Builder
    {
        if ($user->isSuperadmin()) {
            return $query;
        }

        if ($user->isBadanResmi() && $user->instansi_id !== null) {
            $instansiId = (int) $user->instansi_id;

            return $query->where(function (Builder $sub) use ($user, $instansiId) {
                $sub->whereHas('gudangAsal', fn (Builder $g) => $g->where('instansi_id', $instansiId))
                    ->orWhere('petugas_id', $user->id);
            });
        }

        $kode = trim((string) $user->kode_wilayah);
        if ($user->isKepalaWilayah() && $kode !== '') {
            return $query->where(function (Builder $sub) use ($kode) {
                $sub->where('kode_wilayah_tujuan', $kode)
                    ->orWhere('kode_wilayah_tujuan', 'like', $kode.'.%');
            });
        }

        return $query->whereRaw('1 = 0');
    }
}
