{{-- PBI-19 · Layar M-08 Daftar dan pantau status laporan kebutuhan (PSKE-119) --}}
@extends('layouts.panel')

@section('title', 'Laporan Kebutuhan')

@php
    $statusAktif = $filter['status'] ?? null;
    $totalSemua = $jumlahPerStatus->sum();
@endphp

@section('content')
<div class="page-header">
    <div>
        <h1>Laporan kebutuhan</h1>
        <p>Pantau status laporan kebutuhan pangan di wilayah Anda. Laporan berstatus Draf masih bisa diubah atau dihapus.</p>
    </div>
    @can('create', \App\Models\Laporan::class)
        <div class="page-actions">
            <a class="btn btn-primary" href="{{ route('panel.wilayah.laporan.create') }}">Buat laporan</a>
        </div>
    @endcan
</div>

<nav class="cluster" aria-label="Filter status laporan">
    <a class="btn btn-sm {{ $statusAktif === null ? 'btn-primary' : 'btn-secondary' }}"
       href="{{ route('panel.wilayah.laporan.index') }}"
       @if ($statusAktif === null) aria-current="page" @endif>
        Semua <span class="num">({{ $totalSemua }})</span>
    </a>
    @foreach (\App\Models\Laporan::TAMPILAN_STATUS as $kode => $tampilan)
        <a class="btn btn-sm {{ $statusAktif === $kode ? 'btn-primary' : 'btn-secondary' }}"
           href="{{ route('panel.wilayah.laporan.index', ['status' => $kode]) }}"
           @if ($statusAktif === $kode) aria-current="page" @endif>
            {{ $tampilan['label'] }} <span class="num">({{ $jumlahPerStatus[$kode] ?? 0 }})</span>
        </a>
    @endforeach
</nav>

@if ($laporan->isEmpty())
    @php($tanpaWilayah = trim((string) auth()->user()->kode_wilayah) === '')
    <div class="sheet">
        <div class="sheet-section">
            <div class="state {{ $tanpaWilayah ? 'state-waspada' : '' }}">
                <span class="state-icon" aria-hidden="true">
                    <svg class="icon"><use href="{{ $tanpaWilayah ? '#i-alert' : '#i-file' }}"/></svg>
                </span>
                <div class="state-content">
                    @if ($tanpaWilayah)
                        <p class="state-title">Wilayah penugasan belum diatur</p>
                        <p class="state-text">Akun Anda belum ditugaskan ke wilayah. Hubungi Superadmin.</p>
                    @elseif ($statusAktif)
                        <p class="state-title">Tidak ada laporan berstatus {{ \App\Models\Laporan::TAMPILAN_STATUS[$statusAktif]['label'] }}.</p>
                        <p class="state-text">Coba pilih status lain atau tampilkan semua laporan wilayah Anda.</p>
                        <div class="state-actions">
                            <a class="btn btn-secondary btn-sm" href="{{ route('panel.wilayah.laporan.index') }}">Lihat semua status</a>
                        </div>
                    @else
                        <p class="state-title">Belum ada laporan kebutuhan di wilayah Anda.</p>
                        <p class="state-text">Laporan kebutuhan pangan yang dibuat untuk wilayah Anda akan tampil di sini.</p>
                        @can('create', \App\Models\Laporan::class)
                            <div class="state-actions">
                                <a class="btn btn-primary btn-sm" href="{{ route('panel.wilayah.laporan.create') }}">Buat laporan pertama</a>
                            </div>
                        @endcan
                    @endif
                </div>
            </div>
        </div>
    </div>
@else
    <div class="table-wrap" tabindex="0" role="region" aria-label="Daftar laporan kebutuhan, geser untuk melihat semua kolom">
        <table class="table">
            <thead>
                <tr>
                    <th scope="col">Kode laporan</th>
                    <th scope="col">Wilayah</th>
                    <th scope="col">Jenis</th>
                    <th scope="col">Urgensi</th>
                    <th scope="col" class="num">Item</th>
                    <th scope="col">Dibuat</th>
                    <th scope="col">Status</th>
                    <th scope="col"><span class="sr-only">Aksi</span></th>
                </tr>
            </thead>
            <tbody>
                @foreach ($laporan as $baris)
                    <tr data-laporan-id="{{ $baris->id }}">
                        <td><strong>{{ $baris->kode_laporan }}</strong> <x-badge-data-contoh :contoh="$baris->is_contoh" /></td>
                        <td>{{ $baris->wilayah?->nama ?? $baris->kode_wilayah }}</td>
                        <td>{{ $baris->labelJenis() }}</td>
                        <td>{{ $baris->labelUrgensi() }}</td>
                        <td class="num">{{ $baris->detail_count }}</td>
                        <td class="text-muted">{{ ($baris->dibuat_pada ?? $baris->created_at)?->translatedFormat('d M Y H:i') ?? '–' }}</td>
                        <td><span class="badge {{ $baris->badgeStatus() }}">{{ $baris->labelStatus() }}</span></td>
                        <td>
                            <div class="cluster">
                                <a class="btn btn-ghost btn-sm" href="{{ route('panel.wilayah.laporan.show', $baris) }}">Lihat</a>
                                @can('update', $baris)
                                    <a class="btn btn-ghost btn-sm" href="{{ route('panel.wilayah.laporan.edit', $baris) }}">Ubah</a>
                                @endcan
                            </div>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
@endif

@include('admin.partials.pagination', ['paginator' => $laporan, 'label' => 'laporan'])
@endsection
