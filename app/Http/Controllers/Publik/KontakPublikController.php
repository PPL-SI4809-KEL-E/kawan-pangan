<?php

namespace App\Http\Controllers\Publik;

use App\Http\Controllers\Controller;
use App\Models\Kontak;
use Illuminate\Http\Request;
use Illuminate\View\View;

class KontakPublikController extends Controller
{
    public function index(Request $request): View
    {
        $filter = $request->validate([
            'q' => ['nullable', 'string', 'max:150'],
        ]);

        $kontak = Kontak::with(['wilayah', 'instansi'])
            ->when($filter['q'] ?? null, function ($query, $q) {
                $query->where(function ($sub) use ($q) {
                    $sub->where('nama', 'like', '%'.$q.'%')
                        ->orWhere('jabatan', 'like', '%'.$q.'%')
                        ->orWhereHas('wilayah', fn ($w) => $w->where('nama', 'like', '%'.$q.'%'))
                        ->orWhereHas('instansi', fn ($i) => $i->where('nama', 'like', '%'.$q.'%'));
                });
            })
            ->orderBy('nama')
            ->orderBy('id')
            ->paginate(20)
            ->withQueryString();

        return view('publik.kontak.index', compact('kontak', 'filter'));
    }
}
