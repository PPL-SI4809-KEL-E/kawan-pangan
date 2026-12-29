<?php

namespace App\Console\Commands;

use App\Enums\Role;
use App\Enums\StatusAkun;
use App\Models\DetailLaporan;
use App\Models\Instansi;
use App\Models\Komoditas;
use App\Models\Laporan;
use App\Models\Pengiriman;
use App\Models\User;
use App\Models\Wilayah;
use Database\Seeders\DataSimulasiSeeder;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * PSKE-147 · Mengisi data demo (wilayah, gudang, stok 60 hari) dan akun demo per role
 * supaya alur aplikasi bisa dicoba dan didemokan dari awal sampai akhir.
 *
 * Kata sandi akun demo tidak pernah ditulis di kode: diambil dari opsi --password
 * atau variabel lingkungan DEMO_PASSWORD.
 */
class IsiDataDemo extends Command
{
    protected $signature = 'kawan:data-demo
        {--password= : Kata sandi akun demo (bawaan: variabel lingkungan DEMO_PASSWORD)}
        {--tanpa-akun : Hanya isi data simulasi, tanpa membuat akun demo}
        {--force : Wajib di lingkungan production}';

    protected $description = 'Isi data simulasi dan akun demo per role untuk uji alur dan demo';

    /** Akun demo per role. Email memakai domain .test agar jelas bukan akun sungguhan. */
    public const AKUN_DEMO = [
        'admin' => [
            'email' => 'admin@demo.kawanpangan.test',
            'name' => 'Superadmin Kawan Pangan (Demo)',
            'role' => Role::Superadmin,
        ],
        'kepala' => [
            'email' => 'kepala.wilayah@demo.kawanpangan.test',
            // Lembang berstatus KRITIS, jadi perubahan status setelah bantuan diterima terlihat di peta.
            'name' => 'Kepala Wilayah Lembang (Demo)',
            'role' => Role::KepalaWilayah,
            'kode_wilayah' => '32.17.01',
        ],
        'pengelola' => [
            'email' => 'pengelola.bulog@demo.kawanpangan.test',
            'name' => 'Pengelola Bulog Jawa Barat (Demo)',
            'role' => Role::BadanResmi,
            'jabatan' => User::JABATAN_PENGELOLA,
        ],
        'petugas' => [
            'email' => 'petugas.lapangan@demo.kawanpangan.test',
            'name' => 'Petugas Lapangan Bulog (Demo)',
            'role' => Role::BadanResmi,
            'jabatan' => User::JABATAN_PETUGAS,
        ],
    ];

    /** Pengiriman simulasi yang petugasnya diganti ke akun petugas demo agar alur checkpoint bisa dicoba. */
    public const RESI_PETUGAS_DEMO = 'RESI-SIM-BDG-001';

    /**
     * Laporan contoh milik akun Kepala Wilayah demo, satu per status yang bisa didemokan.
     *
     * @var array<string, array{status: string, jenis: string, urgensi: string, deskripsi: string, jumlah: string, stok: string, hari_lalu: int, alasan?: string}>
     */
    public const LAPORAN_DEMO = [
        'LPR-DEMO-001' => [
            'status' => Laporan::STATUS_DRAF,
            'jenis' => 'KEKURANGAN_STOK',
            'urgensi' => 'SEDANG',
            'deskripsi' => 'Draf: stok beras di dua RW menipis menjelang akhir bulan.',
            'jumlah' => '1500',
            'stok' => '300',
            'hari_lalu' => 0,
        ],
        'LPR-DEMO-002' => [
            'status' => Laporan::STATUS_DIAJUKAN,
            'jenis' => 'BENCANA',
            'urgensi' => 'TINGGI',
            'deskripsi' => 'Longsor menutup jalan desa, 120 KK butuh beras untuk 7 hari.',
            'jumlah' => '1000',
            'stok' => '150',
            'hari_lalu' => 1,
        ],
        'LPR-DEMO-003' => [
            'status' => Laporan::STATUS_DITOLAK,
            'jenis' => 'RAWAN_PANGAN',
            'urgensi' => 'RENDAH',
            'deskripsi' => 'Permintaan tambahan beras untuk acara desa.',
            'jumlah' => '500',
            'stok' => '800',
            'hari_lalu' => 3,
            'alasan' => 'Stok warga masih cukup; ajukan lagi bila stok turun di bawah kebutuhan 7 hari.',
        ],
    ];

    public function handle(): int
    {
        if ($this->laravel->environment('production') && ! $this->option('force')) {
            $this->error('Lingkungan production: jalankan ulang dengan --force bila memang ingin mengisi data demo.');

            return self::FAILURE;
        }

        $buatAkun = ! $this->option('tanpa-akun');
        $password = (string) ($this->option('password') ?: config('kawan_pangan.demo_password', ''));

        if ($buatAkun && mb_strlen($password) < 8) {
            $this->error('Isi kata sandi akun demo minimal 8 karakter lewat --password atau DEMO_PASSWORD.');

            return self::FAILURE;
        }

        $this->call('db:seed', ['--class' => DataSimulasiSeeder::class, '--force' => true]);

        if ($buatAkun && ($akun = $this->buatAkunDemo($password))) {
            $this->isiDataPeranDemo($akun['kepala'], $akun['petugas']);
        }

        $this->info('Data demo siap.');

        return self::SUCCESS;
    }

    /**
     * @return array<string, User>|null
     */
    private function buatAkunDemo(string $password): ?array
    {
        $wilayah = Wilayah::query()->where('kode', self::AKUN_DEMO['kepala']['kode_wilayah'])->first();
        $instansi = Instansi::query()->where('nama', 'Perum Bulog Kanwil Jawa Barat')->first();

        if (! $wilayah || ! $instansi) {
            $this->warn('Wilayah atau instansi simulasi tidak ditemukan, akun demo tidak dibuat.');

            return null;
        }

        return DB::transaction(function () use ($password, $wilayah, $instansi) {
            $baris = [];
            $hasil = [];

            foreach (self::AKUN_DEMO as $kunci => $akun) {
                $user = User::query()->firstOrNew(['email' => $akun['email']]);
                $user->forceFill([
                    'name' => $akun['name'],
                    'email' => $akun['email'],
                    'password' => Hash::make($password),
                    'role' => $akun['role'],
                    'status' => StatusAkun::Aktif,
                    'kode_wilayah' => $akun['role'] === Role::KepalaWilayah ? $wilayah->kode : null,
                    'instansi_id' => $akun['role'] === Role::BadanResmi ? $instansi->id : null,
                    'jabatan' => $akun['jabatan'] ?? null,
                    'is_contoh' => true,
                ])->save();

                $baris[] = [$akun['role']->value, $akun['jabatan'] ?? '-', $akun['email']];
                $hasil[$kunci] = $user;
            }

            $this->table(['Role', 'Jabatan', 'Email'], $baris);

            return $hasil;
        });
    }

    /**
     * Data milik akun demo supaya setiap peran punya sesuatu untuk dicoba saat demo/UAT:
     * laporan contoh untuk Kepala Wilayah dan satu pengiriman yang ditugaskan ke petugas demo.
     */
    private function isiDataPeranDemo(User $kepala, User $petugas): void
    {
        $beras = Komoditas::query()->where('nama_unik', 'beras medium')->first();

        DB::transaction(function () use ($kepala, $petugas, $beras) {
            Pengiriman::query()
                ->where('no_resi', self::RESI_PETUGAS_DEMO)
                ->where('is_contoh', true)
                ->whereHas('gudangAsal', fn ($q) => $q->where('instansi_id', $petugas->instansi_id))
                ->update(['petugas_id' => $petugas->id]);

            if (! $beras) {
                return;
            }

            foreach (self::LAPORAN_DEMO as $kode => $data) {
                $dibuat = now()->subDays($data['hari_lalu'])->setTime(9, 0)->min(now());
                $sudahDiajukan = $data['status'] !== Laporan::STATUS_DRAF;
                $sudahDiperiksa = $data['status'] === Laporan::STATUS_DITOLAK;

                $laporan = Laporan::query()->updateOrCreate(['kode_laporan' => $kode], [
                    'pelapor_id' => $kepala->id,
                    'kode_wilayah' => $kepala->kode_wilayah,
                    'jenis' => $data['jenis'],
                    'deskripsi' => $data['deskripsi'],
                    'urgensi' => $data['urgensi'],
                    'status' => $data['status'],
                    'dibuat_pada' => $dibuat,
                    'diajukan_pada' => $sudahDiajukan ? $dibuat->copy()->addHour() : null,
                    'verifikator_id' => null,
                    'diverifikasi_pada' => $sudahDiperiksa ? $dibuat->copy()->addDay() : null,
                    'alasan_penolakan' => $data['alasan'] ?? null,
                    'alasan_penutupan' => null,
                    'is_contoh' => true,
                ]);

                DetailLaporan::query()->updateOrCreate(
                    ['laporan_id' => $laporan->id, 'komoditas_id' => $beras->id],
                    ['jumlah_dibutuhkan' => $data['jumlah'], 'stok_dilaporkan' => $data['stok']],
                );
            }
        });
    }
}
