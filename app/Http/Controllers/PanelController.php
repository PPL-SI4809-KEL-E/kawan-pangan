<?php

namespace App\Http\Controllers;

use App\Enums\Role;
use App\Enums\StatusAkun;
use App\Models\AmbangStatus;
use App\Models\Gudang;
use App\Models\Instansi;
use App\Models\Komoditas;
use App\Models\Notifikasi;
use App\Models\User;
use App\Models\Wilayah;
use App\Services\LayananRingkasanPanel;
use Illuminate\View\View;

/**
 * Kontroler panel/dashboard per role (PSKE-31, PBI-30 / PSKE-142, PSKE-146).
 */
class PanelController extends Controller
{
    /**
     * Panel untuk peran Superadmin (/admin) beserta ringkasan angka nyata (PSKE-142).
     */
    public function admin(LayananRingkasanPanel $ringkasanPanel): View
    {
        $ambang = rescue(fn () => AmbangStatus::query()->find(1), null, false);
        $gudang = Gudang::query()
            ->selectRaw('COUNT(*) AS total, SUM(CASE WHEN aktif THEN 1 ELSE 0 END) AS aktif')
            ->toBase()
            ->first();

        return view('admin.dashboard', [
            'ringkasan' => [
                'akun_menunggu' => User::query()
                    ->where('role', '!=', Role::Superadmin)
                    ->where('status', StatusAkun::Menunggu)
                    ->count(),
                'wilayah' => Wilayah::query()->count(),
                'gudang_aktif' => (int) ($gudang->aktif ?? 0),
                'gudang_total' => (int) ($gudang->total ?? 0),
                'komoditas' => Komoditas::query()->count(),
                'instansi' => Instansi::query()->count(),
                'ambang_kritis' => (int) ($ambang->kritis_hari ?? 14),
                'ambang_aman' => (int) ($ambang->aman_hari ?? 30),
            ],
            'prioritas' => $ringkasanPanel->untuk(auth()->user()),
        ]);
    }

    /**
     * Panel untuk peran Kepala Wilayah (/panel/wilayah).
     */
    public function wilayah(LayananRingkasanPanel $ringkasanPanel): View
    {
        return view('panel.wilayah', [
            'notifikasi' => Notifikasi::query()
                ->where('penerima_id', auth()->id())
                ->latest('dibuat_pada')
                ->latest('id')
                ->limit(5)
                ->get(),
            'prioritas' => $ringkasanPanel->untuk(auth()->user()),
        ]);
    }

    /**
     * Panel untuk peran Badan Resmi (/panel/instansi).
     */
    public function instansi(LayananRingkasanPanel $ringkasanPanel): View
    {
        $user = auth()->user();
        $gudangList = $user && $user->instansi_id
            ? Gudang::where('instansi_id', $user->instansi_id)->with('wilayah')->get()
            : collect();

        return view('panel.instansi', [
            'gudangList' => $gudangList,
            'prioritas' => $ringkasanPanel->untuk($user),
        ]);
    }
}
