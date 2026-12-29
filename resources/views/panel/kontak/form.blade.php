@extends($isSuperadmin ? 'layouts.admin' : 'layouts.panel')

@section('title', $kontak->exists ? 'Ubah Kontak' : 'Tambah Kontak')

@section('content')
    <div class="page-header">
        <div>
            <h1>{{ $kontak->exists ? 'Ubah Kontak' : 'Tambah Kontak' }}</h1>
            <p class="muted">Lengkapi informasi kontak layanan pangan.</p>
        </div>
        <a href="{{ route($routePrefix.'index') }}" class="btn btn-ghost">Kembali</a>
    </div>

    <div class="card">
        <form method="post" action="{{ $kontak->exists ? route($routePrefix.'update', $kontak) : route($routePrefix.'store') }}" class="stack">
            @csrf
            @if ($kontak->exists)
                @method('PUT')
            @endif

            <div class="field @error('kode_wilayah') has-error @enderror">
                <label for="kode_wilayah">Wilayah <span aria-hidden="true">*</span></label>
                <select class="input" id="kode_wilayah" name="kode_wilayah" required>
                    <option value="">Pilih wilayah</option>
                    @foreach ($wilayahList as $wilayah)
                        <option value="{{ $wilayah->kode }}" @selected(old('kode_wilayah', $kontak->kode_wilayah) === $wilayah->kode)>
                            {{ $wilayah->nama }} ({{ $wilayah->kode }})
                        </option>
                    @endforeach
                </select>
                @error('kode_wilayah') <span class="field-error">{{ $message }}</span> @enderror
            </div>

            @if ($isSuperadmin)
                <div class="field @error('instansi_id') has-error @enderror">
                    <label for="instansi_id">Instansi</label>
                    <select class="input" id="instansi_id" name="instansi_id">
                        <option value="">Umum / Tanpa instansi</option>
                        @foreach ($instansiList as $instansi)
                            <option value="{{ $instansi->id }}" @selected((string) old('instansi_id', $kontak->instansi_id) === (string) $instansi->id)>
                                {{ $instansi->nama }}
                            </option>
                        @endforeach
                    </select>
                    @error('instansi_id') <span class="field-error">{{ $message }}</span> @enderror
                </div>
            @endif

            <div class="field @error('nama') has-error @enderror">
                <label for="nama">Nama <span aria-hidden="true">*</span></label>
                <input class="input" id="nama" name="nama" type="text" maxlength="60" required value="{{ old('nama', $kontak->nama) }}">
                @error('nama') <span class="field-error">{{ $message }}</span> @enderror
            </div>

            <div class="field @error('jabatan') has-error @enderror">
                <label for="jabatan">Jabatan</label>
                <input class="input" id="jabatan" name="jabatan" type="text" maxlength="50" value="{{ old('jabatan', $kontak->jabatan) }}">
                @error('jabatan') <span class="field-error">{{ $message }}</span> @enderror
            </div>

            <div class="field @error('telepon') has-error @enderror">
                <label for="telepon">Telepon</label>
                <input class="input" id="telepon" name="telepon" type="tel" inputmode="tel" maxlength="14" value="{{ old('telepon', $kontak->telepon) }}">
                @error('telepon') <span class="field-error">{{ $message }}</span> @enderror
            </div>

            <div class="field @error('email') has-error @enderror">
                <label for="email">Email</label>
                <input class="input" id="email" name="email" type="email" maxlength="50" value="{{ old('email', $kontak->email) }}">
                @error('email') <span class="field-error">{{ $message }}</span> @enderror
            </div>

            <div class="actions">
                <button type="submit" class="btn btn-primary">Simpan</button>
                <a href="{{ route($routePrefix.'index') }}" class="btn btn-ghost">Batal</a>
            </div>
        </form>
    </div>
@endsection
