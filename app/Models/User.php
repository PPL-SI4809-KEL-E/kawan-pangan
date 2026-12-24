<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use App\Enums\Role;
use App\Enums\StatusAkun;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
        'role',
        'no_hp',
        'kode_wilayah',
        'instansi_id',
        // "status" sengaja tidak fillable: akun baru selalu MENUNGGU dan hanya
        // Superadmin yang mengubahnya saat verifikasi (PBI-06).
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'role' => Role::class,
            'status' => StatusAkun::class,
            'diverifikasi_pada' => 'datetime',
        ];
    }

    /**
     * Dokumen pendukung registrasi, misalnya surat tugas (PSKE-5).
     */
    public function dokumenPendukung(): HasMany
    {
        return $this->hasMany(DokumenPendukung::class);
    }

    public function wilayah(): BelongsTo
    {
        return $this->belongsTo(Wilayah::class, 'kode_wilayah', 'kode');
    }

    public function instansi(): BelongsTo
    {
        return $this->belongsTo(Instansi::class, 'instansi_id');
    }

    public function verifikator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verifikator_id');
    }

    /**
     * PSKE-6: hanya akun AKTIF yang boleh login.
     */
    public function bolehLogin(): bool
    {
        return $this->status === StatusAkun::Aktif;
    }

    /**
     * Pesan untuk halaman login bila akun belum atau tidak boleh masuk (dipakai PBI-04).
     */
    public function pesanLoginDitolak(): ?string
    {
        return match ($this->status) {
            StatusAkun::Aktif => null,
            StatusAkun::Menunggu => 'Akun Anda masih menunggu verifikasi Superadmin. Anda belum dapat masuk.',
            StatusAkun::Ditolak => 'Pendaftaran Anda ditolak. Alasan: '.($this->alasan_penolakan ?: '-'),
            StatusAkun::Nonaktif => 'Akun Anda telah dinonaktifkan.',
            default => 'Status akun tidak valid.',
        };
    }

    // ──────────────────────────────────────────────────────────────
    //  Helper otorisasi wilayah, instansi, dan penugasan
    // ──────────────────────────────────────────────────────────────

    public function isSuperadmin(): bool
    {
        return $this->role === Role::Superadmin;
    }

    public function isKepalaWilayah(): bool
    {
        return $this->role === Role::KepalaWilayah;
    }

    public function isBadanResmi(): bool
    {
        return $this->role === Role::BadanResmi;
    }

    /**
     * Nilai atribut `jabatan` untuk akun Badan Resmi yang berperan sebagai
     * pengelola instansi. Akun Badan Resmi lain diperlakukan sebagai petugas.
     */
    public const JABATAN_PENGELOLA = 'PENGELOLA';

    public const JABATAN_PETUGAS = 'PETUGAS';

    /**
     * Periksa apakah pengguna adalah pengelola instansi.
     *
     * Bersifat fail-closed: jika penanda jabatan belum ditetapkan saat
     * verifikasi akun, pengguna tidak dianggap pengelola. Atribut `jabatan`
     * sengaja tidak fillable agar tidak bisa diisi dari request.
     */
    public function isPengelolaInstansi(): bool
    {
        return $this->isBadanResmi()
            && $this->instansi_id !== null
            && $this->getAttribute('jabatan') === self::JABATAN_PENGELOLA;
    }

    /**
     * Periksa apakah pengguna adalah petugas lapangan instansi.
     */
    public function isPetugasInstansi(): bool
    {
        return $this->isBadanResmi()
            && $this->instansi_id !== null
            && $this->getAttribute('jabatan') === self::JABATAN_PETUGAS;
    }

    /**
     * Awalan nama rute halaman pengiriman, karena panel Superadmin dan Badan Resmi terpisah.
     */
    public function prefixRutePengiriman(): string
    {
        return $this->isSuperadmin() ? 'admin.pengiriman' : 'panel.instansi.pengiriman';
    }

    /**
     * Periksa apakah kode wilayah tertentu berada dalam cakupan pengguna ini.
     * Menggunakan pencocokan prefix hierarki: kode_wilayah `32.04` mencakup
     * `32.04`, `32.04.12`, `32.04.12.2001`, dan seterusnya.
     *
     * Mengembalikan false jika pengguna tidak memiliki penugasan wilayah.
     */
    public function menguasaiWilayah(string $kodeWilayah): bool
    {
        $kodeUser = trim((string) $this->kode_wilayah);
        $target = trim($kodeWilayah);

        if ($kodeUser === '' || $target === '') {
            return false;
        }

        return $target === $kodeUser
            || str_starts_with($target, $kodeUser.'.');
    }

    /**
     * Periksa apakah instansi tertentu sesuai dengan penugasan pengguna ini.
     *
     * Mengembalikan false jika pengguna tidak memiliki penugasan instansi.
     */
    public function menguasaiInstansi(int $instansiId): bool
    {
        if ($this->instansi_id === null || $instansiId <= 0) {
            return false;
        }

        return (int) $this->instansi_id === $instansiId;
    }
}
