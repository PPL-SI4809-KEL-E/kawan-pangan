<?php

namespace App\Http\Controllers\Wilayah;

use App\Http\Controllers\Controller;
use App\Models\LampiranLaporan;
use App\Models\Laporan;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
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
