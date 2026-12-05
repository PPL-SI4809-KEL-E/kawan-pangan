<?php

namespace App\Http\Controllers\Wilayah;

use App\Http\Controllers\Controller;
use App\Models\Laporan;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * PBI-19 · Laporan kebutuhan milik wilayah Kepala Wilayah.
 *
 * PSKE-119 · Layar M-08: daftar dan pantau status laporan.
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
}
