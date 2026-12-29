{{-- PBI-18 · Layar M-09 Buat dan ajukan laporan kebutuhan (PSKE-118) --}}
@extends('layouts.panel')

@section('title', 'Buat Laporan Kebutuhan')

@section('content')
<div class="page-header">
    <div>
        <div class="breadcrumb-bar">
            <a href="{{ route('panel.wilayah.laporan.index') }}" class="btn btn-ghost btn-sm btn-back">&larr; Kembali ke daftar laporan</a>
        </div>
        <h1>Buat laporan kebutuhan</h1>
        <p>Untuk wilayah <strong>{{ $wilayah?->nama ?? auth()->user()->kode_wilayah }}</strong>. Simpan sebagai draf dulu bila datanya belum lengkap.</p>
    </div>
</div>

<form class="stack" method="post" action="{{ route('panel.wilayah.laporan.store') }}" enctype="multipart/form-data">
    @csrf

    @include('panel.laporan.form', ['laporan' => null])

    <section class="card" aria-labelledby="judul-lampiran">
        <h2 class="card-title" id="judul-lampiran">Lampiran (opsional)</h2>
        <div class="field @if ($errors->has('lampiran') || $errors->has('lampiran.*')) has-error @endif">
            <label for="lampiran">Foto atau dokumen pendukung</label>
            <input class="input" type="file" id="lampiran" name="lampiran[]" multiple accept="application/pdf,image/jpeg,image/png">
            <span class="field-help">Maksimal 3 berkas PDF, JPG, atau PNG, masing-masing {{ \App\Support\BatasUnggahan::LABEL }}.</span>
            @if ($errors->any())
                <span class="field-error">Bila tadi sudah memilih berkas, pilih lagi sebelum mengirim.</span>
            @endif
            @foreach (array_merge($errors->get('lampiran'), ...array_values($errors->get('lampiran.*'))) as $pesan)
                <span class="field-error">{{ $pesan }}</span>
            @endforeach
        </div>
    </section>

    <div class="page-actions">
        <button class="btn btn-primary" type="submit" name="aksi" value="ajukan" data-confirm="Ajukan laporan ini?" data-confirm-pesan="Setelah diajukan, laporan tidak bisa diubah atau dihapus lagi." data-confirm-tombol="Ya, ajukan">Ajukan laporan</button>
        <button class="btn btn-secondary" type="submit" name="aksi" value="draf">Simpan sebagai draf</button>
        <a class="btn btn-ghost" href="{{ route('panel.wilayah.laporan.index') }}">Batal</a>
    </div>
    <p class="text-muted">Laporan yang sudah diajukan tidak bisa diubah atau dihapus lagi.</p>
</form>
@endsection
