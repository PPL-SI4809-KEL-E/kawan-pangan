{{-- PBI-20 · Layar M-13 Periksa laporan: verifikasi, tolak, dan tutup (PSKE-123, PSKE-124) --}}
@extends('layouts.panel')

@section('title', 'Periksa Laporan ' . $laporan->kode_laporan)

@section('content')
<div class="page-header">
    <div>
        <div class="breadcrumb-bar">
            <a href="{{ route('panel.instansi.laporan.index') }}" class="btn btn-ghost btn-sm btn-back">&larr; Kembali ke laporan masuk</a>
        </div>
        <h1>Laporan {{ $laporan->kode_laporan }} <x-badge-data-contoh :contoh="$laporan->is_contoh" /></h1>
        <p>{{ $laporan->wilayah?->nama ?? $laporan->kode_wilayah }}</p>
    </div>
    <div class="page-actions">
        <span class="badge {{ $laporan->badgeStatus() }}">{{ $laporan->labelStatus() }}</span>
        @if ($bolehBuatRencanaPengiriman ?? false)
            <a class="btn btn-primary" href="{{ route('panel.instansi.pengiriman.create', ['laporan' => $laporan->id]) }}">Buat rencana pengiriman</a>
        @endif
    </div>
</div>

@include('panel.laporan.rincian', ['ruteLampiran' => 'panel.instansi.laporan.lampiran'])

@can('verifikasi', $laporan)
    @if ($laporan->status === \App\Models\Laporan::STATUS_DIAJUKAN)
        <section class="card" aria-labelledby="judul-keputusan">
            <h2 class="card-title" id="judul-keputusan">Keputusan</h2>
            <p class="card-lead">Setelah diverifikasi, laporan bisa dibuatkan rencana pengiriman. Pelapor mendapat notifikasi untuk keputusan apa pun.</p>
            <form method="post" action="{{ route('panel.instansi.laporan.verifikasi', $laporan) }}" data-confirm="Verifikasi laporan {{ $laporan->kode_laporan }}?" data-confirm-pesan="Laporan bisa dibuatkan rencana pengiriman, dan pelapor mendapat notifikasi." data-confirm-tombol="Ya, verifikasi">
                @csrf
                <button class="btn btn-primary" type="submit">Verifikasi laporan</button>
            </form>
            <form class="stack" method="post" action="{{ route('panel.instansi.laporan.tolak', $laporan) }}" data-confirm="Tolak laporan {{ $laporan->kode_laporan }}?" data-confirm-pesan="Penolakan tidak bisa diubah lagi. Pelapor mendapat notifikasi beserta alasannya." data-confirm-tombol="Ya, tolak" data-confirm-bahaya style="margin-top: var(--space-5);">
                @csrf
                <div class="field @error('alasan_penolakan') has-error @enderror">
                    <label for="alasan_penolakan">Alasan penolakan <span class="required">*</span></label>
                    <textarea class="textarea" id="alasan_penolakan" name="alasan_penolakan" maxlength="255" required>{{ old('alasan_penolakan') }}</textarea>
                    @error('alasan_penolakan')<span class="field-error">{{ $message }}</span>@enderror
                </div>
                <div><button class="btn btn-danger" type="submit">Tolak laporan</button></div>
            </form>
        </section>
    @elseif (in_array($laporan->status, \App\Models\Laporan::STATUS_BISA_DITUTUP, true))
        <section class="card" aria-labelledby="judul-tutup">
            <h2 class="card-title" id="judul-tutup">Tutup laporan</h2>
            <p class="card-lead">Dipakai bila kebutuhan tidak dilanjutkan, misalnya sudah dibantu pihak lain. Laporan yang ditutup tidak bisa dibuka lagi.</p>
            <form class="stack" method="post" action="{{ route('panel.instansi.laporan.tutup', $laporan) }}" data-confirm="Tutup laporan {{ $laporan->kode_laporan }}?" data-confirm-pesan="Laporan yang ditutup tidak bisa dibuka lagi." data-confirm-tombol="Ya, tutup laporan" data-confirm-bahaya>
                @csrf
                <div class="field @error('alasan_penutupan') has-error @enderror">
                    <label for="alasan_penutupan">Alasan penutupan <span class="required">*</span></label>
                    <textarea class="textarea" id="alasan_penutupan" name="alasan_penutupan" maxlength="255" required>{{ old('alasan_penutupan') }}</textarea>
                    @error('alasan_penutupan')<span class="field-error">{{ $message }}</span>@enderror
                </div>
                <div><button class="btn btn-secondary" type="submit">Tutup laporan</button></div>
            </form>
        </section>
    @endif
@endcan
@endsection
