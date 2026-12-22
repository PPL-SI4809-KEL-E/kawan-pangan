<?php

namespace App\Http\Controllers\Publik;

use App\Http\Controllers\Controller;
use App\Models\Artikel;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ArtikelPublikController extends Controller
{
    public function index(Request $request): View
    {
        $filter = $request->validate([
            'q' => ['nullable', 'string', 'max:150'],
            'kategori' => ['nullable', 'string', 'max:100'],
        ]);

        $artikel = Artikel::with('penulis')
            ->terbit()
            ->when($filter['q'] ?? null, fn ($query, $q) => $query->where('judul', 'like', '%'.$q.'%'))
            ->when($filter['kategori'] ?? null, fn ($query, $kat) => $query->where('kategori', $kat))
            ->latest('diterbitkan_pada')
            ->paginate(12)
            ->withQueryString();

        $kategoriList = Artikel::terbit()
            ->whereNotNull('kategori')
            ->distinct()
            ->orderBy('kategori')
            ->pluck('kategori');

        return view('publik.artikel.index', compact('artikel', 'filter', 'kategoriList'));
    }

    public function show(Artikel $artikel): View
    {
        abort_unless($artikel->terbit, 404);
        $artikel->load('penulis');

        return view('publik.artikel.show', compact('artikel'));
    }
}
