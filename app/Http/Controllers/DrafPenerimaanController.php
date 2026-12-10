<?php

namespace App\Http\Controllers;

use App\Models\Pengiriman;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class DrafPenerimaanController extends Controller
{
    private const ALASAN = ['Rusak saat pengiriman', 'Kurang dari surat jalan', 'Lebih dari surat jalan', 'Lainnya'];

    public function index(Request $request)
    {
        $pengiriman = Pengiriman::untukPengguna($request->user())->where('status', Pengiriman::STATUS_TIBA)
            ->orderByDesc('id')->paginate(20);

        return view('panel.penerimaan.index', compact('pengiriman'));
    }

    private function pastikanBisaDiisi(Pengiriman $pengiriman): void
    {
        Gate::authorize('view', $pengiriman);
        abort_unless($pengiriman->status === Pengiriman::STATUS_TIBA, 409, 'Pengiriman belum tiba atau sudah selesai.');
    }

    public function edit(Pengiriman $pengiriman)
    {
        $this->pastikanBisaDiisi($pengiriman);
        $pengiriman->load('detail.komoditas');

        return view('panel.penerimaan.edit', ['pengiriman' => $pengiriman, 'alasan' => self::ALASAN]);
    }

    public function simpan(Request $request, Pengiriman $pengiriman)
    {
        $this->pastikanBisaDiisi($pengiriman);
        $data = $request->validate([
            'item' => ['required', 'array'],
            'item.*' => ['array:jumlah,alasan'],
            'item.*.jumlah' => ['nullable', 'regex:/^\d{1,11}(\.\d{1,3})?$/D'],
            'item.*.alasan' => ['nullable', Rule::in(self::ALASAN)],
            'catatan' => ['nullable', 'string', 'max:500'],
            'foto' => ['sometimes', 'array', 'min:1', 'max:3'],
            'foto.*' => ['required', 'file', 'image', 'mimes:jpg,jpeg,png', 'max:5120'],
        ]);
        $baru = [];
        try {
            $lama = DB::transaction(function () use ($pengiriman, $request, $data, &$baru) {
                $kiriman = Pengiriman::lockForUpdate()->findOrFail($pengiriman->id);
                $this->pastikanBisaDiisi($kiriman);
                $detail = $kiriman->detail()->get()->keyBy('id');
                if (array_diff_key($data['item'], $detail->all()) || array_diff_key($detail->all(), $data['item'])) {
                    throw ValidationException::withMessages(['item' => 'Daftar item berubah. Muat ulang formulir.']);
                }
                foreach ($data['item'] as $id => $item) {
                    $jumlah = $item['jumlah'] ?? null;
                    if ($jumlah !== null && bccomp((string) $jumlah, $detail[$id]->jumlah_dikirim, 3) !== 0 && empty($item['alasan'])) {
                        throw ValidationException::withMessages(["item.$id.alasan" => 'Pilih alasan selisih untuk item ini.']);
                    }
                }
                foreach ($request->file('foto', []) as $foto) {
                    $path = $foto->store('penerimaan/'.$kiriman->id, 'local');
                    if ($path === false) {
                        throw new \RuntimeException('Gagal menyimpan bukti foto.');
                    }
                    $baru[] = $path;
                }
                $lama = $kiriman->draf_penerimaan['foto'] ?? [];
                $kiriman->draf_penerimaan = [
                    'item' => $data['item'], 'catatan' => $data['catatan'] ?? null,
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

        return back()->with('sukses', 'Draf penerimaan tersimpan.');
    }
}
