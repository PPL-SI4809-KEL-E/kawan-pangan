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
}
