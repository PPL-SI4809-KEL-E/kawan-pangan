{{-- PBI-19 · Layar M-09 Detail laporan kebutuhan dan riwayat status (PSKE-121) --}}
@extends('layouts.panel')

@section('title', 'Laporan ' . $laporan->kode_laporan)

@php
    // Angka kuantitas: pemisah ribuan titik, desimal koma, nol di belakang dibuang.
    $angka = function ($nilai) {
        $teks = number_format((float) $nilai, 3, ',', '.');
        return rtrim(rtrim($teks, '0'), ',');
    };
    $kelasRiwayat = [
        \App\Models\Laporan::STATUS_DIVERIFIKASI => 'is-masuk',
        \App\Models\Laporan::STATUS_SELESAI => 'is-masuk',
        \App\Models\Laporan::STATUS_DIAJUKAN => 'is-keluar',
        \App\Models\Laporan::STATUS_DITOLAK => 'is-rusak',
    ];
@endphp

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
        @endcan
        @can('ajukan', $laporan)
            <form method="post" action="{{ route('panel.wilayah.laporan.ajukan', $laporan) }}" class="inline-form">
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

@if ($laporan->status === \App\Models\Laporan::STATUS_DITOLAK && filled($laporan->alasan_penolakan))
    <div class="alert alert-error" role="note">
        <strong>Alasan penolakan:</strong> {{ $laporan->alasan_penolakan }}
    </div>
@endif
@if (filled($laporan->alasan_penutupan))
    <div class="alert alert-info" role="note">
        <strong>Alasan penutupan:</strong> {{ $laporan->alasan_penutupan }}
    </div>
@endif

<div class="grid grid-2">
    <section class="card" aria-labelledby="judul-informasi">
        <h2 class="card-title" id="judul-informasi">Informasi laporan</h2>
        <table class="kv-table">
            <tr><th scope="row">Jenis</th><td>{{ $laporan->labelJenis() }}</td></tr>
            <tr><th scope="row">Urgensi</th><td>{{ $laporan->labelUrgensi() }}</td></tr>
            <tr><th scope="row">Pelapor</th><td>{{ $laporan->pelapor?->name ?? '–' }}</td></tr>
            <tr><th scope="row">Deskripsi</th><td>{{ filled($laporan->deskripsi) ? $laporan->deskripsi : '–' }}</td></tr>
        </table>
    </section>

    <section class="card" aria-labelledby="judul-riwayat">
        <h2 class="card-title" id="judul-riwayat">Riwayat status</h2>
        <ol class="timeline">
            @foreach ($riwayat as $langkah)
                <li class="{{ $kelasRiwayat[$langkah['status']] ?? '' }}" data-riwayat="{{ $langkah['status'] }}">
                    <p class="timeline-title">{{ $langkah['label'] }}</p>
                    <p class="timeline-time">
                        {{ $langkah['waktu']?->translatedFormat('d M Y H:i') ?? 'Waktu tidak tercatat' }}
                        @if ($langkah['oleh']) · {{ $langkah['oleh'] }} @endif
                    </p>
                </li>
            @endforeach
        </ol>
    </section>
</div>

<section class="card" aria-labelledby="judul-item">
    <h2 class="card-title" id="judul-item">Item komoditas</h2>
    <div class="table-wrap" tabindex="0" role="region" aria-label="Item komoditas laporan">
        <table class="table">
            <thead>
                <tr>
                    <th scope="col">Komoditas</th>
                    <th scope="col">Satuan</th>
                    <th scope="col" class="num">Jumlah dibutuhkan</th>
                    <th scope="col" class="num">Stok dilaporkan</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($laporan->detail as $item)
                    <tr>
                        <td><strong>{{ $item->komoditas?->nama ?? '–' }}</strong></td>
                        <td>{{ $item->komoditas?->satuan ?? '–' }}</td>
                        <td class="num">{{ $angka($item->jumlah_dibutuhkan) }}</td>
                        <td class="num">{{ $item->stok_dilaporkan === null ? '–' : $angka($item->stok_dilaporkan) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="4">Laporan ini belum memiliki item komoditas.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</section>

<section class="card" aria-labelledby="judul-lampiran">
    <h2 class="card-title" id="judul-lampiran">Lampiran</h2>
    <p class="card-lead">Lampiran disimpan privat dan hanya bisa diunduh oleh akun yang berhak melihat laporan ini.</p>
    @if ($laporan->lampiran->isEmpty())
        <p class="text-muted">Tidak ada lampiran.</p>
    @else
        <ul class="stack">
            @foreach ($laporan->lampiran as $lampiran)
                <li class="cluster">
                    <svg class="icon icon-sm" aria-hidden="true"><use href="#i-file"/></svg>
                    <a href="{{ route('panel.wilayah.laporan.lampiran', [$laporan, $lampiran]) }}">{{ $lampiran->namaBerkas() }}</a>
                    @if ($lampiran->diunggah_pada)
                        <span class="text-muted text-xs">{{ $lampiran->diunggah_pada->translatedFormat('d M Y H:i') }}</span>
                    @endif
                </li>
            @endforeach
        </ul>
    @endif
</section>

@can('delete', $laporan)
    <section class="card" aria-labelledby="judul-hapus">
        <h2 class="card-title" id="judul-hapus">Hapus laporan</h2>
        <p class="card-lead">Laporan Draf beserta item dan lampirannya akan dihapus permanen dan tidak bisa dikembalikan.</p>
        <details>
            <summary class="btn btn-secondary">Hapus laporan ini</summary>
            <form method="post" action="{{ route('panel.wilayah.laporan.destroy', $laporan) }}" class="cluster">
                @csrf
                @method('DELETE')
                <span>Yakin hapus laporan {{ $laporan->kode_laporan }}?</span>
                <button class="btn btn-danger" type="submit">Ya, hapus permanen</button>
            </form>
        </details>
    </section>
@endcan
@endsection
