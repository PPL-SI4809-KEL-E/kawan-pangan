<?php

namespace App\Services\Stok;

use App\Models\MutasiStok;
use App\Models\User;
use App\Services\LayananStok;
use App\Support\AngkaIndonesia;
use DateTimeInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Helper validasi, normalisasi kuantitas/referensi, dan penentuan waktu milidetik untuk LayananStok.
 */
class ValidatorMutasiStok
{
    /**
     * Normalisasi opsi metadata mutasi (array opsi atau string ref_operasi singkat) ke struktur standar.
     *
     * @param  array{pencatat?: User|int, ref_operasi?: ?string, keterangan?: ?string, pengiriman_id?: ?int, waktu?: DateTimeInterface|string|null}|string|null  $opsi
     * @return array{pencatat_id: int, ref_operasi: ?string, keterangan: ?string, pengiriman_id: ?int, waktu: DateTimeInterface|string|null}
     */
    public function buatKonteks(User|int|null $pencatat, array|string|null $opsi = null, bool $izinkanPengiriman = true): array
    {
        $data = is_array($opsi) ? $opsi : ['ref_operasi' => $opsi];
        $aktor = $pencatat ?? ($data['pencatat'] ?? null);

        return [
            'pencatat_id' => $aktor instanceof User ? $aktor->id : (int) $aktor,
            'ref_operasi' => isset($data['ref_operasi']) ? (string) $data['ref_operasi'] : null,
            'keterangan' => $data['keterangan'] ?? null,
            'pengiriman_id' => $izinkanPengiriman && isset($data['pengiriman_id']) ? (int) $data['pengiriman_id'] : null,
            'waktu' => $data['waktu'] ?? null,
        ];
    }

    /**
     * Validasi jenis serta kuantitas mutasi dan kembalikan nilai terformat serta nilai absolutnya.
     *
     * @return array{0: string, 1: string}
     */
    public function validasiInputMutasi(string $jenis, float|int|string $jumlah): array
    {
        if (! in_array($jenis, LayananStok::JENIS_MUTASI_VALID, true)) {
            throw ValidationException::withMessages([
                'jenis' => ['Jenis mutasi stok tidak valid.'],
            ]);
        }

        $jumlahFormatted = $this->formatKuantitas($jumlah, 'jumlah');
        if (bccomp($jumlahFormatted, '0.000', 3) === 0) {
            throw ValidationException::withMessages([
                'jumlah' => ['Jumlah mutasi tidak boleh nol.'],
            ]);
        }

        if ($jenis !== MutasiStok::JENIS_PENYESUAIAN && bccomp($jumlahFormatted, '0.000', 3) < 0) {
            throw ValidationException::withMessages([
                'jumlah' => ['Jumlah mutasi harus lebih besar dari nol.'],
            ]);
        }

        $jumlahTersimpan = str_starts_with($jumlahFormatted, '-')
            ? substr($jumlahFormatted, 1)
            : $jumlahFormatted;

        return [$jumlahFormatted, $jumlahTersimpan];
    }

    /**
     * Pastikan permintaan ulang dengan ref_operasi yang sudah tercatat memiliki payload mutasi yang sama.
     *
     * @param  array{stok_id: int, jenis: string, jumlah: string, pengiriman_id: ?int}  $ekspektasi
     */
    public function validasiPayloadIdempoten(MutasiStok $mutasiSudahAda, array $ekspektasi): MutasiStok
    {
        $data = $mutasiSudahAda->only(['stok_id', 'jenis', 'jumlah', 'pengiriman_id']);
        $pengirimanTercatat = $data['pengiriman_id'] !== null ? (int) $data['pengiriman_id'] : null;

        $payloadCocok = (int) $data['stok_id'] === $ekspektasi['stok_id']
            && $data['jenis'] === $ekspektasi['jenis']
            && bccomp((string) $data['jumlah'], $ekspektasi['jumlah'], 3) === 0
            && $pengirimanTercatat === $ekspektasi['pengiriman_id'];

        if (! $payloadCocok) {
            throw ValidationException::withMessages([
                'ref_operasi' => ['Referensi operasi sudah digunakan oleh transaksi mutasi lain.'],
            ]);
        }

        return $mutasiSudahAda;
    }

    /**
     * Pastikan pengurangan saldo tidak menghasilkan saldo negatif dan tidak melebihi stok tersedia.
     */
    public function validasiBatasPengurangan(
        string $saldoAwal,
        string $jumlahPengurangan,
        string $cadanganAktif,
        string $namaField = 'jumlah',
    ): void {
        $saldoSetelah = bcsub($saldoAwal, $jumlahPengurangan, 3);
        $this->pastikanSaldoTidakNegatif($saldoSetelah, $namaField);

        $stokTersedia = bcsub($saldoAwal, $cadanganAktif, 3);
        if (bccomp($stokTersedia, '0.000', 3) < 0) {
            $stokTersedia = '0.000';
        }

        if (bccomp($jumlahPengurangan, $stokTersedia, 3) > 0) {
            $pesan = bccomp($cadanganAktif, '0.000', 3) > 0
                ? sprintf(
                    'Jumlah mutasi keluar (%s) melebihi stok tersedia (%s) karena %s sedang dicadangkan untuk pengiriman aktif.',
                    AngkaIndonesia::tampil($jumlahPengurangan),
                    AngkaIndonesia::tampil($stokTersedia),
                    AngkaIndonesia::tampil($cadanganAktif),
                )
                : sprintf(
                    'Jumlah mutasi keluar (%s) melebihi stok tersedia (%s).',
                    AngkaIndonesia::tampil($jumlahPengurangan),
                    AngkaIndonesia::tampil($stokTersedia),
                );

            throw ValidationException::withMessages([
                $namaField => [$pesan],
            ]);
        }
    }

    /**
     * Pastikan saldo akhir hasil mutasi tidak pernah bernilai negatif.
     */
    public function pastikanSaldoTidakNegatif(string $saldoSetelah, string $namaField = 'jumlah'): void
    {
        if (bccomp($saldoSetelah, '0.000', 3) < 0) {
            throw ValidationException::withMessages([
                $namaField => ['Saldo stok tidak mencukupi dan tidak boleh menjadi negatif.'],
            ]);
        }
    }

    /**
     * Tentukan waktu mutasi dengan presisi sampai milidetik (Y-m-d H:i:s.v).
     */
    public function tentukanWaktuMilidetik(int $stokId, DateTimeInterface|string|null $waktu): Carbon
    {
        if ($waktu instanceof DateTimeInterface) {
            return Carbon::instance($waktu);
        }

        if (is_string($waktu) && trim($waktu) !== '') {
            return Carbon::parse($waktu);
        }

        $sekarang = Carbon::now();

        if (! Carbon::hasTestNow()) {
            $waktuTerakhirRaw = DB::table('mutasi_stok')
                ->where('stok_id', $stokId)
                ->orderByDesc('waktu')
                ->orderByDesc('id')
                ->value('waktu');

            if (is_string($waktuTerakhirRaw) && $waktuTerakhirRaw !== '') {
                $waktuTerakhir = Carbon::parse($waktuTerakhirRaw);
                if ($sekarang->format(LayananStok::FORMAT_WAKTU_MILIDETIK) <= $waktuTerakhir->format(LayananStok::FORMAT_WAKTU_MILIDETIK)) {
                    $sekarang = $waktuTerakhir->copy()->addMillisecond();
                }
            }
        }

        return $sekarang;
    }

    /**
     * Normalisasi whitespace dan validasi panjang serta keterisian ref_operasi.
     */
    public function normalisasiDanValidasiRef(?string $refOperasi, bool $wajibDiisi = false): string
    {
        $ref = $refOperasi !== null ? trim($refOperasi) : '';

        if ($wajibDiisi && $ref === '') {
            throw ValidationException::withMessages([
                'ref_operasi' => ['Referensi operasi wajib diisi.'],
            ]);
        }

        if ($ref !== '' && mb_strlen($ref) > 191) {
            throw ValidationException::withMessages([
                'ref_operasi' => ['Referensi operasi maksimal 191 karakter.'],
            ]);
        }

        return $ref;
    }

    /**
     * Validasi format dan keunikan ref_operasi sebelum disimpan.
     */
    public function siapkanRefOperasi(?string $refOperasi, Carbon $waktuMutasi): string
    {
        $ref = $this->normalisasiDanValidasiRef($refOperasi);

        if ($ref === '') {
            return sprintf(
                'MUT-%s-%s',
                $waktuMutasi->format('YmdHisv'),
                Str::upper(Str::random(8))
            );
        }

        if (MutasiStok::where('ref_operasi', $ref)->exists()) {
            throw ValidationException::withMessages([
                'ref_operasi' => ['Referensi operasi sudah pernah dicatat.'],
            ]);
        }

        return $ref;
    }

    /**
     * Normalisasi input numerik menjadi string desimal 3 angka di belakang koma.
     */
    public function formatKuantitas(float|int|string $nilai, string $namaField): string
    {
        if (is_float($nilai) && ! is_finite($nilai)) {
            throw ValidationException::withMessages([
                $namaField => ['Nilai kuantitas tidak valid.'],
            ]);
        }

        $str = trim((string) $nilai);
        if (! is_numeric($str)) {
            throw ValidationException::withMessages([
                $namaField => ['Nilai kuantitas harus berupa angka.'],
            ]);
        }

        return number_format((float) $str, 3, '.', '');
    }
}
