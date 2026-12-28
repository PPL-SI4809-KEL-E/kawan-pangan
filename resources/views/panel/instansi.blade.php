{{-- PBI-04 · Panel Badan Resmi (PSKE-16, PSKE-31). Tampilan v2: PSKE-92, ringkasan prioritas: PSKE-146 --}}
@extends('layouts.panel')

@section('title', 'Panel Badan Resmi')

@section('content')
<div class="stack stack-lg">
    <section class="welcome-card">
        <div>
            <p class="eyebrow">Panel Badan Resmi</p>
            <h1>Selamat datang, {{ auth()->user()->name }}</h1>
        </div>
        <p>Kelola gudang instansi Anda, tentukan kecamatan yang dilayani, dan siapkan pencatatan stok.</p>
        <div class="welcome-facts">
            <span class="welcome-fact"><svg class="icon icon-sm"><use href="#i-building"/></svg>Instansi <strong>{{ auth()->user()->instansi?->nama ?? 'Belum ditentukan' }}</strong></span>
            @if (isset($gudangList))
                <span class="welcome-fact"><svg class="icon icon-sm"><use href="#i-warehouse"/></svg><strong>{{ $gudangList->count() }}</strong> gudang terdaftar</span>
            @endif
        </div>
    </section>

    @isset($prioritas)
        @include('panel.partials.prioritas', ['prioritas' => $prioritas, 'peran' => 'instansi'])
    @endisset

    @include('panel.partials.notifikasi', [
        'notifikasi' => $notifikasi ?? collect(),
        'judul' => 'Notifikasi stok kritis',
        'keterangan' => 'Peringatan saat status stok gudang instansi Anda berubah menjadi kritis.',
    ])

    {{-- Daftar gudang instansi dan akses Layar M-12 (PSKE-48 / PBI-10) --}}
    <section id="gudang">
        <div class="section-head">
            <h2>Gudang instansi</h2>
            <p>Atur cakupan kecamatan dan gudang utama logistik pangan.</p>
        </div>
        @if (isset($gudangList) && $gudangList->isNotEmpty())
            <div class="table-wrap">
                <table class="table table-kartu">
                    <thead>
                        <tr>
                            <th scope="col">Nama gudang</th>
                            <th scope="col">Wilayah</th>
                            <th scope="col">Alamat</th>
                            <th scope="col">Status</th>
                            <th scope="col" class="actions">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($gudangList as $gdg)
                            <tr>
                                <td data-label="Nama gudang"><strong>{{ $gdg->nama }}</strong></td>
                                <td data-label="Wilayah">{{ $gdg->wilayah ? $gdg->wilayah->nama : '-' }}</td>
                                <td class="text-muted" data-label="Alamat">{{ $gdg->alamat }}</td>
                                <td data-label="Status">
                                    <span class="badge {{ $gdg->aktif ? 'badge-aman' : 'badge-netral' }}">{{ $gdg->aktif ? 'Aktif' : 'Nonaktif' }}</span>
                                </td>
                                <td class="actions" data-label="Aksi">
                                    @if (auth()->user()->isPengelolaInstansi())
                                        <a href="{{ route('panel.instansi.gudang.cakupan.index', $gdg) }}" class="btn btn-primary btn-sm">Atur cakupan</a>
                                    @else
                                        <span class="text-muted">Hanya pengelola</span>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @else
            <div class="card empty-state">
                <span class="tile-icon"><svg class="icon"><use href="#i-warehouse"/></svg></span>
                <strong>Belum ada gudang untuk instansi ini</strong>
                <span>Minta Superadmin mendaftarkan gudang instansi Anda di menu Data master.</span>
            </div>
        @endif
    </section>

    <section>
        <div class="section-head">
            <h2>Menu kerja</h2>
            <p>Kelola stok, pengiriman bantuan, dan pantau peta ketersediaan.</p>
        </div>
        <div class="tile-grid">
            <a class="tile" href="{{ route('panel.instansi.stok.index') }}">
                <span class="tile-icon"><svg class="icon"><use href="#i-chart"/></svg></span>
                <h3 class="tile-title">Stok dan mutasi</h3>
                <p>Lihat stok tiap gudang dan catat barang masuk, penyaluran, rusak, retur, atau stock opname.</p>
                <span class="tile-foot">Buka daftar stok <svg class="icon icon-sm"><use href="#i-arrow-right"/></svg></span>
            </a>
            <a class="tile" href="{{ route('panel.instansi.pengiriman.index') }}">
                <span class="tile-icon"><svg class="icon"><use href="#i-truck"/></svg></span>
                <h3 class="tile-title">Pengiriman bantuan</h3>
                <p>Berangkatkan pengiriman yang sudah disetujui dan perbarui checkpoint perjalanan dari lapangan.</p>
                <span class="tile-foot">Buka daftar pengiriman <svg class="icon icon-sm"><use href="#i-arrow-right"/></svg></span>
            </a>
            <a class="tile" href="{{ url('/') }}">
                <span class="tile-icon"><svg class="icon"><use href="#i-layers"/></svg></span>
                <h3 class="tile-title">Peta ketersediaan</h3>
                <p>Lihat status stok per kecamatan di peta publik.</p>
                <span class="tile-foot">Buka peta <svg class="icon icon-sm"><use href="#i-arrow-right"/></svg></span>
            </a>
        </div>
    </section>
</div>
@endsection
