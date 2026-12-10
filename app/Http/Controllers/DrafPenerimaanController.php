<?php

namespace App\Http\Controllers;

use App\Models\Pengiriman;
use Illuminate\Http\Request;

class DrafPenerimaanController extends Controller
{
    public function index(Request $request)
    {
        $pengiriman = Pengiriman::untukPengguna($request->user())->where('status', Pengiriman::STATUS_TIBA)
            ->orderByDesc('id')->paginate(20);

        return view('panel.penerimaan.index', compact('pengiriman'));
    }
}
