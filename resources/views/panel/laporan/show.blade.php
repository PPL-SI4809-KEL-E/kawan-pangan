{{-- PBI-19 · Layar M-09 Detail laporan kebutuhan dan riwayat status (PSKE-121) --}}
@extends('layouts.panel')

@section('title', 'Laporan ' . $laporan->kode_laporan)

@section('content')
<div class="page-header">
    <div>
        <div class="breadcrumb-bar">
            <a href="{{ route('panel.wilayah.laporan.index') }}" class="btn btn-ghost btn-sm btn-back">&larr; Kembali ke daftar laporan</a>
        </div>
        <h1>Laporan {{ $laporan->kode_laporan }} <x-badge-data-contoh :contoh="$laporan->is_contoh" /></h1>
        <p>{{ $laporan->wilayah?->nama ?? $laporan->kode_wilayah }}</p>
    </div>
    <div class="page-actions">
        <span class="badge {{ $laporan->badgeStatus() }}">{{ $laporan->labelStatus() }}</span>
        @can('update', $laporan)
            <a class="btn btn-secondary" href="{{ route('panel.wilayah.laporan.edit', $laporan) }}">Ubah laporan</a>
            <form method="post" action="{{ route('panel.wilayah.laporan.ajukan', $laporan) }}" data-confirm="Ajukan laporan ini?" data-confirm-pesan="Setelah diajukan, laporan tidak bisa diubah atau dihapus lagi." data-confirm-tombol="Ya, ajukan">
                @csrf
                <button class="btn btn-primary" type="submit">Ajukan laporan</button>
            </form>
        @endcan
    </div>
</div>

@cannot('update', $laporan)
    @if (! $laporan->masihDraf())
        <p class="alert alert-info" role="note">Laporan sudah {{ strtolower($laporan->labelStatus()) }}, jadi tidak bisa diubah atau dihapus lagi.</p>
    @endif
@endcannot

@include('panel.laporan.rincian', ['ruteLampiran' => 'panel.wilayah.laporan.lampiran'])

@can('delete', $laporan)
    <section class="card" aria-labelledby="judul-hapus">
        <h2 class="card-title" id="judul-hapus">Hapus laporan</h2>
        <p class="card-lead">Laporan Draf beserta item dan lampirannya akan dihapus permanen dan tidak bisa dikembalikan.</p>
        <form method="post" action="{{ route('panel.wilayah.laporan.destroy', $laporan) }}" data-confirm="Hapus laporan {{ $laporan->kode_laporan }}?" data-confirm-pesan="Laporan beserta item dan lampirannya dihapus permanen dan tidak bisa dikembalikan." data-confirm-tombol="Ya, hapus permanen" data-confirm-bahaya>
            @csrf
            @method('DELETE')
            <button class="btn btn-danger" type="submit">Hapus laporan ini</button>
        </form>
    </section>
@endcan
@endsection
