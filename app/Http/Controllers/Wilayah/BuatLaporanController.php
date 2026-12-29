<?php

namespace App\Http\Controllers\Wilayah;

use App\Http\Controllers\Controller;
use App\Http\Requests\Wilayah\BuatLaporanRequest;
use App\Models\Komoditas;
use App\Models\Laporan;
use App\Services\LayananLaporan;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/**
 * PBI-18 / PSKE-94 · Layar M-09: buat draf laporan kebutuhan dan ajukan ke Badan Resmi.
 */
class BuatLaporanController extends Controller
{
    public function __construct(private readonly LayananLaporan $layanan) {}

    public function create(): View
    {
        Gate::authorize('create', Laporan::class);

        $baris = array_values(array_filter((array) old('detail', []), 'is_array'));

        // Tiga baris saja. Baris kosong ikut terkirim, jadi jangan ditambah lagi setelah validasi gagal.
        return view('panel.laporan.create', [
            'wilayah' => auth()->user()->wilayah,
            'barisItem' => array_slice(array_pad($baris, 3, []), 0, BuatLaporanRequest::MAKS_ITEM),
            'pilihanKomoditas' => Komoditas::orderBy('nama')->get(['id', 'nama', 'satuan']),
        ]);
    }

    public function store(BuatLaporanRequest $request): RedirectResponse
    {
        $data = $request->validated();
        $ajukan = $data['aksi'] === BuatLaporanRequest::AKSI_AJUKAN;

        $laporan = $this->layanan->buatDraf(
            $request->user(),
            $data,
            array_values($request->file('lampiran', [])),
        );

        if ($ajukan) {
            $this->layanan->ajukan($laporan);
        }

        return redirect()
            ->route('panel.wilayah.laporan.show', $laporan)
            ->with('sukses', $ajukan
                ? "Laporan {$laporan->kode_laporan} berhasil diajukan ke Badan Resmi."
                : "Laporan {$laporan->kode_laporan} tersimpan sebagai draf.");
    }

    public function ajukan(Laporan $laporan): RedirectResponse
    {
        Gate::authorize('view', $laporan);
        $this->layanan->ajukan($laporan);

        return redirect()
            ->route('panel.wilayah.laporan.show', $laporan)
            ->with('sukses', "Laporan {$laporan->kode_laporan} berhasil diajukan ke Badan Resmi.");
    }
}
