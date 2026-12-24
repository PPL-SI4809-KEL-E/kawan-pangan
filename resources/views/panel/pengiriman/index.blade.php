{{-- PBI-24 / PSKE-113 · Daftar pengiriman bantuan pangan (mobile-first 360px+) --}}
@extends('layouts.panel')

@section('title', 'Pengiriman Bantuan')

@push('head')
<style>
  .kirim-filter { display: flex; gap: var(--space-2); overflow-x: auto; padding-bottom: var(--space-1); -webkit-overflow-scrolling: touch; }
  .kirim-filter .btn { flex: none; }
  .kirim-grid { display: grid; gap: var(--space-3); }
  .kirim-card { display: grid; gap: var(--space-3); padding: var(--space-4); border: 1px solid var(--color-border); border-radius: var(--radius-lg); background: var(--color-surface); text-decoration: none; color: inherit; }
  .kirim-card:hover { border-color: var(--color-primary); box-shadow: var(--shadow-sm); }
  .kirim-card-top { display: flex; align-items: flex-start; justify-content: space-between; gap: var(--space-3); }
  .kirim-resi { font-family: var(--font-mono); font-size: var(--font-size-sm); font-weight: var(--font-weight-semibold); color: var(--color-text); }
  .kirim-meta { display: flex; flex-wrap: wrap; gap: var(--space-2) var(--space-4); font-size: var(--font-size-xs); color: var(--color-text-muted); }
  /* Di HP filter dilipat ke baris berikutnya supaya semua status terlihat (temuan UAT T-08). */
  @media (max-width: 767px) {
    .kirim-filter { flex-wrap: wrap; overflow-x: visible; }
    .kirim-filter .btn { min-height: 44px; }
  }
  @media (min-width: 768px) {
    .kirim-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); }
  }
</style>
@endpush

@section('content')
<div class="page-header">
    <div>
        <a class="btn btn-ghost btn-sm btn-back" href="{{ route('panel.instansi') }}">
            <svg class="icon icon-sm" aria-hidden="true"><use href="#i-arrow-left"/></svg>Dashboard instansi
        </a>
        <h1>Pengiriman bantuan</h1>
        <p>Berangkatkan pengiriman yang sudah disetujui dan perbarui checkpoint perjalanan dari lapangan.</p>
    </div>
    @if ($bolehBuatRencana ?? false)
        {{-- PBI-21 / PSKE-110 · Rencana pengiriman dari laporan terverifikasi --}}
        <div class="page-actions">
            <a class="btn btn-primary" href="{{ route('panel.instansi.pengiriman.create') }}">
                <svg class="icon icon-sm" aria-hidden="true"><use href="#i-truck"/></svg>Buat rencana pengiriman
            </a>
        </div>
    @endif
</div>

<nav class="kirim-filter" aria-label="Filter status pengiriman">
    @php
        $tabs = [
            'SEMUA' => ['label' => 'Semua', 'jumlah' => $ringkasan['semua']],
            'DIRENCANAKAN' => ['label' => 'Direncanakan', 'jumlah' => $ringkasan['direncanakan'] ?? 0],
            'DISETUJUI' => ['label' => 'Siap berangkat', 'jumlah' => $ringkasan['siap_berangkat']],
            'DIKIRIM' => ['label' => 'Dalam perjalanan', 'jumlah' => $ringkasan['dalam_perjalanan']],
            'TIBA' => ['label' => 'Tiba di tujuan', 'jumlah' => $ringkasan['tiba']],
            'DIBATALKAN' => ['label' => 'Dibatalkan', 'jumlah' => $ringkasan['dibatalkan'] ?? 0],
        ];
    @endphp
    @foreach ($tabs as $kode => $tab)
        <a
            href="{{ route('panel.instansi.pengiriman.index', $kode === 'SEMUA' ? [] : ['status' => $kode]) }}"
            class="btn btn-sm {{ $statusFilter === $kode ? 'btn-primary' : 'btn-secondary' }}"
            @if ($statusFilter === $kode) aria-current="page" @endif
        >
            {{ $tab['label'] }}
            <span class="num">({{ $tab['jumlah'] }})</span>
        </a>
    @endforeach
</nav>

@if ($daftarPengiriman->isEmpty())
    <div class="sheet"><div class="sheet-section">
        <div class="state">
            <span class="state-icon" aria-hidden="true"><svg class="icon"><use href="#i-truck"/></svg></span>
            <div class="state-content">
                <p class="state-title">Belum ada pengiriman pada filter ini</p>
                <p class="state-text">Pengiriman yang sudah disetujui untuk instansi atau tugas Anda akan tampil di sini.</p>
                @if ($statusFilter !== 'SEMUA')
                    <div class="state-actions">
                        <a class="btn btn-secondary btn-sm" href="{{ route('panel.instansi.pengiriman.index') }}">Lihat semua status</a>
                    </div>
                @endif
            </div>
        </div>
    </div></div>
@else
    <div class="kirim-grid">
        @foreach ($daftarPengiriman as $item)
            @php($info = $item->infoStatus())
            <a class="kirim-card" href="{{ route('panel.instansi.pengiriman.show', $item) }}">
                <div class="kirim-card-top">
                    <div>
                        <span class="kirim-resi">{{ $item->no_resi }}</span>
                        <p class="item-card-sub">
                            {{ $item->gudangAsal?->nama ?? 'Gudang asal' }} → {{ $item->wilayahTujuan?->nama ?? $item->kode_wilayah_tujuan }}
                        </p>
                    </div>
                    <span class="badge {{ $info['kelas'] }}">{{ $info['label'] }}</span>
                </div>

                <div class="kirim-meta">
                    <span>Petugas: <strong>{{ $item->petugas?->name ?? '-' }}</strong></span>
                    <span>Item: <strong class="num">{{ $item->detail->count() }}</strong> komoditas</span>
                    @if ($item->jadwal_berangkat)
                        <span>Jadwal: <strong class="num">{{ $item->jadwal_berangkat->translatedFormat('d M Y H:i') }}</strong></span>
                    @endif
                </div>
            </a>
        @endforeach
    </div>

    @if ($daftarPengiriman->hasPages())
        @include('admin.partials.pagination', ['paginator' => $daftarPengiriman, 'label' => 'pengiriman'])
    @endif
@endif
@endsection
