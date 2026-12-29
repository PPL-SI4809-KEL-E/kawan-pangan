<?php

namespace App\Services;

use App\Models\Cadangan;
use App\Models\Gudang;
use App\Models\Komoditas;
use App\Models\MutasiStok;
use App\Models\Stok;
use App\Models\User;
use App\Services\Stok\ValidatorMutasiStok;
use DateTimeInterface;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class LayananStok
{
    public const FORMAT_WAKTU_MILIDETIK = 'Y-m-d H:i:s.v';

    /**
     * Daftar jenis mutasi stok yang valid sesuai skema ERD.
     *
     * @var list<string>
     */
    public const JENIS_MUTASI_VALID = [
        MutasiStok::JENIS_PENERIMAAN,
        MutasiStok::JENIS_PENYALURAN,
        MutasiStok::JENIS_RETUR,
        MutasiStok::JENIS_RUSAK,
        MutasiStok::JENIS_PENYESUAIAN,
    ];

    public function __construct(
        private readonly ValidatorMutasiStok $validator = new ValidatorMutasiStok,
    ) {}

    /**
     * Ambil baris stok untuk pasangan gudang dan komoditas, atau buat baru dengan saldo 0.000.
     */
    public function ambilAtauBuatStok(Gudang|int $gudang, Komoditas|int $komoditas): Stok
    {
        return Stok::firstOrCreate(
            [
                'gudang_id' => $gudang instanceof Gudang ? $gudang->id : $gudang,
                'komoditas_id' => $komoditas instanceof Komoditas ? $komoditas->id : $komoditas,
            ],
            [
                'jumlah_fisik_layak' => '0.000',
                'is_contoh' => false,
            ]
        );
    }

    /**
     * Hitung total jumlah cadangan berstatus AKTIF pada baris stok.
     */
    public function totalCadanganAktif(Stok|int $stok, ?int $kecualikanPengirimanId = null): string
    {
        $stokId = $stok instanceof Stok ? $stok->id : $stok;
        $daftarJumlah = Cadangan::where('stok_id', $stokId)
            ->where('status', Cadangan::STATUS_AKTIF)
            ->when(
                $kecualikanPengirimanId !== null,
                fn ($query) => $query->where('pengiriman_id', '!=', $kecualikanPengirimanId),
            )
            ->pluck('jumlah');

        $total = '0.000';
        foreach ($daftarJumlah as $jumlah) {
            $total = bcadd($total, $this->validator->formatKuantitas($jumlah, 'cadangan'), 3);
        }

        return $total;
    }

    /**
     * Hitung stok tersedia (saldo fisik layak dikurangi total cadangan aktif).
     */
    public function hitungStokTersedia(Stok|int $stok, ?int $kecualikanPengirimanId = null, bool $gunakanAgregat = false): string
    {
        // Dalam laporan, saldo dan SUM cadangan berasal dari query yang sama.
        if ($gunakanAgregat && $stok instanceof Stok && $kecualikanPengirimanId === null && array_key_exists('cadangan_aktif', $stok->getAttributes())) {
            $cadanganAktif = $this->validator->formatKuantitas($stok->cadangan_aktif ?? 0, 'cadangan');
            $fisik = $this->validator->formatKuantitas($stok->jumlah_fisik_layak, 'jumlah_fisik_layak');
            $tersedia = bcsub($fisik, $cadanganAktif, 3);

            return bccomp($tersedia, '0.000', 3) < 0 ? '0.000' : $tersedia;
        }

        return $this->ringkasKetersediaanStok($stok, $kecualikanPengirimanId)['tersedia'];
    }

    /**
     * Ringkas saldo fisik layak, total cadangan aktif, dan stok tersedia pada satu baris stok.
     *
     * @return array{fisik: string, cadangan_aktif: string, tersedia: string}
     */
    public function ringkasKetersediaanStok(Stok|int $stok, ?int $kecualikanPengirimanId = null): array
    {
        $modelStok = Stok::findOrFail($stok instanceof Stok ? $stok->id : $stok);
        $fisik = $this->validator->formatKuantitas($modelStok->jumlah_fisik_layak, 'jumlah_fisik_layak');
        $cadanganAktif = $this->totalCadanganAktif($modelStok->id, $kecualikanPengirimanId);
        $tersedia = bcsub($fisik, $cadanganAktif, 3);

        return [
            'fisik' => $fisik,
            'cadangan_aktif' => $cadanganAktif,
            'tersedia' => bccomp($tersedia, '0.000', 3) < 0 ? '0.000' : $tersedia,
        ];
    }

    /**
     * Cari mutasi stok berdasarkan ref_operasi.
     */
    public function cariBerdasarkanRef(string $refOperasi): ?MutasiStok
    {
        $ref = trim($refOperasi);

        return $ref === '' ? null : MutasiStok::where('ref_operasi', $ref)->first();
    }

    /**
     * Periksa apakah ref_operasi sudah pernah dicatat di sistem.
     */
    public function refSudahAda(string $refOperasi): bool
    {
        $ref = trim($refOperasi);

        return $ref !== '' && MutasiStok::where('ref_operasi', $ref)->exists();
    }

    /**
     * Catat mutasi penerimaan (barang masuk menambah saldo fisik layak).
     *
     * @param  array{ref_operasi?: ?string, keterangan?: ?string, pengiriman_id?: ?int, waktu?: DateTimeInterface|string|null}|string|null  $opsi
     */
    public function catatPenerimaan(
        Stok|int $stok,
        float|int|string $jumlah,
        User|int $pencatat,
        array|string|null $opsi = null,
    ): MutasiStok {
        return $this->catatDenganKonteks(
            $stok,
            MutasiStok::JENIS_PENERIMAAN,
            $jumlah,
            $this->validator->buatKonteks($pencatat, $opsi),
        );
    }

    /**
     * Catat mutasi penyaluran (barang keluar mengurangi saldo fisik layak).
     *
     * @param  array{ref_operasi?: ?string, keterangan?: ?string, pengiriman_id?: ?int, waktu?: DateTimeInterface|string|null}|string|null  $opsi
     */
    public function catatPenyaluran(
        Stok|int $stok,
        float|int|string $jumlah,
        User|int $pencatat,
        array|string|null $opsi = null,
    ): MutasiStok {
        return $this->catatDenganKonteks(
            $stok,
            MutasiStok::JENIS_PENYALURAN,
            $jumlah,
            $this->validator->buatKonteks($pencatat, $opsi),
        );
    }

    /**
     * Catat mutasi retur (barang kembali yang layak menambah saldo fisik layak).
     *
     * @param  array{ref_operasi?: ?string, keterangan?: ?string, pengiriman_id?: ?int, waktu?: DateTimeInterface|string|null}|string|null  $opsi
     */
    public function catatRetur(
        Stok|int $stok,
        float|int|string $jumlah,
        User|int $pencatat,
        array|string|null $opsi = null,
    ): MutasiStok {
        return $this->catatDenganKonteks(
            $stok,
            MutasiStok::JENIS_RETUR,
            $jumlah,
            $this->validator->buatKonteks($pencatat, $opsi),
        );
    }

    /**
     * Catat mutasi rusak (barang rusak dikeluarkan sehingga mengurangi saldo fisik layak).
     *
     * @param  array{ref_operasi?: ?string, keterangan?: ?string, waktu?: DateTimeInterface|string|null}|string|null  $opsi
     */
    public function catatRusak(
        Stok|int $stok,
        float|int|string $jumlah,
        User|int $pencatat,
        array|string|null $opsi = null,
    ): MutasiStok {
        return $this->catatDenganKonteks(
            $stok,
            MutasiStok::JENIS_RUSAK,
            $jumlah,
            $this->validator->buatKonteks($pencatat, $opsi, izinkanPengiriman: false),
        );
    }

    /**
     * Catat mutasi penyesuaian berdasarkan selisih perubahan saldo (positif menambah, negatif mengurangi).
     *
     * @param  array{ref_operasi?: ?string, keterangan?: ?string, waktu?: DateTimeInterface|string|null}|string|null  $opsi
     */
    public function catatPenyesuaian(
        Stok|int $stok,
        float|int|string $selisihJumlah,
        User|int $pencatat,
        array|string|null $opsi = null,
    ): MutasiStok {
        return $this->catatDenganKonteks(
            $stok,
            MutasiStok::JENIS_PENYESUAIAN,
            $selisihJumlah,
            $this->validator->buatKonteks($pencatat, $opsi, izinkanPengiriman: false),
        );
    }

    /**
     * Sesuaikan saldo fisik layak ke angka target baru dan hasilkan tepat satu baris mutasi PENYESUAIAN.
     *
     * @param  array{ref_operasi?: ?string, keterangan?: ?string, waktu?: DateTimeInterface|string|null}|string|null  $opsi
     */
    public function sesuaikanSaldo(
        Stok|int $stok,
        float|int|string $saldoFisikBaru,
        User|int $pencatat,
        array|string|null $opsi = null,
    ): MutasiStok {
        $targetFormatted = $this->validator->formatKuantitas($saldoFisikBaru, 'saldo_setelah');
        $this->validator->pastikanSaldoTidakNegatif($targetFormatted, 'saldo_setelah');

        $stokId = $stok instanceof Stok ? $stok->id : $stok;
        $konteks = $this->validator->buatKonteks($pencatat, $opsi, izinkanPengiriman: false);

        return DB::transaction(function () use ($stokId, $targetFormatted, $konteks): MutasiStok {
            $stokTerkunci = Stok::whereKey($stokId)->lockForUpdate()->firstOrFail();
            $saldoAwal = $this->validator->formatKuantitas($stokTerkunci->jumlah_fisik_layak, 'jumlah_fisik_layak');
            $selisih = bcsub($targetFormatted, $saldoAwal, 3);

            if (bccomp($selisih, '0.000', 3) === 0) {
                throw ValidationException::withMessages([
                    'jumlah' => ['Perubahan saldo tidak boleh nol.'],
                ]);
            }

            $jumlahAbsolut = str_starts_with($selisih, '-') ? substr($selisih, 1) : $selisih;

            if (bccomp($selisih, '0.000', 3) < 0) {
                $this->validator->validasiBatasPengurangan(
                    $saldoAwal,
                    $jumlahAbsolut,
                    $this->totalCadanganAktif($stokTerkunci->id),
                    'saldo_setelah',
                );
            }

            return $this->simpanPerubahanSaldo(
                $stokTerkunci,
                MutasiStok::JENIS_PENYESUAIAN,
                ['jumlah' => $jumlahAbsolut, 'saldo_setelah' => $targetFormatted],
                $konteks,
            );
        });
    }

    /**
     * Catat perubahan saldo stok dan hasilkan tepat satu baris mutasi dengan waktu presisi milidetik.
     *
     * @param  array{pencatat: User|int, ref_operasi?: ?string, keterangan?: ?string, pengiriman_id?: ?int, waktu?: DateTimeInterface|string|null}  $opsi
     */
    public function catatMutasi(
        Stok|int $stok,
        string $jenis,
        float|int|string $jumlah,
        array $opsi,
    ): MutasiStok {
        return $this->catatDenganKonteks(
            $stok,
            $jenis,
            $jumlah,
            $this->validator->buatKonteks(null, $opsi),
        );
    }

    /**
     * Catat mutasi stok secara idempoten berdasarkan ref_operasi unik.
     * Permintaan berulang dengan ref_operasi dan payload yang sama akan
     * mengembalikan baris mutasi yang sudah ada tanpa menggandakan perubahan saldo.
     *
     * @param  array{pencatat: User|int, ref_operasi: string, keterangan?: ?string, pengiriman_id?: ?int, waktu?: DateTimeInterface|string|null}  $opsi
     */
    public function catatMutasiIdempoten(
        Stok|int $stok,
        string $jenis,
        float|int|string $jumlah,
        array $opsi,
    ): MutasiStok {
        $jumlahValid = $this->validator->validasiInputMutasi($jenis, $jumlah);
        $konteks = $this->validator->buatKonteks(null, $opsi);
        $refNormal = $this->validator->normalisasiDanValidasiRef($konteks['ref_operasi'], wajibDiisi: true);
        $konteks['ref_operasi'] = $refNormal;
        $stokId = $stok instanceof Stok ? $stok->id : $stok;

        return DB::transaction(function () use ($stokId, $jenis, $jumlahValid, $refNormal, $konteks): MutasiStok {
            $stokTerkunci = Stok::whereKey($stokId)->lockForUpdate()->firstOrFail();

            $mutasiSudahAda = $this->cariBerdasarkanRef($refNormal);
            if ($mutasiSudahAda !== null) {
                return $this->validator->validasiPayloadIdempoten($mutasiSudahAda, [
                    'stok_id' => $stokId,
                    'jenis' => $jenis,
                    'jumlah' => $jumlahValid[1],
                    'pengiriman_id' => $konteks['pengiriman_id'],
                ]);
            }

            return $this->eksekusiMutasiTerkunci($stokTerkunci, $jenis, $jumlahValid, $konteks);
        });
    }

    /**
     * Jalankan transaksi pencatatan mutasi dengan konteks yang sudah dinormalisasi.
     *
     * @param  array{pencatat_id: int, ref_operasi: ?string, keterangan: ?string, pengiriman_id: ?int, waktu: DateTimeInterface|string|null}  $konteks
     */
    private function catatDenganKonteks(
        Stok|int $stok,
        string $jenis,
        float|int|string $jumlah,
        array $konteks,
    ): MutasiStok {
        $jumlahValid = $this->validator->validasiInputMutasi($jenis, $jumlah);
        $stokId = $stok instanceof Stok ? $stok->id : $stok;

        return DB::transaction(function () use ($stokId, $jenis, $jumlahValid, $konteks): MutasiStok {
            $stokTerkunci = Stok::whereKey($stokId)->lockForUpdate()->firstOrFail();

            return $this->eksekusiMutasiTerkunci($stokTerkunci, $jenis, $jumlahValid, $konteks);
        });
    }

    /**
     * Hitung saldo akhir pada stok yang sudah dikunci dan simpan mutasi stoknya.
     *
     * @param  array{0: string, 1: string}  $jumlahValid
     * @param  array{pencatat_id: int, ref_operasi: ?string, keterangan: ?string, pengiriman_id: ?int, waktu: DateTimeInterface|string|null}  $konteks
     */
    private function eksekusiMutasiTerkunci(
        Stok $stokTerkunci,
        string $jenis,
        array $jumlahValid,
        array $konteks,
    ): MutasiStok {
        [$jumlahFormatted, $jumlahTersimpan] = $jumlahValid;
        $saldoAwal = $this->validator->formatKuantitas($stokTerkunci->jumlah_fisik_layak, 'jumlah_fisik_layak');

        $saldoSetelah = match ($jenis) {
            MutasiStok::JENIS_PENYALURAN,
            MutasiStok::JENIS_RUSAK => bcsub($saldoAwal, $jumlahFormatted, 3),
            default => bcadd($saldoAwal, $jumlahFormatted, 3),
        };

        $adalahPengurangan = in_array($jenis, [MutasiStok::JENIS_PENYALURAN, MutasiStok::JENIS_RUSAK], true)
            || ($jenis === MutasiStok::JENIS_PENYESUAIAN && bccomp($jumlahFormatted, '0.000', 3) < 0);

        if ($adalahPengurangan) {
            $kecualikan = $jenis === MutasiStok::JENIS_PENYALURAN ? $konteks['pengiriman_id'] : null;
            $this->validator->validasiBatasPengurangan(
                $saldoAwal,
                $jumlahTersimpan,
                $this->totalCadanganAktif($stokTerkunci->id, $kecualikan),
                'jumlah',
            );
        } else {
            $this->validator->pastikanSaldoTidakNegatif($saldoSetelah);
        }

        return $this->simpanPerubahanSaldo(
            $stokTerkunci,
            $jenis,
            ['jumlah' => $jumlahTersimpan, 'saldo_setelah' => $saldoSetelah],
            $konteks,
        );
    }

    /**
     * Simpan perubahan saldo pada baris stok yang telah dikunci dan buat tepat satu baris mutasi.
     *
     * @param  array{jumlah: string, saldo_setelah: string}  $mutasiData
     * @param  array{pencatat_id: int, ref_operasi: ?string, keterangan: ?string, pengiriman_id: ?int, waktu: DateTimeInterface|string|null}  $konteks
     */
    private function simpanPerubahanSaldo(
        Stok $stokTerkunci,
        string $jenis,
        array $mutasiData,
        array $konteks,
    ): MutasiStok {
        $atributStok = $stokTerkunci->getAttributes();
        $stokId = (int) $atributStok['id'];
        $isContoh = (bool) ($atributStok['is_contoh'] ?? false);

        $notifikasiStok = new LayananNotifikasiStok;
        $estimasi = new LayananEstimasiStok($this);
        $statusSebelum = $notifikasiStok->statusStok($stokId, $estimasi);

        $waktuMutasi = $this->validator->tentukanWaktuMilidetik($stokId, $konteks['waktu']);
        $refFinal = $this->validator->siapkanRefOperasi($konteks['ref_operasi'], $waktuMutasi);

        $pembaruan = [
            'jumlah_fisik_layak' => $mutasiData['saldo_setelah'],
            'diperbarui_pada' => $waktuMutasi,
        ];
        if (($atributStok['mulai_pencatatan_lengkap'] ?? null) === null) {
            $pembaruan['mulai_pencatatan_lengkap'] = $waktuMutasi->toDateString();
        }
        $stokTerkunci->forceFill($pembaruan)->save();

        try {
            $mutasi = MutasiStok::create([
                'stok_id' => $stokId,
                'jenis' => $jenis,
                'jumlah' => $mutasiData['jumlah'],
                'saldo_setelah' => $mutasiData['saldo_setelah'],
                'waktu' => $waktuMutasi->format(self::FORMAT_WAKTU_MILIDETIK),
                'ref_operasi' => $refFinal,
                'pengiriman_id' => $konteks['pengiriman_id'],
                'pencatat_id' => $konteks['pencatat_id'],
                'keterangan' => $konteks['keterangan'],
                'is_contoh' => $isContoh,
            ]);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages([
                'ref_operasi' => ['Referensi operasi sudah pernah dicatat.'],
            ]);
        }

        $statusSesudah = $notifikasiStok->statusStok($stokId, $estimasi);
        $notifikasiStok->beritahuJikaJadiKritis($stokTerkunci, $statusSebelum, $statusSesudah);

        return $mutasi;
    }
}
