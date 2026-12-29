<?php

namespace App\Services;

use App\Enums\Role;
use App\Enums\StatusAkun;
use App\Models\Cadangan;
use App\Models\DetailPengiriman;
use App\Models\Gudang;
use App\Models\Komoditas;
use App\Models\Laporan;
use App\Models\Pengiriman;
use App\Models\Stok;
use App\Models\User;
use App\Support\AngkaIndonesia;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

class LayananRencanaPengiriman
{
    public const PREFIX_RESI = 'KP';

    private const MAKS_PERCOBAAN_RESI = 5;

    public function __construct(
        protected readonly LayananStok $layananStok = new LayananStok,
        private readonly LayananKebutuhanLaporan $layananKebutuhan = new LayananKebutuhanLaporan,
    ) {}

    /**
     * Ambil jumlah stok tersedia (saldo fisik layak dikurangi cadangan aktif)
     * untuk pasangan gudang asal dan komoditas tertentu.
     */
    public function ambilStokTersediaGudang(
        Gudang|int $gudangAsal,
        Komoditas|int $komoditas,
        ?int $kecualikanPengirimanId = null,
    ): string {
        $gudangId = $gudangAsal instanceof Gudang ? (int) $gudangAsal->id : $gudangAsal;
        $komoditasId = $komoditas instanceof Komoditas ? (int) $komoditas->id : $komoditas;

        $stok = Stok::query()
            ->where('gudang_id', $gudangId)
            ->where('komoditas_id', $komoditasId)
            ->first();

        if ($stok === null) {
            return '0.000';
        }

        return $this->layananStok->hitungStokTersedia($stok, $kecualikanPengirimanId);
    }

    /**
     * Susun peta stok tersedia per gudang dan komoditas: [gudang_id => [komoditas_id => stok_tersedia]]
     * untuk ditampilkan sebagai informasi ketersediaan stok pada antarmuka rencana pengiriman.
     *
     * @param  iterable<Gudang|int>  $daftarGudang
     * @return array<int, array<int, string>>
     */
    public function ambilPetaStokTersediaPerGudang(iterable $daftarGudang): array
    {
        $gudangIds = collect($daftarGudang)
            ->map(fn (Gudang|int $gudang): int => $gudang instanceof Gudang ? (int) $gudang->id : (int) $gudang)
            ->filter(fn (int $id): bool => $id > 0)
            ->unique()
            ->values()
            ->all();

        if ($gudangIds === []) {
            return [];
        }

        $daftarStok = Stok::query()
            ->whereIn('gudang_id', $gudangIds)
            ->withSum([
                'cadangan as cadangan_aktif' => fn (Builder $query) => $query->where('status', Cadangan::STATUS_AKTIF),
            ], 'jumlah')
            ->get();

        $peta = array_fill_keys($gudangIds, []);

        foreach ($daftarStok as $stok) {
            $peta[(int) $stok->gudang_id][(int) $stok->komoditas_id] = $this->layananStok->hitungStokTersedia(
                $stok,
                gunakanAgregat: true,
            );
        }

        return $peta;
    }

    /**
     * Pastikan jumlah dikirim untuk setiap item komoditas tidak melebihi stok tersedia
     * (saldo fisik layak dikurangi cadangan aktif) pada gudang asal.
     *
     * @param  list<array{komoditas_id: int, jumlah_dikirim: string}>  $detailTervalidasi
     */
    public function validasiKetersediaanStokDetail(
        Gudang|int $gudangAsal,
        array $detailTervalidasi,
        ?int $kecualikanPengirimanId = null,
    ): void {
        if ($detailTervalidasi === []) {
            return;
        }

        $gudangId = $gudangAsal instanceof Gudang ? (int) $gudangAsal->id : $gudangAsal;
        $komoditasIds = array_column($detailTervalidasi, 'komoditas_id');
        $daftarKomoditas = Komoditas::query()
            ->whereIn('id', $komoditasIds)
            ->get(['id', 'nama', 'satuan'])
            ->keyBy('id');
        $daftarStok = Stok::query()
            ->where('gudang_id', $gudangId)
            ->whereIn('komoditas_id', $komoditasIds)
            ->get()
            ->keyBy('komoditas_id');

        $errors = [];

        foreach ($detailTervalidasi as $indeks => $item) {
            $komoditasId = (int) $item['komoditas_id'];
            $jumlahDikirim = (string) $item['jumlah_dikirim'];
            /** @var Stok|null $stok */
            $stok = $daftarStok->get($komoditasId);
            $ringkasan = $stok !== null
                ? $this->layananStok->ringkasKetersediaanStok($stok, $kecualikanPengirimanId)
                : ['fisik' => '0.000', 'cadangan_aktif' => '0.000', 'tersedia' => '0.000'];

            if (bccomp($jumlahDikirim, $ringkasan['tersedia'], 3) > 0) {
                $komoditas = $daftarKomoditas->get($komoditasId);
                $namaKomoditas = $komoditas?->nama ?? "Komoditas #{$komoditasId}";
                $satuan = $komoditas && trim((string) $komoditas->satuan) !== '' ? ' '.$komoditas->satuan : '';

                $pesan = bccomp($ringkasan['cadangan_aktif'], '0.000', 3) > 0
                    ? sprintf(
                        'Jumlah dikirim %s (%s%s) melebihi stok tersedia di gudang asal (%s%s; %s%s sedang dicadangkan pengiriman aktif).',
                        $namaKomoditas,
                        AngkaIndonesia::tampil($jumlahDikirim),
                        $satuan,
                        AngkaIndonesia::tampil($ringkasan['tersedia']),
                        $satuan,
                        AngkaIndonesia::tampil($ringkasan['cadangan_aktif']),
                        $satuan,
                    )
                    : sprintf(
                        'Jumlah dikirim %s (%s%s) melebihi stok tersedia di gudang asal (%s%s).',
                        $namaKomoditas,
                        AngkaIndonesia::tampil($jumlahDikirim),
                        $satuan,
                        AngkaIndonesia::tampil($ringkasan['tersedia']),
                        $satuan,
                    );

                $errors["detail.{$indeks}.jumlah_dikirim"] = [$pesan];
            }
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }

    /**
     * Buat rencana pengiriman baru berstatus DIRENCANAKAN dari laporan yang sudah diverifikasi,
     * lengkap dengan nomor resi unik, petugas instansi, jadwal berangkat, dan detail komoditas.
     *
     * @param  array{berangkat: DateTimeInterface|string, estimasi_tiba?: DateTimeInterface|string|null}|DateTimeInterface|string  $jadwalBerangkat
     * @param  array<int|string, mixed>  $daftarDetail
     */
    public function buatRencanaPengiriman(
        Laporan|int $laporan,
        Gudang|int $gudangAsal,
        User|int $pembuat,
        User|int $petugas,
        array|DateTimeInterface|string $jadwalBerangkat,
        array $daftarDetail,
    ): Pengiriman {
        $waktuBerangkat = is_array($jadwalBerangkat) ? ($jadwalBerangkat['berangkat'] ?? '') : $jadwalBerangkat;
        $estimasiTiba = is_array($jadwalBerangkat) ? ($jadwalBerangkat['estimasi_tiba'] ?? null) : null;

        $modelLaporan = $this->validasiLaporanTerverifikasi($laporan);
        $modelGudang = $this->ambilGudangAktif($gudangAsal);
        $modelPembuat = $this->validasiPembuatRencana($pembuat, $modelGudang);
        $modelPetugas = $this->validasiPetugasInstansi($petugas, $modelGudang);
        $jadwal = $this->validasiJadwalPengiriman($waktuBerangkat, $estimasiTiba);
        $detailTervalidasi = $this->validasiDetailPengiriman($daftarDetail);

        return DB::transaction(function () use (
            $modelLaporan,
            $modelGudang,
            $modelPembuat,
            $modelPetugas,
            $jadwal,
            $detailTervalidasi
        ): Pengiriman {
            // Laporan dikunci supaya dua rencana yang dibuat bersamaan tidak melebihi kebutuhan.
            $modelLaporan = $this->validasiLaporanTerverifikasi(
                Laporan::whereKey($modelLaporan->id)->lockForUpdate()->firstOrFail(),
            );
            $this->validasiSisaKebutuhan($modelLaporan, $detailTervalidasi);

            $komoditasIds = array_values(array_unique(array_map(
                static fn (array $item): int => (int) $item['komoditas_id'],
                $detailTervalidasi,
            )));
            sort($komoditasIds);

            Stok::query()
                ->where('gudang_id', $modelGudang->id)
                ->whereIn('komoditas_id', $komoditasIds)
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            $this->validasiKetersediaanStokDetail($modelGudang, $detailTervalidasi);

            $pengiriman = $this->simpanPengirimanDenganResiUnik([
                'laporan_id' => $modelLaporan->id,
                'gudang_asal_id' => $modelGudang->id,
                'kode_wilayah_tujuan' => $modelLaporan->kode_wilayah,
                'pembuat_id' => $modelPembuat->id,
                'petugas_id' => $modelPetugas->id,
                'jadwal_berangkat' => $jadwal['jadwal_berangkat'],
                'estimasi_tiba' => $jadwal['estimasi_tiba'],
                'status' => Pengiriman::STATUS_DIRENCANAKAN,
                'is_contoh' => (bool) $modelLaporan->is_contoh,
            ]);

            foreach ($detailTervalidasi as $item) {
                DetailPengiriman::create([
                    'pengiriman_id' => $pengiriman->id,
                    'komoditas_id' => $item['komoditas_id'],
                    'jumlah_dikirim' => $item['jumlah_dikirim'],
                ]);
            }

            return $pengiriman->load([
                'laporan',
                'gudangAsal',
                'wilayahTujuan',
                'pembuat',
                'petugas',
                'detail.komoditas',
            ]);
        });
    }

    /**
     * Ambil daftar laporan berstatus DIVERIFIKASI yang siap dibuatkan rencana pengiriman.
     *
     * @return Collection<int, Laporan>
     */
    public function ambilLaporanTerverifikasi(): Collection
    {
        return Laporan::query()
            ->with('wilayah')
            ->whereIn('status', Laporan::STATUS_SIAP_DIKIRIM)
            ->orderByDesc('diverifikasi_pada')
            ->orderByDesc('id')
            ->get()
            ->reject(fn (Laporan $laporan): bool => $this->sudahDirencanakanPenuh($laporan))
            ->values();
    }

    /**
     * Ambil daftar petugas aktif (Badan Resmi) yang berasal dari instansi yang sama dengan gudang asal.
     *
     * @return Collection<int, User>
     */
    public function ambilPetugasInstansi(Gudang|int $gudangAsal): Collection
    {
        $instansiId = $gudangAsal instanceof Gudang
            ? $gudangAsal->instansi_id
            : Gudang::whereKey($gudangAsal)->value('instansi_id');

        if ($instansiId === null) {
            return collect();
        }

        return User::query()
            ->where('role', Role::BadanResmi->value)
            ->where('status', StatusAkun::Aktif->value)
            ->where('instansi_id', (int) $instansiId)
            ->orderBy('name')
            ->orderBy('id')
            ->get();
    }

    /**
     * Ambil daftar gudang aktif milik instansi aktif yang dapat dipilih oleh pembuat rencana pengiriman.
     *
     * @return Collection<int, Gudang>
     */
    public function ambilGudangUntukPembuat(User $pembuat): Collection
    {
        if ($pembuat->status !== StatusAkun::Aktif) {
            return collect();
        }

        if (! $pembuat->isSuperadmin() && ! $pembuat->isPengelolaInstansi()) {
            return collect();
        }

        return Gudang::query()
            ->with('instansi')
            ->where('aktif', true)
            ->whereHas('instansi', fn (Builder $query) => $query->where('aktif', true))
            ->when(
                ! $pembuat->isSuperadmin(),
                fn (Builder $query) => $query->where('instansi_id', (int) $pembuat->instansi_id),
            )
            ->orderBy('nama')
            ->orderBy('id')
            ->get();
    }

    /**
     * Pastikan laporan kebutuhan tersedia dan sudah berstatus DIVERIFIKASI
     * sebelum dijadikan sumber rencana pengiriman.
     */
    public function validasiLaporanTerverifikasi(Laporan|int $laporan): Laporan
    {
        $modelLaporan = $laporan instanceof Laporan
            ? $laporan
            : Laporan::find($laporan);

        if ($modelLaporan === null) {
            throw ValidationException::withMessages([
                'laporan_id' => ['Laporan kebutuhan tidak ditemukan.'],
            ]);
        }

        if (! in_array($modelLaporan->status, Laporan::STATUS_SIAP_DIKIRIM, true)) {
            throw ValidationException::withMessages([
                'laporan_id' => ['Rencana pengiriman hanya dapat dibuat dari laporan yang berstatus DIVERIFIKASI.'],
            ]);
        }

        return $modelLaporan;
    }

    /**
     * Pastikan pembuat rencana pengiriman adalah Superadmin aktif atau Pengelola Instansi aktif
     * yang memiliki kewenangan atas gudang asal yang dipilih.
     */
    public function validasiPembuatRencana(User|int $pembuat, Gudang|int $gudangAsal): User
    {
        $modelGudang = $this->ambilGudangAktif($gudangAsal);

        $modelPembuat = $pembuat instanceof User
            ? $pembuat
            : User::find($pembuat);

        if ($modelPembuat === null || $modelPembuat->status !== StatusAkun::Aktif) {
            throw ValidationException::withMessages([
                'pembuat_id' => ['Akun pembuat rencana pengiriman tidak ditemukan atau tidak aktif.'],
            ]);
        }

        if ($modelPembuat->isSuperadmin()) {
            return $modelPembuat;
        }

        if (! $modelPembuat->isPengelolaInstansi()) {
            throw ValidationException::withMessages([
                'pembuat_id' => ['Hanya Pengelola Instansi atau Superadmin yang dapat membuat rencana pengiriman.'],
            ]);
        }

        if (! $modelPembuat->menguasaiInstansi((int) $modelGudang->instansi_id)) {
            throw ValidationException::withMessages([
                'gudang_asal_id' => ['Gudang asal harus berasal dari instansi yang Anda kelola.'],
            ]);
        }

        return $modelPembuat;
    }

    /**
     * Pastikan petugas pengiriman adalah akun Badan Resmi yang aktif
     * dan berasal dari instansi yang sama dengan gudang asal.
     */
    public function validasiPetugasInstansi(User|int $petugas, Gudang|int $gudangAsal): User
    {
        $modelGudang = $this->ambilGudangAktif($gudangAsal);

        $modelPetugas = $petugas instanceof User
            ? $petugas
            : User::find($petugas);

        if ($modelPetugas === null || $modelPetugas->role !== Role::BadanResmi || $modelPetugas->status !== StatusAkun::Aktif) {
            throw ValidationException::withMessages([
                'petugas_id' => ['Petugas pengiriman harus berupa akun Badan Resmi yang berstatus aktif.'],
            ]);
        }

        if (! $modelPetugas->menguasaiInstansi((int) $modelGudang->instansi_id)) {
            throw ValidationException::withMessages([
                'petugas_id' => ['Petugas pengiriman harus berasal dari instansi yang sama dengan gudang asal.'],
            ]);
        }

        return $modelPetugas;
    }

    /**
     * Validasi dan parse jadwal berangkat serta estimasi tiba (opsional).
     * Estimasi tiba, jika diisi, tidak boleh lebih awal dari jadwal berangkat.
     *
     * @return array{jadwal_berangkat: Carbon, estimasi_tiba: Carbon|null}
     */
    public function validasiJadwalPengiriman(
        DateTimeInterface|string $jadwalBerangkat,
        DateTimeInterface|string|null $estimasiTiba = null,
    ): array {
        $berangkat = $this->parseWaktu($jadwalBerangkat, 'jadwal_berangkat', 'Jadwal berangkat tidak valid.');
        $estimasi = null;

        if ($estimasiTiba !== null && (! is_string($estimasiTiba) || trim($estimasiTiba) !== '')) {
            $estimasi = $this->parseWaktu($estimasiTiba, 'estimasi_tiba', 'Estimasi tiba tidak valid.');

            if ($estimasi->lt($berangkat)) {
                throw ValidationException::withMessages([
                    'estimasi_tiba' => ['Estimasi tiba tidak boleh lebih awal daripada jadwal berangkat.'],
                ]);
            }
        }

        return [
            'jadwal_berangkat' => $berangkat,
            'estimasi_tiba' => $estimasi,
        ];
    }

    /**
     * Validasi daftar item komoditas yang akan disimpan ke detail_pengiriman.
     * Menolak daftar kosong, duplikasi komoditas, komoditas tidak terdaftar, atau jumlah <= 0.
     *
     * @param  array<int|string, mixed>  $daftarItem
     * @return list<array{komoditas_id: int, jumlah_dikirim: string}>
     */
    public function validasiDetailPengiriman(array $daftarItem): array
    {
        if ($daftarItem === []) {
            throw ValidationException::withMessages([
                'detail' => ['Rencana pengiriman wajib memuat minimal satu komoditas.'],
            ]);
        }

        $hasil = [];
        $sudahAda = [];

        foreach ($daftarItem as $item) {
            if (! is_array($item)) {
                throw ValidationException::withMessages([
                    'detail' => ['Format item detail pengiriman tidak valid.'],
                ]);
            }

            $komoditasIdRaw = $item['komoditas_id'] ?? null;
            $jumlahRaw = $item['jumlah_dikirim'] ?? $item['jumlah'] ?? null;
            $komoditasId = is_bool($komoditasIdRaw)
                ? false
                : filter_var($komoditasIdRaw, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

            if ($komoditasId === false) {
                throw ValidationException::withMessages([
                    'detail' => ['ID komoditas pada detail pengiriman tidak valid.'],
                ]);
            }

            if (isset($sudahAda[$komoditasId])) {
                throw ValidationException::withMessages([
                    'detail' => ['Komoditas tidak boleh duplikat dalam satu rencana pengiriman.'],
                ]);
            }

            $jumlahFormatted = $this->formatKuantitas($jumlahRaw);
            if (bccomp($jumlahFormatted, '0.000', 3) <= 0) {
                throw ValidationException::withMessages([
                    'detail' => ['Jumlah dikirim pada setiap komoditas harus lebih besar dari nol.'],
                ]);
            }

            $sudahAda[$komoditasId] = true;
            $hasil[] = [
                'komoditas_id' => $komoditasId,
                'jumlah_dikirim' => $jumlahFormatted,
            ];
        }

        $komoditasIds = array_keys($sudahAda);
        $jumlahTersediaDiDb = Komoditas::whereIn('id', $komoditasIds)->count();
        if ($jumlahTersediaDiDb !== count($komoditasIds)) {
            throw ValidationException::withMessages([
                'detail' => ['Terdapat komoditas yang tidak ditemukan pada data master.'],
            ]);
        }

        return $hasil;
    }

    /**
     * Jumlah tiap komoditas tidak boleh melebihi kebutuhan laporan yang belum direncanakan.
     * Laporan lama tanpa rincian item dilewati karena tidak ada angka pembandingnya.
     *
     * @param  list<array{komoditas_id: int, jumlah_dikirim: string}>  $detail
     */
    private function validasiSisaKebutuhan(Laporan $laporan, array $detail): void
    {
        $kebutuhan = $this->layananKebutuhan->ringkas($laporan);
        if ($kebutuhan->isEmpty()) {
            return;
        }

        foreach ($detail as $item) {
            $nama = Komoditas::whereKey($item['komoditas_id'])->value('nama');
            $sisa = $kebutuhan[$item['komoditas_id']]['belum_direncanakan'] ?? null;

            if ($sisa === null) {
                throw ValidationException::withMessages([
                    'detail' => ["{$nama} tidak ada di laporan {$laporan->kode_laporan}."],
                ]);
            }

            if (bccomp($item['jumlah_dikirim'], $sisa, 3) > 0) {
                $sisaTampil = AngkaIndonesia::tampil($sisa);
                throw ValidationException::withMessages([
                    'detail' => ["Jumlah {$nama} melebihi kebutuhan yang belum direncanakan ({$sisaTampil})."],
                ]);
            }
        }
    }

    public function sudahDirencanakanPenuh(Laporan $laporan): bool
    {
        $kebutuhan = $this->layananKebutuhan->ringkas($laporan);

        return $kebutuhan->isNotEmpty()
            && $kebutuhan->every(fn (array $item): bool => bccomp($item['belum_direncanakan'], '0', 3) === 0);
    }

    /**
     * Hasilkan nomor resi unik berformat KP-YYYYMMDD-XXXXXX yang belum tercatat pada tabel pengiriman.
     */
    public function buatNomorResiUnik(?DateTimeInterface $waktu = null): string
    {
        $tanggal = ($waktu !== null ? Carbon::instance($waktu) : Carbon::now())->format('Ymd');

        do {
            $kodeAcak = Str::upper(Str::random(6));
            $nomorResi = sprintf('%s-%s-%s', self::PREFIX_RESI, $tanggal, $kodeAcak);
        } while (Pengiriman::where('no_resi', $nomorResi)->exists());

        return $nomorResi;
    }

    /**
     * Pastikan gudang asal ditemukan, berstatus aktif, dan dimiliki oleh instansi yang aktif.
     */
    private function ambilGudangAktif(Gudang|int $gudangAsal): Gudang
    {
        $modelGudang = $gudangAsal instanceof Gudang
            ? $gudangAsal->loadMissing('instansi')
            : Gudang::with('instansi')->find($gudangAsal);

        if ($modelGudang === null || ! $modelGudang->aktif) {
            throw ValidationException::withMessages([
                'gudang_asal_id' => ['Gudang asal tidak ditemukan atau sedang tidak aktif.'],
            ]);
        }

        if ($modelGudang->instansi === null || ! (bool) $modelGudang->instansi->aktif) {
            throw ValidationException::withMessages([
                'gudang_asal_id' => ['Instansi pemilik gudang asal sedang tidak aktif.'],
            ]);
        }

        return $modelGudang;
    }

    /**
     * Simpan baris pengiriman dengan percobaan ulang otomatis jika terjadi bentrok nomor resi unik.
     *
     * @param  array<string, mixed>  $atribut
     */
    private function simpanPengirimanDenganResiUnik(array $atribut): Pengiriman
    {
        for ($percobaan = 1; $percobaan <= self::MAKS_PERCOBAAN_RESI; $percobaan++) {
            try {
                return Pengiriman::create(array_merge($atribut, [
                    'no_resi' => $this->buatNomorResiUnik(),
                ]));
            } catch (UniqueConstraintViolationException) {
                if ($percobaan === self::MAKS_PERCOBAAN_RESI) {
                    throw ValidationException::withMessages([
                        'no_resi' => ['Gagal menghasilkan nomor resi unik. Silakan coba simpan kembali.'],
                    ]);
                }
            }
        }

        throw ValidationException::withMessages([
            'no_resi' => ['Gagal menghasilkan nomor resi unik. Silakan coba simpan kembali.'],
        ]);
    }

    private function parseWaktu(DateTimeInterface|string $nilai, string $namaField, string $pesanError): Carbon
    {
        if ($nilai instanceof DateTimeInterface) {
            return Carbon::instance($nilai);
        }

        $teks = trim($nilai);
        if ($teks === '') {
            throw ValidationException::withMessages([
                $namaField => [$pesanError],
            ]);
        }

        try {
            return Carbon::parse($teks);
        } catch (Throwable) {
            throw ValidationException::withMessages([
                $namaField => [$pesanError],
            ]);
        }
    }

    private function formatKuantitas(mixed $nilai): string
    {
        if (is_bool($nilai) || ! is_scalar($nilai)) {
            throw ValidationException::withMessages([
                'detail' => ['Jumlah dikirim harus berupa angka.'],
            ]);
        }

        if (is_float($nilai) && ! is_finite($nilai)) {
            throw ValidationException::withMessages([
                'detail' => ['Jumlah dikirim tidak valid.'],
            ]);
        }

        $str = trim((string) $nilai);
        if (! is_numeric($str)) {
            throw ValidationException::withMessages([
                'detail' => ['Jumlah dikirim harus berupa angka.'],
            ]);
        }

        return number_format((float) $str, 3, '.', '');
    }
}
