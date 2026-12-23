{{-- PBI-19 · Ubah laporan kebutuhan selama masih Draf (PSKE-120) --}}
@extends('layouts.panel')

@section('title', 'Ubah Laporan ' . $laporan->kode_laporan)

@section('content')
<div class="page-header">
    <div>
        <div class="breadcrumb-bar">
            <a href="{{ route('panel.wilayah.laporan.show', $laporan) }}" class="btn btn-ghost btn-sm btn-back">&larr; Kembali ke detail laporan</a>
        </div>
        <h1>Ubah laporan {{ $laporan->kode_laporan }}</h1>
        <p>{{ $laporan->wilayah?->nama ?? $laporan->kode_wilayah }} · Laporan hanya bisa diubah selama masih berstatus Draf.</p>
    </div>
    <div class="page-actions">
        <span class="badge {{ $laporan->badgeStatus() }}">{{ $laporan->labelStatus() }}</span>
    </div>
</div>

<form class="stack" method="post" action="{{ route('panel.wilayah.laporan.update', $laporan) }}">
    @csrf
    @method('PUT')

    @include('panel.laporan.form')

    <div class="page-actions">
        <button class="btn btn-primary" type="submit">Simpan perubahan</button>
        <a class="btn btn-secondary" href="{{ route('panel.wilayah.laporan.show', $laporan) }}">Batal</a>
    </div>
</form>
@endsection
