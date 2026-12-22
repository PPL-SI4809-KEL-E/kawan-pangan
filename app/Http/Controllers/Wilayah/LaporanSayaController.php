<?php

namespace App\Http\Controllers\Wilayah;

use App\Http\Controllers\Controller;
use App\Http\Requests\Wilayah\BuatLaporanRequest;
use App\Http\Requests\Wilayah\UbahLaporanRequest;
use App\Models\Komoditas;
use App\Models\LampiranLaporan;
use App\Models\Laporan;
use App\Services\LayananLaporan;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * PBI-19 · Laporan kebutuhan milik wilayah Kepala Wilayah.
 *
 * PSKE-119 · Layar M-08: daftar dan pantau status laporan.
 * PSKE-121 · Layar M-09: detail laporan, lampiran privat, dan riwayat status.
 * PSKE-120 · Ubah dan hapus laporan, hanya selama status masih DRAF.
 */
class LaporanSayaController extends Controller
{
    public const PER_HALAMAN = 20;

    public function index(Request $request): View
    {
        $pengguna = $request->user();

        // Akun tanpa penugasan wilayah tetap bisa membuka halaman untuk melihat
        // pesan "belum ditugaskan"; scope untukPengguna mengembalikan data kosong.
        if (trim((string) $pengguna->kode_wilayah) !== '') {
            Gate::authorize('viewAny', Laporan::class);
        }

        $filter = $request->validate([
            'status' => ['nullable', 'string', Rule::in(array_keys(Laporan::TAMPILAN_STATUS))],
        ]);

        $dasar = Laporan::query()->untukPengguna($pengguna);

        $jumlahPerStatus = (clone $dasar)
            ->selectRaw('status, COUNT(*) as jumlah')
            ->groupBy('status')
            ->pluck('jumlah', 'status');

        $laporan = (clone $dasar)
            ->when($filter['status'] ?? null, fn ($q, $status) => $q->where('status', $status))
            ->with('wilayah:kode,nama')
            ->withCount('detail')
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(self::PER_HALAMAN)
            ->withQueryString();

        return view('panel.laporan.index', [
            'laporan' => $laporan,
            'filter' => $filter,
            'jumlahPerStatus' => $jumlahPerStatus,
        ]);
    }

    /**
     * PSKE-118 · Layar M-09: Form buat dan ajukan laporan kebutuhan.
     */
    public function create(Request $request): View
    {
        Gate::authorize('create', Laporan::class);

        $baris = old('detail', []);
        $jumlahBaris = max(3, count($baris));
        $baris = array_slice(
            array_merge(array_values($baris), array_fill(0, $jumlahBaris, [])),
            0,
            BuatLaporanRequest::MAKS_ITEM
        );

        $wilayah = $request->user()->wilayah()->first(['kode', 'nama']);

        return view('panel.laporan.create', [
            'barisItem' => $baris,
            'pilihanKomoditas' => Komoditas::orderBy('nama')->get(['id', 'nama', 'satuan']),
            'wilayah' => $wilayah,
        ]);
    }

    /**
     * PSKE-115, PSKE-116, PSKE-117 · Simpan draf (atau langsung ajukan) laporan baru.
     */
    public function store(BuatLaporanRequest $request, LayananLaporan $layanan): RedirectResponse
    {
        $data = $request->validated();
        $berkasLampiran = array_values(array_filter(
            (array) $request->file('lampiran', []),
            fn ($file) => $file !== null
        ));

        $laporan = $layanan->buatDraf($request->user(), $data, $berkasLampiran);

        if (($data['aksi'] ?? 'draf') === 'ajukan') {
            $layanan->ajukan($laporan);

            return redirect()
                ->route('panel.wilayah.laporan.show', $laporan)
                ->with('sukses', "Laporan {$laporan->kode_laporan} berhasil dibuat dan diajukan ke Badan Resmi.");
        }

        return redirect()
            ->route('panel.wilayah.laporan.show', $laporan)
            ->with('sukses', "Laporan {$laporan->kode_laporan} berhasil disimpan sebagai draf.");
    }

    /**
     * PSKE-117 · Ajukan laporan DRAF menjadi DIAJUKAN dan kunci dari pengubahan.
     */
    public function ajukan(Laporan $laporan, LayananLaporan $layanan): RedirectResponse
    {
        if ($tolak = $this->tolakJikaBukanDraf($laporan, 'diajukan')) {
            return $tolak;
        }

        if (! $layanan->ajukan($laporan)) {
            return $this->kembaliKeDetail($laporan, 'diajukan');
        }

        return redirect()
            ->route('panel.wilayah.laporan.show', $laporan)
            ->with('sukses', "Laporan {$laporan->kode_laporan} berhasil diajukan ke Badan Resmi.");
    }

    /**
     * PSKE-121 · Detail laporan: item komoditas, lampiran, riwayat status, dan alasan.
     */
    public function show(Laporan $laporan): View
    {
        Gate::authorize('view', $laporan);

        $laporan->load([
            'wilayah:kode,nama',
            'pelapor:id,name',
            'verifikator:id,name',
            'detail' => fn ($q) => $q->orderBy('id'),
            'detail.komoditas:id,nama,satuan',
            'lampiran' => fn ($q) => $q->orderBy('id'),
        ]);

        return view('panel.laporan.show', [
            'laporan' => $laporan,
            'riwayat' => $this->riwayatStatus($laporan),
        ]);
    }

    /**
     * PSKE-121 · Unduh lampiran dari disk privat setelah dicek hak lihat laporannya.
     */
    public function unduhLampiran(Laporan $laporan, LampiranLaporan $lampiran): StreamedResponse
    {
        Gate::authorize('view', $laporan);

        // Lampiran harus milik laporan di URL, supaya ID tidak bisa ditukar.
        abort_unless((int) $lampiran->laporan_id === (int) $laporan->id, 404);

        $disk = Storage::disk(LampiranLaporan::DISK);
        abort_unless($disk->exists($lampiran->path_file), 404, 'Berkas lampiran tidak ditemukan di server.');

        return $disk->download($lampiran->path_file, $lampiran->namaBerkas());
    }

    /**
     * PSKE-120 · Form ubah laporan DRAF.
     */
    public function edit(Laporan $laporan): View|RedirectResponse
    {
        if ($tolak = $this->tolakJikaBukanDraf($laporan, 'diubah')) {
            return $tolak;
        }

        $laporan->load(['wilayah:kode,nama', 'detail' => fn ($q) => $q->orderBy('id')]);

        // Baris item: isi lama (atau input lama setelah gagal validasi) + 2 baris kosong cadangan.
        $baris = old('detail', $laporan->detail->map(fn ($item) => [
            'komoditas_id' => $item->komoditas_id,
            'jumlah_dibutuhkan' => $this->angkaForm($item->jumlah_dibutuhkan),
            'stok_dilaporkan' => $this->angkaForm($item->stok_dilaporkan),
        ])->all());
        $baris = array_slice(array_merge(array_values($baris), array_fill(0, 2, [])), 0, UbahLaporanRequest::MAKS_ITEM);

        return view('panel.laporan.edit', [
            'laporan' => $laporan,
            'barisItem' => $baris,
            'pilihanKomoditas' => Komoditas::orderBy('nama')->get(['id', 'nama', 'satuan']),
        ]);
    }

    /**
     * PSKE-120 · Simpan perubahan laporan DRAF beserta item komoditasnya.
     */
    public function update(UbahLaporanRequest $request, Laporan $laporan): RedirectResponse
    {
        if ($tolak = $this->tolakJikaBukanDraf($laporan, 'diubah')) {
            return $tolak;
        }

        $data = $request->validated();

        $tersimpan = DB::transaction(function () use ($laporan, $data) {
            // Cek ulang dengan kunci baris: laporan bisa saja diajukan di tab lain.
            $terkunci = Laporan::whereKey($laporan->id)->lockForUpdate()->first();
            if (! $terkunci || ! $terkunci->masihDraf()) {
                return false;
            }

            $terkunci->update([
                'jenis' => $data['jenis'],
                'urgensi' => $data['urgensi'],
                'deskripsi' => $data['deskripsi'] ?? null,
            ]);

            $komoditasBaru = array_map('intval', array_column($data['detail'], 'komoditas_id'));
            $terkunci->detail()->whereNotIn('komoditas_id', $komoditasBaru)->delete();

            foreach ($data['detail'] as $item) {
                $terkunci->detail()->updateOrCreate(
                    ['komoditas_id' => (int) $item['komoditas_id']],
                    [
                        'jumlah_dibutuhkan' => $item['jumlah_dibutuhkan'],
                        'stok_dilaporkan' => $item['stok_dilaporkan'] ?? null,
                    ],
                );
            }

            return true;
        });

        if (! $tersimpan) {
            return $this->kembaliKeDetail($laporan, 'diubah');
        }

        return redirect()
            ->route('panel.wilayah.laporan.show', $laporan)
            ->with('sukses', "Laporan {$laporan->kode_laporan} berhasil diperbarui.");
    }

    /**
     * PSKE-120 · Hapus laporan DRAF beserta item dan berkas lampirannya.
     */
    public function destroy(Laporan $laporan): RedirectResponse
    {
        if ($tolak = $this->tolakJikaBukanDraf($laporan, 'dihapus')) {
            return $tolak;
        }

        $pathLampiran = DB::transaction(function () use ($laporan) {
            $terkunci = Laporan::whereKey($laporan->id)->lockForUpdate()->first();
            if (! $terkunci || ! $terkunci->masihDraf()) {
                return null;
            }

            $path = $terkunci->lampiran()->pluck('path_file')->all();
            // detail_laporan dan lampiran_laporan ikut terhapus lewat cascadeOnDelete.
            $terkunci->delete();

            return $path;
        });

        if ($pathLampiran === null) {
            return $this->kembaliKeDetail($laporan, 'dihapus');
        }

        // Berkas dihapus setelah transaksi berhasil, supaya tidak ada berkas hilang
        // untuk laporan yang ternyata batal dihapus.
        if ($pathLampiran !== []) {
            Storage::disk(LampiranLaporan::DISK)->delete($pathLampiran);
        }

        return redirect()
            ->route('panel.wilayah.laporan.index')
            ->with('sukses', "Laporan {$laporan->kode_laporan} berhasil dihapus.");
    }

    /**
     * Cek hak akses ubah/hapus. Laporan wilayah lain tetap 403, sedangkan laporan
     * yang sudah DIAJUKAN atau diproses dikembalikan ke detail dengan pesan yang jelas.
     */
    private function tolakJikaBukanDraf(Laporan $laporan, string $aksi): ?RedirectResponse
    {
        Gate::authorize('view', $laporan);

        if (! $laporan->masihDraf()) {
            return $this->kembaliKeDetail($laporan, $aksi);
        }

        Gate::authorize($aksi === 'dihapus' ? 'delete' : 'update', $laporan);

        return null;
    }

    private function kembaliKeDetail(Laporan $laporan, string $aksi): RedirectResponse
    {
        $status = $laporan->fresh()?->labelStatus() ?? $laporan->labelStatus();

        return redirect()
            ->route('panel.wilayah.laporan.show', $laporan)
            ->withErrors(['laporan' => "Laporan berstatus {$status} tidak bisa {$aksi}. Hanya laporan Draf yang bisa {$aksi}."]);
    }

    /**
     * Tampilkan angka desimal tanpa nol berlebih di input form (250.500 menjadi 250.5).
     */
    private function angkaForm(mixed $nilai): ?string
    {
        if ($nilai === null) {
            return null;
        }

        $teks = number_format((float) $nilai, 3, '.', '');

        return rtrim(rtrim($teks, '0'), '.');
    }

    /**
     * Susun riwayat status dari kolom waktu laporan, urut dari yang paling awal.
     *
     * @return list<array{status: string, label: string, waktu: Carbon|null, oleh: string|null}>
     */
    private function riwayatStatus(Laporan $laporan): array
    {
        $riwayat = [[
            'status' => Laporan::STATUS_DRAF,
            'label' => 'Dibuat sebagai draf',
            'waktu' => $laporan->dibuat_pada ?? $laporan->created_at,
            'oleh' => $laporan->pelapor?->name,
        ]];

        if ($laporan->diajukan_pada) {
            $riwayat[] = [
                'status' => Laporan::STATUS_DIAJUKAN,
                'label' => 'Diajukan ke Badan Resmi',
                'waktu' => $laporan->diajukan_pada,
                'oleh' => $laporan->pelapor?->name,
            ];
        }

        if ($laporan->diverifikasi_pada) {
            $ditolak = $laporan->status === Laporan::STATUS_DITOLAK;
            $riwayat[] = [
                'status' => $ditolak ? Laporan::STATUS_DITOLAK : Laporan::STATUS_DIVERIFIKASI,
                'label' => $ditolak ? 'Ditolak' : 'Diverifikasi',
                'waktu' => $laporan->diverifikasi_pada,
                'oleh' => $laporan->verifikator?->name,
            ];
        }

        if ($laporan->status === Laporan::STATUS_SELESAI) {
            $riwayat[] = [
                'status' => Laporan::STATUS_SELESAI,
                'label' => 'Selesai',
                'waktu' => $laporan->updated_at,
                'oleh' => null,
            ];
        }

        return $riwayat;
    }
}
