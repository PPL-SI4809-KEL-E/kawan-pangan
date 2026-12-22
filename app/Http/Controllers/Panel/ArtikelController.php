<?php

namespace App\Http\Controllers\Panel;

use App\Http\Controllers\Controller;
use App\Models\Artikel;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ArtikelController extends Controller
{
    public function index(Request $request): View
    {
        $this->pastikanPengelola($request);

        $filter = $request->validate([
            'q' => ['nullable', 'string', 'max:150'],
            'status' => ['nullable', 'in:terbit,draf'],
        ]);

        $artikel = Artikel::with('penulis')
            ->when($filter['q'] ?? null, fn ($query, $q) => $query->where('judul', 'like', '%'.$q.'%'))
            ->when(($filter['status'] ?? null) === 'terbit', fn ($query) => $query->where('terbit', true))
            ->when(($filter['status'] ?? null) === 'draf', fn ($query) => $query->where('terbit', false))
            ->latest('updated_at')
            ->paginate(15)
            ->withQueryString();

        return view('panel.artikel.index', compact('artikel', 'filter'));
    }

    public function create(Request $request): View
    {
        $this->pastikanPengelola($request);

        return view('panel.artikel.form', ['artikel' => new Artikel]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->pastikanPengelola($request);

        $data = $this->validasi($request);
        $terbit = $request->boolean('terbit');

        Artikel::create([
            'penulis_id' => $request->user()->id,
            'judul' => $data['judul'],
            'isi' => $data['isi'],
            'kategori' => $data['kategori'] ?? null,
            'terbit' => $terbit,
            'diterbitkan_pada' => $terbit ? now() : null,
        ]);

        return to_route('panel.instansi.artikel.index')
            ->with('sukses', 'Artikel berhasil ditambahkan.');
    }

    public function show(Request $request, Artikel $artikel): View
    {
        $this->pastikanPengelola($request);
        $artikel->load('penulis');

        return view('panel.artikel.show', compact('artikel'));
    }

    public function edit(Request $request, Artikel $artikel): View
    {
        $this->pastikanPengelola($request);

        return view('panel.artikel.form', compact('artikel'));
    }

    public function update(Request $request, Artikel $artikel): RedirectResponse
    {
        $this->pastikanPengelola($request);

        $data = $this->validasi($request);
        $terbit = $request->boolean('terbit');

        $artikel->update([
            'judul' => $data['judul'],
            'isi' => $data['isi'],
            'kategori' => $data['kategori'] ?? null,
            'terbit' => $terbit,
            'diterbitkan_pada' => $terbit ? ($artikel->diterbitkan_pada ?? now()) : null,
        ]);

        return to_route('panel.instansi.artikel.index')
            ->with('sukses', 'Artikel berhasil diperbarui.');
    }

    public function destroy(Request $request, Artikel $artikel): RedirectResponse
    {
        $this->pastikanPengelola($request);
        $artikel->delete();

        return to_route('panel.instansi.artikel.index')
            ->with('sukses', 'Artikel berhasil dihapus.');
    }

    private function pastikanPengelola(Request $request): void
    {
        abort_unless($request->user()?->isPengelolaInstansi(), 403);
    }

    private function validasi(Request $request): array
    {
        return $request->validate([
            'judul' => ['required', 'string', 'max:255'],
            'isi' => ['required', 'string'],
            'kategori' => ['nullable', 'string', 'max:100'],
            'terbit' => ['nullable', 'boolean'],
        ]);
    }
}
