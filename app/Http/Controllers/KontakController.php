<?php

namespace App\Http\Controllers;

use App\Models\Instansi;
use App\Models\Kontak;
use App\Models\Wilayah;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class KontakController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();
        $this->pastikanBerhak($user);

        $filter = $request->validate([
            'q' => ['nullable', 'string', 'max:150'],
        ]);

        $kontak = Kontak::with(['wilayah', 'instansi'])
            ->when(!$user->isSuperadmin(), fn ($query) => $query->where('instansi_id', $user->instansi_id))
            ->when($filter['q'] ?? null, function ($query, $q) {
                $query->where(function ($sub) use ($q) {
                    $sub->where('nama', 'like', '%'.$q.'%')
                        ->orWhere('jabatan', 'like', '%'.$q.'%')
                        ->orWhere('email', 'like', '%'.$q.'%');
                });
            })
            ->orderBy('nama')
            ->orderBy('id')
            ->paginate(20)
            ->withQueryString();

        return view('panel.kontak.index', [
            'kontak' => $kontak,
            'filter' => $filter,
            'routePrefix' => $this->routePrefix($user),
            'isSuperadmin' => $user->isSuperadmin(),
        ]);
    }

    public function create(Request $request): View
    {
        $user = $request->user();
        $this->pastikanBerhak($user);

        return view('panel.kontak.form', [
            'kontak' => new Kontak,
            'wilayahList' => Wilayah::orderBy('nama')->get(['kode', 'nama']),
            'instansiList' => $user->isSuperadmin() ? Instansi::orderBy('nama')->get(['id', 'nama']) : collect(),
            'routePrefix' => $this->routePrefix($user),
            'isSuperadmin' => $user->isSuperadmin(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $user = $request->user();
        $this->pastikanBerhak($user);

        $data = $this->validasi($request, $user->isSuperadmin());
        $data['instansi_id'] = $user->isSuperadmin()
            ? ($data['instansi_id'] ?? null)
            : $user->instansi_id;

        Kontak::create($data);

        return to_route($this->routePrefix($user).'index')
            ->with('sukses', 'Kontak berhasil ditambahkan.');
    }

    public function edit(Request $request, Kontak $kontak): View
    {
        $user = $request->user();
        $this->pastikanBerhak($user, $kontak);

        return view('panel.kontak.form', [
            'kontak' => $kontak,
            'wilayahList' => Wilayah::orderBy('nama')->get(['kode', 'nama']),
            'instansiList' => $user->isSuperadmin() ? Instansi::orderBy('nama')->get(['id', 'nama']) : collect(),
            'routePrefix' => $this->routePrefix($user),
            'isSuperadmin' => $user->isSuperadmin(),
        ]);
    }

    public function update(Request $request, Kontak $kontak): RedirectResponse
    {
        $user = $request->user();
        $this->pastikanBerhak($user, $kontak);

        $data = $this->validasi($request, $user->isSuperadmin());
        $data['instansi_id'] = $user->isSuperadmin()
            ? ($data['instansi_id'] ?? null)
            : $user->instansi_id;

        $kontak->update($data);

        return to_route($this->routePrefix($user).'index')
            ->with('sukses', 'Kontak berhasil diperbarui.');
    }

    public function destroy(Request $request, Kontak $kontak): RedirectResponse
    {
        $user = $request->user();
        $this->pastikanBerhak($user, $kontak);

        $kontak->delete();

        return to_route($this->routePrefix($user).'index')
            ->with('sukses', 'Kontak berhasil dihapus.');
    }

    private function pastikanBerhak($user, ?Kontak $kontak = null): void
    {
        abort_unless($user && ($user->isSuperadmin() || $user->isPengelolaInstansi()), 403);

        if ($kontak !== null && !$user->isSuperadmin()) {
            abort_unless((int) $kontak->instansi_id === (int) $user->instansi_id, 403);
        }
    }

    private function routePrefix($user): string
    {
        return $user->isSuperadmin() ? 'admin.kontak.' : 'panel.instansi.kontak.';
    }

    private function validasi(Request $request, bool $isSuperadmin): array
    {
        $rules = [
            'kode_wilayah' => ['required', 'string', 'exists:wilayah,kode'],
            'nama' => ['required', 'string', 'max:60', 'not_regex:/\d/'],
            'jabatan' => ['nullable', 'string', 'max:50'],
            'telepon' => ['nullable', 'string', 'max:14', 'regex:/^[+]?[0-9][0-9\s-]*$/'],
            'email' => ['nullable', 'email', 'max:50'],
        ];

        if ($isSuperadmin) {
            $rules['instansi_id'] = ['nullable', 'integer', 'exists:instansi,id'];
        }

        return $request->validate($rules, [
            'nama.not_regex' => 'Nama tidak boleh mengandung angka.',
            'telepon.regex' => 'Nomor telepon hanya boleh berisi angka, spasi, +, atau -.',
        ]);
    }
}
