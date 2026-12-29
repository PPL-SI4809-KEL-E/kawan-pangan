<?php

namespace App\Http\Controllers;

use App\Models\Gudang;
use App\Models\Laporan;
use App\Models\Pengiriman;
use App\Models\User;
use App\Services\LayananKebutuhanLaporan;
use App\Services\LayananStok;
use App\Support\AngkaIndonesia;
use App\Support\BatasUnggahan;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class DrafPenerimaanController extends Controller
{
    private const ALASAN = ['Rusak saat pengiriman', 'Kurang dari surat jalan', 'Lebih dari surat jalan', 'Lainnya'];

    public function __construct(private readonly LayananStok $stok) {}

    public function index(Request $request)
    {
        $pengiriman = Pengiriman::untukPengguna($request->user())->where('status', Pengiriman::STATUS_TIBA)
            ->orderByDesc('id')->paginate(20);

        return view('panel.penerimaan.index', compact('pengiriman'));
    }

    private function pastikanTiba(Pengiriman $pengiriman): void
    {
        abort_unless($pengiriman->status === Pengiriman::STATUS_TIBA, 409, 'Pengiriman belum tiba atau sudah selesai.');
    }

    public function edit(Pengiriman $pengiriman)
    {
        Gate::authorize('view', $pengiriman);
        $this->pastikanTiba($pengiriman);
        $pengiriman->load('detail.komoditas');

        return view('panel.penerimaan.edit', [
            'pengiriman' => $pengiriman,
            'alasan' => self::ALASAN,
            'gudangTujuan' => $this->gudangTujuan($pengiriman)->orderBy('nama')->get(),
        ]);
    }

    public function simpan(Request $request, Pengiriman $pengiriman)
    {
        Gate::authorize('view', $pengiriman);
        $final = $request->boolean('final');
        $baru = [];
        try {
            $lama = DB::transaction(function () use ($pengiriman, $request, $final, &$baru) {
                $kiriman = Pengiriman::lockForUpdate()->findOrFail($pengiriman->id);
                Gate::authorize('view', $kiriman);
                if ($final && $kiriman->status === Pengiriman::STATUS_SELESAI
                    && DB::table('penerimaan')->where('ref_operasi', $this->referensiPenerimaan($kiriman))->where('pengiriman_id', $kiriman->id)->exists()) {
                    return [];
                }
                $this->pastikanTiba($kiriman);

                $data = $this->validasiForm($request, $final);
                $detail = $kiriman->detail()->orderBy('komoditas_id')->get()->keyBy('id');
                $adaBarang = $this->validasiItem($data['item'], $detail);
                $gudang = $final && $adaBarang ? $this->pilihGudangPenerima($kiriman, $data['gudang_tujuan_id'] ?? null) : null;
                $lama = $this->simpanBuktiFoto($request, $kiriman, $final, $baru);
                if ($final) {
                    $this->finalisasi($kiriman, $request->user(), $data, $detail, $baru ?: $lama, $gudang);

                    return $lama;
                }
                $kiriman->draf_penerimaan = [
                    'item' => $data['item'], 'catatan' => $data['catatan'] ?? null,
                    'gudang_tujuan_id' => $data['gudang_tujuan_id'] ?? null,
                    'foto' => $baru ?: $lama, 'pencatat_id' => $request->user()->id,
                ];
                $kiriman->save();

                return $lama;
            });
        } catch (\Throwable $e) {
            Storage::disk('local')->delete($baru);
            throw $e;
        }
        if ($baru) {
            Storage::disk('local')->delete($lama);
        }

        return $final
            ? to_route('panel.wilayah.penerimaan.index')->with('sukses', 'Penerimaan telah dikonfirmasi.')
            : back()->with('sukses', 'Draf penerimaan tersimpan.');
    }

    private function validasiForm(Request $request, bool $final): array
    {
        $items = $request->input('item');
        if (is_array($items)) {
            $request->merge(['item' => array_map(
                fn ($item) => is_array($item) && array_key_exists('jumlah', $item)
                    ? ['jumlah' => AngkaIndonesia::baca($item['jumlah'])] + $item
                    : $item,
                $items,
            )]);
        }

        return $request->validate([
            'item' => ['required', 'array'],
            'item.*' => ['array:jumlah,alasan'],
            'item.*.jumlah' => [$final ? 'required' : 'nullable', 'regex:/^\d{1,11}(\.\d{1,3})?$/D'],
            'item.*.alasan' => ['nullable', Rule::in(self::ALASAN)],
            'catatan' => ['nullable', 'string', 'max:500'],
            'gudang_tujuan_id' => ['nullable', 'integer', 'min:1'],
            'foto' => ['sometimes', 'array', 'min:1', 'max:3'],
            'foto.*' => ['required', 'file', 'image', 'mimes:jpg,jpeg,png', 'max:'.BatasUnggahan::KB],
        ], [
            'item.*.jumlah.required' => 'Isi jumlah diterima untuk setiap komoditas. Tulis 0 bila tidak ada yang diterima.',
            'item.*.jumlah.regex' => 'Jumlah diterima harus berupa angka 0 atau lebih, maksimal 3 angka di belakang koma.',
            'foto.max' => 'Foto bukti maksimal 3.',
            'foto.*.mimes' => 'Foto bukti harus berformat JPG atau PNG.',
            'foto.*.max' => 'Ukuran setiap foto maksimal '.BatasUnggahan::LABEL.'.',
            'foto.*.uploaded' => 'Foto gagal diunggah. Pastikan ukurannya maksimal '.BatasUnggahan::LABEL.'.',
        ]);
    }

    private function validasiItem(array $items, Collection $detail): bool
    {
        if (array_diff_key($items, $detail->all()) || array_diff_key($detail->all(), $items)) {
            throw ValidationException::withMessages(['item' => 'Daftar item berubah. Muat ulang formulir.']);
        }

        $adaBarang = false;
        foreach ($items as $id => $item) {
            $jumlah = $item['jumlah'] ?? null;
            $adaBarang = $adaBarang || bccomp((string) ($jumlah ?? '0'), '0', 3) > 0;
            if ($jumlah !== null && bccomp((string) $jumlah, $detail[$id]->jumlah_dikirim, 3) !== 0 && empty($item['alasan'])) {
                throw ValidationException::withMessages(["item.$id.alasan" => 'Pilih alasan selisih untuk item ini.']);
            }
        }

        return $adaBarang;
    }

    private function pilihGudangPenerima(Pengiriman $kiriman, int|string|null $gudangId): ?Gudang
    {
        $gudang = $this->gudangTujuan($kiriman)->whereKey($gudangId ?? 0)->lockForUpdate()->first();
        // Barang langsung dibagikan bila tidak ada gudang yang bisa menerima.
        $langsungDibagikan = empty($gudangId) && ! $this->gudangTujuan($kiriman)->exists();
        if ($gudang === null && ! $langsungDibagikan) {
            throw ValidationException::withMessages(['gudang_tujuan_id' => 'Pilih gudang aktif di wilayah tujuan.']);
        }

        return $gudang;
    }

    /** @return list<string> Bukti lama yang dibersihkan jika ada unggahan pengganti. */
    private function simpanBuktiFoto(Request $request, Pengiriman $kiriman, bool $final, array &$baru): array
    {
        $lama = $kiriman->draf_penerimaan['foto'] ?? [];
        if ($final && ! $request->hasFile('foto')
            && ($lama === [] || collect($lama)->contains(fn ($path) => ! Storage::disk('local')->exists($path)))) {
            throw ValidationException::withMessages(['foto' => 'Unggah 1–3 foto bukti penerimaan.']);
        }

        foreach ($request->file('foto', []) as $foto) {
            $path = $foto->store('penerimaan/'.$kiriman->id, 'local');
            if ($path === false) {
                throw new \RuntimeException('Gagal menyimpan bukti foto.');
            }
            $baru[] = $path;
        }

        return $lama;
    }

    private function referensiPenerimaan(Pengiriman $kiriman): string
    {
        return 'PENERIMAAN-PENGIRIMAN-'.$kiriman->id;
    }

    /**
     * Gudang aktif yang bisa menerima barang: di wilayah tujuan, di bawahnya, atau di kecamatannya
     * bila tujuannya desa. Gudang asal tidak ikut, karena barangnya baru saja keluar dari sana.
     */
    private function gudangTujuan(Pengiriman $pengiriman): Builder
    {
        $tujuan = trim((string) $pengiriman->kode_wilayah_tujuan);
        $kecamatan = implode('.', array_slice(explode('.', $tujuan), 0, 3));

        return Gudang::where('aktif', true)
            ->whereKeyNot($pengiriman->gudang_asal_id)
            ->where(fn (Builder $q) => $q->whereIn('kode_wilayah', array_unique([$tujuan, $kecamatan]))
                ->orWhere('kode_wilayah', 'like', $tujuan.'.%'));
    }

    private function finalisasi(
        Pengiriman $pengiriman,
        User $pencatat,
        array $data,
        Collection $detail,
        array $foto,
        ?Gudang $gudang,
    ): void {
        $ref = $this->referensiPenerimaan($pengiriman);
        $waktu = now();
        $penerimaanId = DB::table('penerimaan')->insertGetId([
            'pengiriman_id' => $pengiriman->id,
            'pencatat_id' => $pencatat->id,
            'waktu_diterima' => $waktu,
            'bukti_foto' => $foto[0],
            'bukti_foto_lainnya' => json_encode(array_slice($foto, 1), JSON_THROW_ON_ERROR),
            'catatan' => $data['catatan'] ?? null,
            'ref_operasi' => $ref,
            'created_at' => $waktu,
            'updated_at' => $waktu,
        ]);

        foreach ($detail as $item) {
            $isian = $data['item'][$item->id];
            DB::table('detail_penerimaan')->insert([
                'penerimaan_id' => $penerimaanId,
                'komoditas_id' => $item->komoditas_id,
                'jumlah_dikirim' => $item->jumlah_dikirim,
                'jumlah_diterima' => $isian['jumlah'],
                'alasan_selisih' => $isian['alasan'] ?? null,
                'created_at' => $waktu,
                'updated_at' => $waktu,
            ]);
            if ($gudang !== null && bccomp((string) $isian['jumlah'], '0', 3) > 0) {
                $this->stok->catatPenerimaan(
                    $this->stok->ambilAtauBuatStok($gudang, $item->komoditas_id),
                    $isian['jumlah'],
                    $pencatat,
                    [
                        'ref_operasi' => $ref.'-'.$item->komoditas_id,
                        'pengiriman_id' => $pengiriman->id,
                    ],
                );
            }
        }

        $pengiriman->status = Pengiriman::STATUS_SELESAI;
        $pengiriman->draf_penerimaan = null;
        $pengiriman->save();

        $this->perbaruiStatusLaporan($pengiriman);
    }

    private function perbaruiStatusLaporan(Pengiriman $pengiriman): void
    {
        $laporan = $pengiriman->laporan()
            ->whereIn('status', Laporan::STATUS_SIAP_DIKIRIM)
            ->lockForUpdate()
            ->first();
        $laporan?->update([
            'status' => app(LayananKebutuhanLaporan::class)->terpenuhi($laporan)
                ? Laporan::STATUS_SELESAI
                : Laporan::STATUS_DITERIMA_SEBAGIAN,
        ]);
    }
}
