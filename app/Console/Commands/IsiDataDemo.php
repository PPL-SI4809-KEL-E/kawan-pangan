<?php

namespace App\Console\Commands;

use App\Enums\Role;
use App\Enums\StatusAkun;
use App\Models\Instansi;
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
        'kepala' => [
            'email' => 'kepala.wilayah@demo.kawanpangan.test',
            'name' => 'Kepala Wilayah Dayeuhkolot (Demo)',
            'role' => Role::KepalaWilayah,
            'kode_wilayah' => '32.04.12',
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

        if ($buatAkun) {
            $this->buatAkunDemo($password);
        }

        $this->info('Data demo siap.');

        return self::SUCCESS;
    }

    private function buatAkunDemo(string $password): void
    {
        $wilayah = Wilayah::query()->where('kode', self::AKUN_DEMO['kepala']['kode_wilayah'])->first();
        $instansi = Instansi::query()->where('nama', 'Perum Bulog Kanwil Jawa Barat')->first();

        if (! $wilayah || ! $instansi) {
            $this->warn('Wilayah atau instansi simulasi tidak ditemukan, akun demo tidak dibuat.');

            return;
        }

        DB::transaction(function () use ($password, $wilayah, $instansi) {
            $baris = [];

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
            }

            $this->table(['Role', 'Jabatan', 'Email'], $baris);
        });
    }
}
