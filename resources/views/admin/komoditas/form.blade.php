@extends('layouts.admin')
@section('title', $komoditas->exists ? 'Ubah Komoditas' : 'Tambah Komoditas')
@section('content')
<div class="page-header"><h1>{{ $komoditas->exists ? 'Ubah komoditas' : 'Tambah komoditas' }}</h1><a class="btn btn-secondary" href="{{ route('admin.komoditas.index') }}">Kembali ke daftar</a></div>
<section class="card wilayah-edit">
    <form method="post" action="{{ $komoditas->exists ? route('admin.komoditas.update', $komoditas) : route('admin.komoditas.store') }}">
        @csrf
        @if ($komoditas->exists) @method('PATCH') @endif
        <div class="field @error('nama') has-error @enderror">
            <label for="nama">Nama komoditas <span class="required">*</span></label>
            <input class="input" id="nama" name="nama" maxlength="150" required value="{{ old('nama', $komoditas->nama) }}" aria-describedby="nama-help" @error('nama') aria-invalid="true" @enderror>
            <span class="field-help" id="nama-help">Nama harus unik. Perbedaan huruf besar dan spasi tidak membedakan komoditas.</span>
        </div>
        <div class="field @error('satuan') has-error @enderror">
            <label for="satuan">Satuan <span class="required">*</span></label>
            <input class="input" id="satuan" name="satuan" maxlength="30" required placeholder="Contoh: kg, ton, liter" value="{{ old('satuan', $komoditas->satuan) }}" @error('satuan') aria-invalid="true" @enderror>
        </div>
        <div class="field @error('kebutuhan_per_kapita_harian') has-error @enderror">
            <label for="kebutuhan_per_kapita_harian">Kebutuhan per kapita per hari</label>
            <input class="input" id="kebutuhan_per_kapita_harian" name="kebutuhan_per_kapita_harian" inputmode="decimal" placeholder="Contoh: 0,205" value="{{ old('kebutuhan_per_kapita_harian', $komoditas->kebutuhan_per_kapita_harian !== null ? rtrim(rtrim(number_format((float) $komoditas->kebutuhan_per_kapita_harian, 3, ',', ''), '0'), ',') : '') }}" aria-describedby="kebutuhan-help" @error('kebutuhan_per_kapita_harian') aria-invalid="true" @enderror>
            <span class="field-help" id="kebutuhan-help">Dalam satuan komoditas per orang per hari, maksimal 3 desimal. Dipakai peta untuk menghitung kebutuhan teoretis wilayah (penduduk × nilai ini). Kosongkan jika belum ada standar.</span>
            @error('kebutuhan_per_kapita_harian')<span class="field-error">{{ $message }}</span>@enderror
        </div>
        <button class="btn btn-primary" type="submit">Simpan komoditas</button>
    </form>
</section>
@endsection
