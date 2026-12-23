{{-- PBI-04 · Panel Kepala Wilayah (PSKE-16, PSKE-31). Tampilan v2: PSKE-92, pembaruan Sprint 3: PSKE-140, ringkasan prioritas: PSKE-146 --}}
@extends('layouts.panel')

@section('title', 'Panel Kepala Wilayah')

@section('content')
<div class="stack stack-lg">
    <section class="welcome-card">
        <div>
            <p class="eyebrow">Panel Kepala Wilayah</p>
            <h1>Selamat datang, {{ auth()->user()->name }}</h1>
        </div>
        <p>Pantau ketersediaan pangan di wilayah Anda dan kelola laporan kebutuhan bila stok mulai menipis.</p>
        <div class="welcome-facts">
            @php($wilayahPenugasan = auth()->user()->wilayah)
            <span class="welcome-fact"><svg class="icon icon-sm"><use href="#i-pin"/></svg>Wilayah penugasan
                @if ($wilayahPenugasan)
                    <strong>{{ $wilayahPenugasan->nama }}</strong> <span class="mono text-muted">{{ $wilayahPenugasan->kode }}</span>
                @else
                    <strong>{{ auth()->user()->kode_wilayah ?: 'Belum ditentukan' }}</strong>
                @endif
            </span>
        </div>
    </section>

    @isset($prioritas)
        @include('panel.partials.prioritas', ['prioritas' => $prioritas, 'peran' => 'wilayah'])
    @endisset

    @if (isset($notifikasi) && $notifikasi->isNotEmpty())
        <section aria-labelledby="judul-notifikasi">
            <div class="section-head">
                <h2 id="judul-notifikasi">Notifikasi laporan</h2>
                <p>Hasil pemeriksaan laporan Anda oleh Badan Resmi.</p>
            </div>
            <ul class="card stack">
                @foreach ($notifikasi as $n)
                    <li class="cluster">
                        @unless ($n->dibaca)<span class="badge badge-info">Baru</span>@endunless
                        <a href="{{ url($n->tautan) }}">{{ $n->pesan }}</a>
                        <span class="text-muted text-xs">{{ $n->dibuat_pada?->translatedFormat('d M Y H:i') }}</span>
                    </li>
                @endforeach
            </ul>
        </section>
    @endif

    <section>
        <div class="section-head">
            <h2>Fitur wilayah</h2>
            <p>Pantau ketersediaan stok wilayah dan kelola laporan kebutuhan pangan.</p>
        </div>
        <div class="tile-grid">
            <a class="tile" href="{{ url('/') }}">
                <span class="tile-icon"><svg class="icon"><use href="#i-layers"/></svg></span>
                <h3 class="tile-title">Peta ketersediaan</h3>
                <p>Lihat status stok per kecamatan di peta publik.</p>
                <span class="tile-foot">Buka peta <svg class="icon icon-sm"><use href="#i-arrow-right"/></svg></span>
            </a>
            <a class="tile" href="{{ route('panel.wilayah.laporan.index') }}">
                <span class="tile-icon"><svg class="icon"><use href="#i-file"/></svg></span>
                <h3 class="tile-title">Laporan kebutuhan pangan</h3>
                <p>Pantau status, ubah draf, dan lihat rincian laporan kebutuhan untuk wilayah Anda.</p>
                <span class="tile-foot">Buka daftar laporan <svg class="icon icon-sm"><use href="#i-arrow-right"/></svg></span>
            </a>
            <a class="tile" href="{{ route('panel.wilayah.penerimaan.index') }}">
                <span class="tile-icon"><svg class="icon"><use href="#i-inbox"/></svg></span>
                <h3 class="tile-title">Penerimaan bantuan</h3>
                <p>Konfirmasi jumlah komoditas bantuan yang tiba, selisih, dan bukti foto.</p>
                <span class="tile-foot">Buka pengiriman masuk</span>
            </a>
        </div>
    </section>
</div>
@endsection
