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
        {{-- Teks penulis di-escape dulu, baru penanda ## dan - diubah menjadi subjudul dan poin. --}}
        <div class="artikel-isi">{!! \Illuminate\Support\Str::markdown(e($artikel->isi), ['allow_unsafe_links' => false, 'renderer' => ['soft_break' => "<br>\n"]]) !!}</div>
    </div>
@endsection
