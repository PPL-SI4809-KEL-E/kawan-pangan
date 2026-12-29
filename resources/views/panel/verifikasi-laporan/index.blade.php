{{-- PBI-20 · Layar M-13 Laporan masuk untuk Badan Resmi (PSKE-122) --}}
@extends('layouts.panel')

@section('title', 'Laporan Masuk')

@section('content')
<div class="page-header">
    <div>
        <h1>Laporan masuk</h1>
        <p>Periksa laporan kebutuhan dari Kepala Wilayah. Laporan paling mendesak tampil paling atas.</p>
    </div>
</div>

<nav class="cluster" aria-label="Filter status laporan">
    @foreach ($statusTampil as $kode)
        <a class="btn btn-sm {{ $status === $kode ? 'btn-primary' : 'btn-secondary' }}"
           href="{{ route('panel.instansi.laporan.index', array_filter(['status' => $kode, 'urgensi' => $urgensi, 'cakupan' => $cakupan])) }}"
           @if ($status === $kode) aria-current="page" @endif>
            {{ \App\Models\Laporan::TAMPILAN_STATUS[$kode]['label'] }} <span class="num">({{ $jumlahPerStatus[$kode] ?? 0 }})</span>
        </a>
    @endforeach
</nav>

<form class="cluster" style="align-items: flex-end;" method="get" action="{{ route('panel.instansi.laporan.index') }}">
    <input type="hidden" name="status" value="{{ $status }}">
    <div class="field" style="margin-bottom: 0;">
        <label for="urgensi">Urgensi</label>
        <select class="select" id="urgensi" name="urgensi">
            <option value="">Semua urgensi</option>
            @foreach (\App\Models\Laporan::PILIHAN_URGENSI as $kode => $label)
                <option value="{{ $kode }}" @selected($urgensi === $kode)>{{ $label }}</option>
            @endforeach
        </select>
    </div>
    <div class="field" style="margin-bottom: 0;">
        <label for="cakupan">Wilayah</label>
        <select class="select" id="cakupan" name="cakupan">
            <option value="instansi" @selected($cakupan === 'instansi')>Cakupan gudang instansi</option>
            <option value="semua" @selected($cakupan === 'semua')>Semua wilayah</option>
        </select>
    </div>
    <button class="btn btn-secondary" type="submit">Terapkan</button>
</form>

@if ($laporan->isEmpty())
    <div class="sheet"><div class="sheet-section">
        <div class="state">
            <span class="state-icon" aria-hidden="true"><svg class="icon"><use href="#i-file"/></svg></span>
            <div class="state-content">
                <p class="state-title">Tidak ada laporan {{ strtolower(\App\Models\Laporan::TAMPILAN_STATUS[$status]['label']) }} pada filter ini.</p>
                @if ($cakupan === 'instansi')
                    <p class="state-text">Laporan dari kecamatan di luar cakupan gudang Anda ada di pilihan Semua wilayah.</p>
                    <div class="state-actions">
                        <a class="btn btn-secondary btn-sm" href="{{ route('panel.instansi.laporan.index', ['status' => $status, 'cakupan' => 'semua']) }}">Lihat semua wilayah</a>
                    </div>
                @endif
            </div>
        </div>
    </div></div>
@else
    <div class="table-wrap" tabindex="0" role="region" aria-label="Laporan masuk">
        <table class="table table-kartu">
            <thead>
                <tr>
                    <th scope="col">Kode laporan</th>
                    <th scope="col">Wilayah</th>
                    <th scope="col">Jenis</th>
                    <th scope="col">Urgensi</th>
                    <th scope="col" class="num">Item</th>
                    <th scope="col">Diajukan</th>
                    <th scope="col"><span class="sr-only">Aksi</span></th>
                </tr>
            </thead>
            <tbody>
                @foreach ($laporan as $baris)
                    <tr>
                        <td data-label="Kode laporan"><strong>{{ $baris->kode_laporan }}</strong> <x-badge-data-contoh :contoh="$baris->is_contoh" /></td>
                        <td data-label="Wilayah">{{ $baris->wilayah?->nama ?? $baris->kode_wilayah }}</td>
                        <td data-label="Jenis">{{ $baris->labelJenis() }}</td>
                        <td data-label="Urgensi">{{ $baris->labelUrgensi() }}</td>
                        <td class="num" data-label="Item">{{ $baris->detail_count }}</td>
                        <td class="text-muted" data-label="Diajukan">{{ $baris->diajukan_pada?->translatedFormat('d M Y H:i') ?? '–' }}</td>
                        <td data-label="Aksi"><a class="btn btn-ghost btn-sm" href="{{ route('panel.instansi.laporan.show', $baris) }}">Periksa</a></td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
@endif

@include('admin.partials.pagination', ['paginator' => $laporan, 'label' => 'laporan'])
@endsection
