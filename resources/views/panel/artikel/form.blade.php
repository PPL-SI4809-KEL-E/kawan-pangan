@extends('layouts.panel')

@section('title', $artikel->exists ? 'Ubah Artikel' : 'Tambah Artikel')

@section('content')
    <div class="page-header">
        <div>
            <h1>{{ $artikel->exists ? 'Ubah Artikel' : 'Tambah Artikel' }}</h1>
            <p class="muted">Isi judul, kategori, isi artikel, dan status terbit.</p>
        </div>
        <a href="{{ route('panel.instansi.artikel.index') }}" class="btn btn-ghost">Kembali</a>
    </div>

    <div class="card">
        <form method="post" action="{{ $artikel->exists ? route('panel.instansi.artikel.update', $artikel) : route('panel.instansi.artikel.store') }}" class="stack">
            @csrf
            @if ($artikel->exists)
                @method('PUT')
            @endif

            <div class="field @error('judul') has-error @enderror">
                <label for="judul">Judul <span aria-hidden="true">*</span></label>
                <input class="input" id="judul" name="judul" type="text" maxlength="255" required value="{{ old('judul', $artikel->judul) }}">
                @error('judul') <span class="field-error">{{ $message }}</span> @enderror
            </div>

            <div class="field @error('kategori') has-error @enderror">
                <label for="kategori">Kategori</label>
                <input class="input" id="kategori" name="kategori" type="text" maxlength="100" value="{{ old('kategori', $artikel->kategori) }}" placeholder="Opsional, misal: Edukasi, Distribusi">
                @error('kategori') <span class="field-error">{{ $message }}</span> @enderror
            </div>

            <div class="field @error('isi') has-error @enderror">
                <label for="isi">Isi Artikel <span aria-hidden="true">*</span></label>
                <textarea class="input" id="isi" name="isi" rows="10" required>{{ old('isi', $artikel->isi) }}</textarea>
                @error('isi') <span class="field-error">{{ $message }}</span> @enderror
            </div>

            <div class="field">
                <label class="checkbox">
                    <input type="hidden" name="terbit" value="0">
                    <input type="checkbox" name="terbit" value="1" @checked(old('terbit', $artikel->terbit))>
                    <span>Terbitkan artikel (tampil di halaman publik)</span>
                </label>
            </div>

            <div class="actions">
                <button type="submit" class="btn btn-primary">Simpan</button>
                <a href="{{ route('panel.instansi.artikel.index') }}" class="btn btn-ghost">Batal</a>
            </div>
        </form>
    </div>
@endsection
