<?php

namespace App\Http\Controllers;

use App\Models\CakupanGudang;
use App\Models\LampiranLaporan;
use App\Models\Laporan;
use App\Models\Pengiriman;
use App\Services\LayananKebutuhanLaporan;
use App\Services\LayananRencanaPengiriman;
use App\Services\LayananVerifikasiLaporan;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * PBI-20 / PSKE-109 · Layar M-13: laporan masuk untuk Badan Resmi.
 */
class VerifikasiLaporanController extends Controller
{
    public const PER_HALAMAN = 20;

    public function __construct(private readonly LayananVerifikasiLaporan $layanan) {}

    /**
     * PSKE-122 · Daftar laporan masuk. Bawaannya hanya kecamatan yang dilayani gudang instansi;
     * pilihan "Semua wilayah" ada supaya laporan dari kecamatan tanpa cakupan tetap tertangani.
     */
    public function index(Request $request): View
    {
        Gate::authorize('viewAny', Laporan::class);

        $statusTampil = array_diff(array_keys(Laporan::TAMPILAN_STATUS), [Laporan::STATUS_DRAF]);
        $filter = $request->validate([
            'status' => ['nullable', 'string', Rule::in($statusTampil)],
            'urgensi' => ['nullable', 'string', Rule::in(array_keys(Laporan::PILIHAN_URGENSI))],
            'cakupan' => ['nullable', 'string', Rule::in(['instansi', 'semua'])],
        ]);
        $status = $filter['status'] ?? Laporan::STATUS_DIAJUKAN;
        $cakupan = $filter['cakupan'] ?? 'instansi';

        $dasar = Laporan::query()
            ->untukPengguna($request->user())
            ->where('status', '!=', Laporan::STATUS_DRAF)
            ->when($cakupan === 'instansi', fn (Builder $q) => $this->dalamCakupan($q, (int) $request->user()->instansi_id))
            ->when($filter['urgensi'] ?? null, fn (Builder $q, string $urgensi) => $q->where('urgensi', $urgensi));

        return view('panel.verifikasi-laporan.index', [
            'laporan' => (clone $dasar)
                ->where('status', $status)
                ->with(['wilayah:kode,nama', 'pelapor:id,name'])
                ->withCount('detail')
                ->orderByRaw("CASE urgensi WHEN 'DARURAT' THEN 1 WHEN 'TINGGI' THEN 2 WHEN 'SEDANG' THEN 3 ELSE 4 END")
                ->orderBy('diajukan_pada')
                ->orderBy('id')
                ->paginate(self::PER_HALAMAN)
                ->withQueryString(),
            'jumlahPerStatus' => (clone $dasar)->selectRaw('status, COUNT(*) as jumlah')->groupBy('status')->pluck('jumlah', 'status'),
            'statusTampil' => $statusTampil,
            'status' => $status,
            'urgensi' => $filter['urgensi'] ?? null,
            'cakupan' => $cakupan,
        ]);
    }

    public function show(Laporan $laporan): View
    {
        $this->pastikanBolehLihat($laporan);

        $laporan->load([
            'wilayah:kode,nama',
            'pelapor:id,name',
            'verifikator:id,name',
            'detail' => fn ($q) => $q->orderBy('id'),
            'detail.komoditas:id,nama,satuan',
            'lampiran' => fn ($q) => $q->orderBy('id'),
            'pengiriman' => fn ($q) => $q->orderByDesc('id'),
            'pengiriman.gudangAsal:id,nama',
        ]);

        $bolehBuatRencana = in_array($laporan->status, Laporan::STATUS_SIAP_DIKIRIM, true)
            && ! app(LayananRencanaPengiriman::class)->sudahDirencanakanPenuh($laporan)
            && (bool) request()->user()?->can('create', Pengiriman::class);

        // Stok hanya ditampilkan selama laporan masih bisa diproses, untuk yang boleh membuat rencana.
        $layananRencana = app(LayananRencanaPengiriman::class);
        $gudangStok = in_array($laporan->status, [Laporan::STATUS_DIAJUKAN, ...Laporan::STATUS_SIAP_DIKIRIM], true)
            ? $layananRencana->ambilGudangUntukPembuat(request()->user())
            : collect();

        return view('panel.verifikasi-laporan.show', [
            'laporan' => $laporan,
            'gudangStok' => $gudangStok,
            'stokPerGudang' => $layananRencana->ambilPetaStokTersediaPerGudang($gudangStok),
            'bolehBuatRencanaPengiriman' => $bolehBuatRencana,
            'kebutuhan' => app(LayananKebutuhanLaporan::class)->ringkas($laporan),
        ]);
    }

    public function unduhLampiran(Laporan $laporan, LampiranLaporan $lampiran): StreamedResponse
    {
        $this->pastikanBolehLihat($laporan);
        abort_unless((int) $lampiran->laporan_id === (int) $laporan->id, 404);

        $disk = Storage::disk(LampiranLaporan::DISK);
        abort_unless($disk->exists($lampiran->path_file), 404, 'Berkas lampiran tidak ditemukan di server.');

        return $disk->download($lampiran->path_file, $lampiran->namaBerkas());
    }

    public function verifikasi(Request $request, Laporan $laporan): RedirectResponse
    {
        Gate::authorize('verifikasi', $laporan);
        $this->layanan->verifikasi($laporan, $request->user());

        return $this->kembali($laporan, "Laporan {$laporan->kode_laporan} sudah diverifikasi.");
    }

    public function tolak(Request $request, Laporan $laporan): RedirectResponse
    {
        Gate::authorize('verifikasi', $laporan);
        $data = $request->validate(['alasan_penolakan' => ['required', 'string', 'max:255']], [
            'alasan_penolakan.required' => 'Isi alasan penolakan supaya pelapor tahu apa yang harus diperbaiki.',
            'alasan_penolakan.max' => 'Alasan penolakan maksimal 255 karakter.',
        ]);
        $this->layanan->tolak($laporan, $request->user(), $data['alasan_penolakan']);

        return $this->kembali($laporan, "Laporan {$laporan->kode_laporan} ditolak.");
    }

    public function tutup(Request $request, Laporan $laporan): RedirectResponse
    {
        Gate::authorize('verifikasi', $laporan);
        $data = $request->validate(['alasan_penutupan' => ['required', 'string', 'max:255']], [
            'alasan_penutupan.required' => 'Isi alasan penutupan laporan.',
            'alasan_penutupan.max' => 'Alasan penutupan maksimal 255 karakter.',
        ]);
        $this->layanan->tutup($laporan, $data['alasan_penutupan']);

        return $this->kembali($laporan, "Laporan {$laporan->kode_laporan} ditutup.");
    }

    /**
     * Draf masih milik pelapor, jadi belum boleh terlihat oleh Badan Resmi.
     */
    private function pastikanBolehLihat(Laporan $laporan): void
    {
        Gate::authorize('view', $laporan);
        abort_if($laporan->masihDraf(), 404);
    }

    private function dalamCakupan(Builder $query, int $instansiId): Builder
    {
        $kecamatan = CakupanGudang::query()
            ->join('gudang', 'gudang.id', '=', 'cakupan_gudang.gudang_id')
            ->where('gudang.instansi_id', $instansiId)
            ->where('gudang.aktif', true)
            ->distinct()
            ->pluck('kode_kecamatan');

        if ($kecamatan->isEmpty()) {
            return $query->whereRaw('1 = 0');
        }

        return $query->where(function (Builder $sub) use ($kecamatan) {
            foreach ($kecamatan as $kode) {
                $sub->orWhere('kode_wilayah', $kode)->orWhere('kode_wilayah', 'like', $kode.'.%');
            }
        });
    }

    private function kembali(Laporan $laporan, string $pesan): RedirectResponse
    {
        return redirect()->route('panel.instansi.laporan.show', $laporan)->with('sukses', $pesan);
    }
}
