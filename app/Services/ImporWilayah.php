<?php

namespace App\Services;

use App\Models\Wilayah;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * @phpstan-type BarisWilayah array{kode: string, nama: string, level: int, kode_induk: ?string, jumlah_penduduk: ?int}
 */
class ImporWilayah
{
    public const MAKS_BARIS = 100000;

    private const MAKS_GALAT = 20;

    private const UKURAN_BATCH = 100;

    /** @return array{baru: int, diperbarui: int} */
    public function impor(UploadedFile $berkas): array
    {
        $path = $berkas->getRealPath();
        $stream = $path === false ? false : fopen($path, 'rb');
        if ($stream === false) {
            $this->gagal('Berkas tidak dapat dibaca.');
        }

        try {
            $data = $this->bacaCsv($stream);
        } finally {
            fclose($stream);
        }

        return DB::transaction(function () use ($data): array {
            $tersimpan = Wilayah::pluck('level', 'kode')->all();
            $this->validasiInduk($data, $tersimpan);
            $this->simpanPerTingkat($data);

            $baru = count(array_diff_key($data, $tersimpan));

            return ['baru' => $baru, 'diperbarui' => count($data) - $baru];
        });
    }

    /**
     * @param  resource  $stream
     * @return array<array-key, BarisWilayah>
     */
    private function bacaCsv($stream): array
    {
        [$header, $pemisah] = $this->bacaHeader($stream);
        $data = [];
        $galat = [];
        $nomor = 1;

        while (($kolom = fgetcsv($stream, null, $pemisah, '"', '')) !== false) {
            $nomor++;
            if ($kolom === [null]) {
                continue;
            }
            if (count($data) >= self::MAKS_BARIS) {
                $this->gagal('Maksimal '.self::MAKS_BARIS.' wilayah per berkas.');
            }

            $baris = $this->bacaBaris($header, $kolom, $data);
            if (is_array($baris)) {
                $data[$baris['kode']] = $baris;

                continue;
            }

            $galat[] = "Baris {$nomor}: {$baris}";
            if (count($galat) >= self::MAKS_GALAT) {
                $this->gagal($galat);
            }
        }

        if ($galat !== []) {
            $this->gagal($galat);
        }
        if ($data === []) {
            $this->gagal('Berkas harus berisi minimal satu wilayah.');
        }

        return $data;
    }

    /**
     * @param  resource  $stream
     * @return array{list<string>, string}
     */
    private function bacaHeader($stream): array
    {
        $baris = fgets($stream);
        if ($baris === false) {
            $this->gagal('Berkas kosong.');
        }

        $baris = preg_replace('/\A\xEF\xBB\xBF/', '', $baris);
        $pemisah = substr_count($baris, ';') > substr_count($baris, ',') ? ';' : ',';
        $header = array_map(static fn (?string $nilai): string => trim($nilai ?? ''), str_getcsv($baris, $pemisah, '"', ''));
        $wajib = ['kode', 'nama', 'kode_induk'];

        if (count(array_unique($header)) !== count($header)
            || array_diff($wajib, $header)
            || array_diff($header, [...$wajib, 'jumlah_penduduk'])) {
            $this->gagal('Header harus kode,nama,kode_induk dengan kolom opsional jumlah_penduduk. Gunakan template CSV.');
        }

        return [$header, $pemisah];
    }

    /**
     * @param  list<string>  $header
     * @param  list<string|null>  $kolom
     * @param  array<array-key, BarisWilayah>  $data
     * @return BarisWilayah|string
     */
    private function bacaBaris(array $header, array $kolom, array $data): array|string
    {
        if (count($kolom) !== count($header)) {
            return 'jumlah kolom tidak sesuai header.';
        }

        $row = array_combine($header, array_map(static fn (?string $nilai): string => trim($nilai ?? ''), $kolom));
        $kode = $row['kode'];
        $level = Wilayah::levelDariKode($kode);
        $nama = $row['nama'];
        $penduduk = $row['jumlah_penduduk'] ?? '';
        $induk = $row['kode_induk'] === '' ? null : $row['kode_induk'];

        if ($level === null) {
            return 'kode harus PP, PP.KK, PP.KK.CC, atau PP.KK.CC.DDDD.';
        }
        if (isset($data[$kode])) {
            return "kode {$kode} duplikat dalam berkas.";
        }
        if ($nama === '' || ! mb_check_encoding($nama, 'UTF-8') || mb_strlen($nama) > 150 || preg_match('/[\x00-\x1F\x7F]/', $nama)) {
            return 'nama wajib berupa teks UTF-8, maksimal 150 karakter tanpa karakter kontrol.';
        }
        if ($induk !== Wilayah::indukDariKode($kode)) {
            return 'kode induk tidak sesuai hierarki; hanya provinsi yang tidak memiliki induk.';
        }
        if ($penduduk !== '' && (! preg_match('/\A[0-9]+\z/', $penduduk) || (float) $penduduk > Wilayah::MAKS_PENDUDUK)) {
            return 'jumlah penduduk harus bilangan bulat 0–'.Wilayah::MAKS_PENDUDUK.'.';
        }

        return [
            'kode' => $kode,
            'nama' => $nama,
            'level' => $level,
            'kode_induk' => $induk,
            'jumlah_penduduk' => $penduduk === '' ? null : (int) $penduduk,
        ];
    }

    /**
     * @param  array<array-key, BarisWilayah>  $data
     * @param  array<array-key, int>  $tersimpan
     */
    private function validasiInduk(array $data, array $tersimpan): void
    {
        $galat = [];

        foreach ($data as $row) {
            $induk = $row['kode_induk'];
            if ($induk === null || ($data[$induk]['level'] ?? $tersimpan[$induk] ?? null) === $row['level'] - 1) {
                continue;
            }

            $galat[] = "Wilayah {$row['kode']}: induk {$induk} belum tersedia dalam berkas atau master wilayah.";
            if (count($galat) >= self::MAKS_GALAT) {
                $this->gagal($galat);
            }
        }

        if ($galat !== []) {
            $this->gagal($galat);
        }
    }

    /** @param array<array-key, BarisWilayah> $data */
    private function simpanPerTingkat(array $data): void
    {
        $kelompok = [];
        foreach ($data as $row) {
            $jenis = $row['jumlah_penduduk'] === null ? 'tanpa_penduduk' : 'dengan_penduduk';
            $kelompok[$row['level']][$jenis][] = $row;
        }

        $kolomUpdate = [
            'tanpa_penduduk' => ['nama', 'updated_at'],
            'dengan_penduduk' => ['nama', 'updated_at', 'jumlah_penduduk'],
        ];
        $waktu = now();
        // Simpan induk lebih dahulu dan pertahankan penduduk lama jika CSV tidak mengisinya.
        foreach (array_keys(Wilayah::LEVEL) as $level) {
            foreach ($kolomUpdate as $jenis => $kolom) {
                foreach (array_chunk($kelompok[$level][$jenis] ?? [], self::UKURAN_BATCH) as $batch) {
                    $baris = array_map(static fn (array $row): array => [...$row, 'created_at' => $waktu, 'updated_at' => $waktu], $batch);
                    Wilayah::upsert($baris, ['kode'], $kolom);
                }
            }
        }
    }

    private function gagal(string|array $pesan): never
    {
        throw ValidationException::withMessages(['berkas' => (array) $pesan]);
    }
}
