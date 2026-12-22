{{-- PBI-04 · M-10 Panel Superadmin (PSKE-16, PSKE-31). Tampilan v2: PSKE-92, ringkasan nyata: PSKE-142, ringkasan prioritas: PSKE-146 --}}
@extends('layouts.admin')

@section('title', 'Panel Superadmin')

@php
    $r = $ringkasan ?? [
        'akun_menunggu' => 0,
        'wilayah' => 0,
        'gudang_aktif' => 0,
        'gudang_total' => 0,
        'komoditas' => 0,
        'instansi' => 0,
        'ambang_kritis' => 14,
        'ambang_aman' => 30,
    ];
    $fmt = fn (int $n): string => number_format($n, 0, ',', '.');
@endphp

@section('content')
<div class="stack stack-lg">
    <section class="welcome-card">
        <div>
            <p class="eyebrow">Panel Superadmin</p>
            <h1>Selamat datang, {{ auth()->user()->name }}</h1>
        </div>
        <p>Verifikasi pendaftar baru dan jaga data master tetap rapi. Data ini dipakai peta, laporan, dan perhitungan status stok.</p>
        <div class="welcome-facts">
            <span class="welcome-fact"><svg class="icon icon-sm" aria-hidden="true"><use href="#i-user-check"/></svg><strong class="num">{{ $fmt($r['akun_menunggu']) }}</strong> akun menunggu verifikasi</span>
            <span class="welcome-fact"><svg class="icon icon-sm" aria-hidden="true"><use href="#i-map"/></svg><strong class="num">{{ $fmt($r['wilayah']) }}</strong> wilayah terdaftar</span>
            <span class="welcome-fact"><svg class="icon icon-sm" aria-hidden="true"><use href="#i-warehouse"/></svg><strong class="num">{{ $fmt($r['gudang_aktif']) }}</strong> gudang aktif</span>
        </div>
    </section>

    @isset($prioritas)
        @include('panel.partials.prioritas', ['prioritas' => $prioritas, 'peran' => 'admin'])
    @endisset

    <section>
        <div class="section-head">
            <h2>Pekerjaan rutin</h2>
            <p>Mulai dari antrean pendaftar, lalu periksa kelengkapan data master.</p>
        </div>
        <div class="tile-grid">
            <a class="tile" href="{{ route('admin.akun.index') }}">
                <div class="cluster">
                    <span class="tile-icon"><svg class="icon" aria-hidden="true"><use href="#i-user-check"/></svg></span>
                    @if ($r['akun_menunggu'] > 0)
                        <span class="badge badge-waspada num">{{ $fmt($r['akun_menunggu']) }} menunggu</span>
                    @else
                        <span class="badge badge-aman">Semua diperiksa</span>
                    @endif
                </div>
                <h3 class="tile-title">Verifikasi akun</h3>
                <p>Periksa surat tugas Kepala Wilayah dan staf Badan Resmi, lalu aktifkan dengan penugasan wilayah atau instansi.</p>
                <span class="tile-foot">Buka antrean <svg class="icon icon-sm" aria-hidden="true"><use href="#i-arrow-right"/></svg></span>
            </a>
            <a class="tile" href="{{ route('admin.wilayah.index') }}">
                <div class="cluster">
                    <span class="tile-icon"><svg class="icon" aria-hidden="true"><use href="#i-map"/></svg></span>
                    <span class="badge {{ $r['wilayah'] > 0 ? 'badge-netral' : 'badge-waspada' }} num">{{ $fmt($r['wilayah']) }} wilayah</span>
                </div>
                <h3 class="tile-title">Master wilayah</h3>
                <p>Impor kode wilayah Kemendagri dan jumlah penduduk untuk peta dan laporan.</p>
                <span class="tile-foot">Kelola wilayah <svg class="icon icon-sm" aria-hidden="true"><use href="#i-arrow-right"/></svg></span>
            </a>
            <a class="tile" href="{{ route('admin.gudang.index') }}">
                <div class="cluster">
                    <span class="tile-icon"><svg class="icon" aria-hidden="true"><use href="#i-warehouse"/></svg></span>
                    <span class="badge badge-netral num">{{ $fmt($r['gudang_aktif']) }}/{{ $fmt($r['gudang_total']) }} aktif</span>
                </div>
                <h3 class="tile-title">Gudang dan cakupan</h3>
                <p>Daftarkan gudang tiap instansi dan atur kecamatan yang dilayani.</p>
                <span class="tile-foot">Kelola gudang <svg class="icon icon-sm" aria-hidden="true"><use href="#i-arrow-right"/></svg></span>
            </a>
            <a class="tile" href="{{ route('admin.komoditas.index') }}">
                <div class="cluster">
                    <span class="tile-icon"><svg class="icon" aria-hidden="true"><use href="#i-package"/></svg></span>
                    <span class="badge badge-netral num">{{ $fmt($r['komoditas']) }} komoditas</span>
                </div>
                <h3 class="tile-title">Komoditas</h3>
                <p>Jenis pangan yang dicatat beserta satuannya.</p>
                <span class="tile-foot">Kelola komoditas <svg class="icon icon-sm" aria-hidden="true"><use href="#i-arrow-right"/></svg></span>
            </a>
            <a class="tile" href="{{ route('admin.instansi.index') }}">
                <div class="cluster">
                    <span class="tile-icon"><svg class="icon" aria-hidden="true"><use href="#i-building"/></svg></span>
                    <span class="badge badge-netral num">{{ $fmt($r['instansi']) }} instansi</span>
                </div>
                <h3 class="tile-title">Instansi</h3>
                <p>Badan resmi pemilik gudang, seperti Bulog atau dinas ketahanan pangan.</p>
                <span class="tile-foot">Kelola instansi <svg class="icon icon-sm" aria-hidden="true"><use href="#i-arrow-right"/></svg></span>
            </a>
            <a class="tile" href="{{ route('admin.ambang-status.edit') }}">
                <div class="cluster">
                    <span class="tile-icon"><svg class="icon" aria-hidden="true"><use href="#i-sliders"/></svg></span>
                    <span class="badge badge-netral num">&lt;{{ $r['ambang_kritis'] }} / &gt;{{ $r['ambang_aman'] }} hari</span>
                </div>
                <h3 class="tile-title">Ambang status</h3>
                <p>Batas hari ketahanan stok untuk status Aman, Waspada, dan Kritis.</p>
                <span class="tile-foot">Atur ambang <svg class="icon icon-sm" aria-hidden="true"><use href="#i-arrow-right"/></svg></span>
            </a>
        </div>
    </section>
</div>
@endsection
