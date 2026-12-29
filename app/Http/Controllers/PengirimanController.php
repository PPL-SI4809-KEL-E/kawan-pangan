<?php

namespace App\Http\Controllers;

use App\Models\Cadangan;
use App\Models\Checkpoint;
use App\Models\Pengiriman;
use App\Services\LayananPembatalanPengiriman;
use App\Services\LayananPengiriman;
use App\Services\LayananPersetujuanPengiriman;
use App\Support\BatasUnggahan;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * PBI-24 · Pengelolaan keberangkatan dan pembaruan checkpoint pengiriman (PSKE-113).
 */
class PengirimanController extends Controller
{
    /** Urutan daftar pengiriman; terakhir diubah termasuk saat checkpoint baru dicatat. */
    private const PILIHAN_URUT = [
        'terbaru' => 'Terakhir diubah: terbaru',
        'terlama' => 'Terakhir diubah: terlama',
        'status' => 'Siap berangkat dulu',
    ];

    public function index(Request $request): View
    {
        Gate::authorize('viewAny', Pengiriman::class);

        $user = $request->user();
        $statusFilter = strtoupper(trim((string) $request->query('status', 'SEMUA')));
        $statusValid = [
            Pengiriman::STATUS_DIRENCANAKAN,
            Pengiriman::STATUS_DISETUJUI,
            Pengiriman::STATUS_DIKIRIM,
            Pengiriman::STATUS_TIBA,
            Pengiriman::STATUS_SELESAI,
            Pengiriman::STATUS_DIBATALKAN,
        ];
        if (! in_array($statusFilter, $statusValid, true)) {
            $statusFilter = 'SEMUA';
        }

        $urut = (string) $request->query('urut');
        if (! array_key_exists($urut, self::PILIHAN_URUT)) {
            $urut = 'terbaru';
        }

        $baseQuery = Pengiriman::untukPengguna($user);
        $ringkasan = [
            'semua' => (clone $baseQuery)->count(),
            'direncanakan' => (clone $baseQuery)->where('status', Pengiriman::STATUS_DIRENCANAKAN)->count(),
            'siap_berangkat' => (clone $baseQuery)->where('status', Pengiriman::STATUS_DISETUJUI)->count(),
            'dalam_perjalanan' => (clone $baseQuery)->where('status', Pengiriman::STATUS_DIKIRIM)->count(),
            'tiba' => (clone $baseQuery)->where('status', Pengiriman::STATUS_TIBA)->count(),
            'selesai' => (clone $baseQuery)->where('status', Pengiriman::STATUS_SELESAI)->count(),
            'dibatalkan' => (clone $baseQuery)->where('status', Pengiriman::STATUS_DIBATALKAN)->count(),
        ];

        $daftarPengiriman = (clone $baseQuery)
            ->when($statusFilter !== 'SEMUA', fn ($q) => $q->where('status', $statusFilter))
            ->with(['gudangAsal', 'wilayahTujuan', 'petugas', 'detail.komoditas'])
            ->when($urut === 'status', fn ($q) => $q->orderByRaw("CASE status WHEN 'DISETUJUI' THEN 1 WHEN 'DIKIRIM' THEN 2 WHEN 'TIBA' THEN 3 WHEN 'DIRENCANAKAN' THEN 4 ELSE 5 END"))
            ->orderBy('updated_at', $urut === 'terlama' ? 'asc' : 'desc')
            ->orderBy('id', $urut === 'terlama' ? 'asc' : 'desc')
            ->paginate(12)
            ->withQueryString();

        return view('panel.pengiriman.index', [
            'daftarPengiriman' => $daftarPengiriman,
            'statusFilter' => $statusFilter,
            'urut' => $urut,
            'pilihanUrut' => self::PILIHAN_URUT,
            'ringkasan' => $ringkasan,
            'prefixRute' => $user->prefixRutePengiriman(),
            'bolehBuatRencana' => $user->can('create', Pengiriman::class),
        ]);
    }

    public function show(Request $request, Pengiriman $pengiriman): View
    {
        Gate::authorize('view', $pengiriman);

        $pengiriman->load([
            'laporan',
            'gudangAsal.wilayah',
            'wilayahTujuan',
            'petugas',
            'pembuat',
            'penyetuju',
            'detail.komoditas',
            'cadangan.stok.komoditas',
            'checkpoints.petugas',
        ]);

        $user = $request->user();

        return view('panel.pengiriman.show', [
            'pengiriman' => $pengiriman,
            'penerimaan' => DB::table('detail_penerimaan')
                ->join('penerimaan', 'penerimaan.id', '=', 'detail_penerimaan.penerimaan_id')
                ->where('penerimaan.pengiriman_id', $pengiriman->id)
                ->get(['komoditas_id', 'jumlah_diterima', 'alasan_selisih'])
                ->keyBy('komoditas_id'),
            'prefixRute' => $user->prefixRutePengiriman(),
            'bolehSetujui' => $user->can('approve', $pengiriman)
                && $pengiriman->status === Pengiriman::STATUS_DIRENCANAKAN,
            'bolehBatalkan' => $user->can('cancel', $pengiriman)
                && $pengiriman->bisaDibatalkan(),
            // Keberangkatan dan checkpoint dikerjakan dari panel instansi, bukan panel Superadmin.
            'bolehBerangkatkan' => $user->isBadanResmi() && $user->can('update', $pengiriman)
                && $pengiriman->status === Pengiriman::STATUS_DISETUJUI,
            'bolehUpdateCheckpoint' => $user->isBadanResmi() && $user->can('updateCheckpoint', $pengiriman)
                && $pengiriman->status === Pengiriman::STATUS_DIKIRIM,
        ]);
    }

    public function setujui(
        Request $request,
        Pengiriman $pengiriman,
        LayananPersetujuanPengiriman $layanan,
    ): RedirectResponse {
        Gate::authorize('approve', $pengiriman);

        $pengiriman = $layanan->setujuiPengiriman(
            pengiriman: $pengiriman,
            penyetuju: $request->user(),
        );

        $jumlahCadangan = $pengiriman->cadangan->count();

        return redirect()
            ->route($request->user()->prefixRutePengiriman().'.show', $pengiriman)
            ->with('sukses', "Pengiriman {$pengiriman->no_resi} berhasil disetujui. {$jumlahCadangan} cadangan stok aktif telah dicatat.");
    }

    public function batalkan(
        Request $request,
        Pengiriman $pengiriman,
        LayananPembatalanPengiriman $layanan,
    ): RedirectResponse {
        Gate::authorize('cancel', $pengiriman);

        $data = $request->validate([
            'alasan_batal' => ['required', 'string', 'max:255'],
        ], [
            'alasan_batal.required' => 'Alasan pembatalan pengiriman wajib diisi.',
            'alasan_batal.max' => 'Alasan pembatalan maksimal 255 karakter.',
        ]);

        $cadanganAktifSebelum = $pengiriman->cadanganAktif()->count();

        $pengiriman = $layanan->batalkanPengiriman(
            pengiriman: $pengiriman,
            pembatal: $request->user(),
            alasanBatal: $data['alasan_batal'],
        );

        $cadanganBatal = $pengiriman->cadangan
            ->where('status', Cadangan::STATUS_BATAL)
            ->count();

        $pesan = $cadanganAktifSebelum > 0
            ? "Pengiriman {$pengiriman->no_resi} dibatalkan. {$cadanganBatal} cadangan stok telah dilepas menjadi Batal."
            : "Pengiriman {$pengiriman->no_resi} berhasil dibatalkan.";

        return redirect()
            ->route($request->user()->prefixRutePengiriman().'.show', $pengiriman)
            ->with('sukses', $pesan);
    }

    public function berangkatkan(
        Request $request,
        Pengiriman $pengiriman,
        LayananPengiriman $layanan,
    ): RedirectResponse {
        Gate::authorize('update', $pengiriman);

        $data = $request->validate([
            'lokasi' => ['nullable', 'string', 'max:255'],
            'catatan' => ['nullable', 'string', 'max:500'],
        ], [
            'lokasi.max' => 'Lokasi keberangkatan maksimal 255 karakter.',
            'catatan.max' => 'Catatan keberangkatan maksimal 500 karakter.',
        ]);

        $layanan->berangkatkan(
            pengiriman: $pengiriman,
            petugas: $request->user(),
            lokasi: $data['lokasi'] ?? null,
            catatan: $data['catatan'] ?? null,
        );

        return redirect()
            ->route('panel.instansi.pengiriman.show', $pengiriman)
            ->with('sukses', "Pengiriman {$pengiriman->no_resi} diberangkatkan. Stok gudang asal telah dikurangi dan checkpoint awal tercatat.");
    }

    public function simpanCheckpoint(
        Request $request,
        Pengiriman $pengiriman,
        LayananPengiriman $layanan,
    ): RedirectResponse {
        Gate::authorize('updateCheckpoint', $pengiriman);

        $data = $request->validate([
            'jenis' => ['required', Rule::in([Checkpoint::JENIS_PERJALANAN, Checkpoint::JENIS_TIBA])],
            'lokasi' => ['required', 'string', 'max:255'],
            'lat' => ['nullable', 'numeric', 'between:-90,90'],
            'lng' => ['nullable', 'numeric', 'between:-180,180'],
            'catatan' => ['nullable', 'string', 'max:500'],
            'foto' => ['nullable', 'file', 'mimes:jpg,jpeg,png', 'max:'.BatasUnggahan::KB],
        ], [
            'jenis.required' => 'Pilih status checkpoint.',
            'jenis.in' => 'Jenis checkpoint tidak valid.',
            'lokasi.required' => 'Isi nama lokasi atau posisi checkpoint saat ini.',
            'lokasi.max' => 'Lokasi maksimal 255 karakter.',
            'lat.numeric' => 'Latitude harus berupa angka.',
            'lat.between' => 'Latitude harus antara -90 sampai 90.',
            'lng.numeric' => 'Longitude harus berupa angka.',
            'lng.between' => 'Longitude harus antara -180 sampai 180.',
            'catatan.max' => 'Catatan maksimal 500 karakter.',
            'foto.mimes' => 'Foto bukti harus berformat JPG atau PNG.',
            'foto.max' => 'Ukuran foto bukti maksimal '.BatasUnggahan::LABEL.'.',
            'foto.uploaded' => 'Foto gagal diunggah. Pastikan ukurannya maksimal '.BatasUnggahan::LABEL.'.',
        ]);

        $checkpoint = $layanan->catatCheckpoint(
            pengiriman: $pengiriman,
            petugas: $request->user(),
            data: $data,
            foto: $request->file('foto'),
        );

        $pesan = $checkpoint->jenis === Checkpoint::JENIS_TIBA
            ? "Pengiriman {$pengiriman->no_resi} ditandai sudah tiba di tujuan."
            : "Checkpoint di {$checkpoint->lokasi} berhasil dicatat.";

        return redirect()
            ->route('panel.instansi.pengiriman.show', $pengiriman)
            ->with('sukses', $pesan);
    }

    public function fotoCheckpoint(Pengiriman $pengiriman, Checkpoint $checkpoint): StreamedResponse
    {
        Gate::authorize('view', $pengiriman);

        if ((int) $checkpoint->pengiriman_id !== (int) $pengiriman->id || ! $checkpoint->foto) {
            abort(404);
        }

        if (! Storage::disk('local')->exists($checkpoint->foto)) {
            abort(404);
        }

        return Storage::disk('local')->response($checkpoint->foto);
    }
}
