@extends('layouts.panel')

@section('title', $artikel->judul)

@section('content')
    <div class="page-header">
        <div>
            <h1>{{ $artikel->judul }}</h1>
            <p class="muted">
                Kategori: {{ $artikel->kategori ?: 'Umum' }} ·
                Penulis: {{ $artikel->penulis?->name ?? '—' }} ·
                @if ($artikel->terbit)
                    Terbit pada {{ $artikel->diterbitkan_pada?->format('d/m/Y H:i') ?? '—' }}
                @else
                    Status: Draf
                @endif
            </p>
        </div>
        <div class="actions">
            <a href="{{ route('panel.instansi.artikel.edit', $artikel) }}" class="btn btn-primary">Ubah</a>
            <a href="{{ route('panel.instansi.artikel.index') }}" class="btn btn-ghost">Kembali</a>
        </div>
    </div>

    <div class="card">
        <div style="white-space: pre-line;">{{ $artikel->isi }}</div>
    </div>
@endsection
