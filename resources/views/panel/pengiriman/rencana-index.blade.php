@extends('layouts.panel')

@section('title', 'Daftar Pengiriman')

@php
    $angka = function ($nilai): string {
        $teks = number_format((float) $nilai, 3, ',', '.');

        return rtrim(rtrim($teks, '0'), ',');
    };

    $badgeStatus = function (string $status): string {
        return match ($status) {
            'SELESAI' => 'badge-aman',
            'DISETUJUI', 'DIKIRIM', 'TIBA' => 'badge-info',
            'DIRENCANAKAN' => 'badge-waspada',
            'DIBATALKAN' => 'badge-kritis',
            default => 'badge-netral',
        };
    };
@endphp

@section('content')
<div class="page-header">
    <div>
        <h1>Daftar pengiriman</h1>
        <p>Pantau rencana pengiriman, nomor resi, gudang asal, petugas pengantar, dan rincian komoditas.</p>
    </div>
    <div class="page-actions">
        @if ($bolehBuatRencana)
            <a class="btn btn-primary" href="{{ route($prefixRute.'.create') }}">
                <svg class="icon icon-sm" aria-hidden="true"><use href="#i-truck"/></svg>
                Buat rencana pengiriman
            </a>
        @endif
    </div>
</div>

@if (session('sukses'))
    <div class="alert alert-success" role="status">
        {{ session('sukses') }}
    </div>
@endif

@if ($daftarPengiriman->isEmpty())
    <div class="card">
        <h2>Belum ada data pengiriman</h2>
        <p class="text-muted">Belum ada rencana pengiriman yang tercatat dalam ruang lingkup akses Anda.</p>
        @if ($bolehBuatRencana)
            <div class="page-actions">
                <a class="btn btn-secondary" href="{{ route($prefixRute.'.create') }}">Buat rencana pengiriman pertama</a>
            </div>
        @endif
    </div>
@else
    <div class="table-wrap" tabindex="0" role="region" aria-label="Daftar pengiriman, geser untuk melihat semua kolom">
        <table class="table">
            <thead>
                <tr>
                    <th scope="col">No. Resi</th>
                    <th scope="col">Laporan</th>
                    <th scope="col">Gudang asal</th>
                    <th scope="col">Wilayah tujuan</th>
                    <th scope="col">Petugas</th>
                    <th scope="col">Jadwal berangkat</th>
                    <th scope="col">Item komoditas</th>
                    <th scope="col">Status</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($daftarPengiriman as $pengiriman)
                    <tr>
                        <td><strong>{{ $pengiriman->no_resi }}</strong></td>
                        <td>{{ $pengiriman->laporan?->kode_laporan ?? '—' }}</td>
                        <td>{{ $pengiriman->gudangAsal?->nama ?? '—' }}</td>
                        <td>
                            {{ $pengiriman->wilayahTujuan?->nama ?? $pengiriman->kode_wilayah_tujuan }}
                            <div class="text-muted"><small>{{ $pengiriman->kode_wilayah_tujuan }}</small></div>
                        </td>
                        <td>{{ $pengiriman->petugas?->name ?? '—' }}</td>
                        <td>
                            {{ $pengiriman->jadwal_berangkat?->translatedFormat('d M Y H:i') ?? '—' }}
                            @if ($pengiriman->estimasi_tiba)
                                <div class="text-muted"><small>Est. tiba: {{ $pengiriman->estimasi_tiba->translatedFormat('d M Y H:i') }}</small></div>
                            @endif
                        </td>
                        <td>
                            @forelse ($pengiriman->detail as $item)
                                <div>
                                    {{ $item->komoditas?->nama ?? 'Komoditas #'.$item->komoditas_id }}:
                                    <strong>{{ $angka($item->jumlah_dikirim) }}</strong>
                                    {{ $item->komoditas?->satuan ?? '' }}
                                </div>
                            @empty
                                <span class="text-muted">—</span>
                            @endforelse
                        </td>
                        <td>
                            <span class="badge {{ $badgeStatus((string) $pengiriman->status) }}">
                                {{ $pengiriman->status }}
                            </span>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>

    <div class="mt-4">
        {{ $daftarPengiriman->links() }}
    </div>
@endif
@endsection
