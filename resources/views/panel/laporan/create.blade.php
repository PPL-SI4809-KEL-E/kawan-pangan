{{-- PBI-18 · Layar M-09 Form buat dan ajukan laporan kebutuhan (PSKE-118) --}}
@extends('layouts.panel')

@section('title', 'Buat Laporan Kebutuhan')

@section('content')
<div class="page-header">
    <div>
        <div class="breadcrumb-bar">
            <a href="{{ route('panel.wilayah.laporan.index') }}" class="btn btn-ghost btn-sm btn-back">&larr; Kembali ke daftar laporan</a>
        </div>
        <h1>Buat laporan kebutuhan</h1>
        <p>{{ $wilayah?->nama ?? auth()->user()->kode_wilayah }} · Wilayah diambil otomatis dari penugasan akun Anda.</p>
    </div>
</div>

<form class="stack" method="post" action="{{ route('panel.wilayah.laporan.store') }}" enctype="multipart/form-data">
    @csrf

    <section class="card" aria-labelledby="judul-informasi">
        <h2 class="card-title" id="judul-informasi">Informasi laporan</h2>
        <div class="grid grid-2">
            <div class="field @error('jenis') has-error @enderror">
                <label for="jenis">Jenis laporan <span class="required">*</span></label>
                <select class="select" id="jenis" name="jenis" required>
                    <option value="">Pilih jenis laporan</option>
                    @foreach (\App\Models\Laporan::PILIHAN_JENIS as $kode => $label)
                        <option value="{{ $kode }}" @selected(old('jenis') === $kode)>{{ $label }}</option>
                    @endforeach
                </select>
                @error('jenis')<span class="field-error">{{ $message }}</span>@enderror
            </div>
            <div class="field @error('urgensi') has-error @enderror">
                <label for="urgensi">Urgensi <span class="required">*</span></label>
                <select class="select" id="urgensi" name="urgensi" required>
                    <option value="">Pilih tingkat urgensi</option>
                    @foreach (\App\Models\Laporan::PILIHAN_URGENSI as $kode => $label)
                        <option value="{{ $kode }}" @selected(old('urgensi') === $kode)>{{ $label }}</option>
                    @endforeach
                </select>
                @error('urgensi')<span class="field-error">{{ $message }}</span>@enderror
            </div>
        </div>
        <div class="field @error('deskripsi') has-error @enderror">
            <label for="deskripsi">Deskripsi</label>
            <textarea class="textarea" id="deskripsi" name="deskripsi" maxlength="2000" placeholder="Jelaskan kondisi kebutuhan pangan di wilayah Anda (opsional)">{{ old('deskripsi') }}</textarea>
            @error('deskripsi')<span class="field-error">{{ $message }}</span>@enderror
        </div>
    </section>

    <section class="card" aria-labelledby="judul-item">
        <h2 class="card-title" id="judul-item">Item komoditas</h2>
        <p class="card-lead">Isi minimal satu item komoditas dengan jumlah lebih dari 0. Angka boleh desimal sampai 3 angka, misalnya 12,5.</p>
        @error('detail')<p class="field-error">{{ $message }}</p>@enderror

        <div class="table-wrap" tabindex="0" role="region" aria-label="Item komoditas, geser untuk melihat semua kolom">
            <table class="table">
                <thead>
                    <tr>
                        <th scope="col">Komoditas</th>
                        <th scope="col" class="num">Jumlah dibutuhkan</th>
                        <th scope="col" class="num">Stok dilaporkan</th>
                    </tr>
                </thead>
                <tbody id="daftar-baris-item">
                    @foreach ($barisItem as $i => $baris)
                        <tr>
                            <td>
                                <div class="field @error("detail.$i.komoditas_id") has-error @enderror">
                                    <label class="sr-only" for="detail-{{ $i }}-komoditas">Komoditas baris {{ $i + 1 }}</label>
                                    <select class="select" id="detail-{{ $i }}-komoditas" name="detail[{{ $i }}][komoditas_id]">
                                        <option value="">Pilih komoditas</option>
                                        @foreach ($pilihanKomoditas as $kmd)
                                            <option value="{{ $kmd->id }}" @selected((string) ($baris['komoditas_id'] ?? '') === (string) $kmd->id)>{{ $kmd->nama }} ({{ $kmd->satuan }})</option>
                                        @endforeach
                                    </select>
                                    @error("detail.$i.komoditas_id")<span class="field-error">{{ $message }}</span>@enderror
                                </div>
                            </td>
                            <td>
                                <div class="field @error("detail.$i.jumlah_dibutuhkan") has-error @enderror">
                                    <label class="sr-only" for="detail-{{ $i }}-jumlah">Jumlah dibutuhkan baris {{ $i + 1 }}</label>
                                    <input class="input num" id="detail-{{ $i }}-jumlah" name="detail[{{ $i }}][jumlah_dibutuhkan]" inputmode="decimal" value="{{ $baris['jumlah_dibutuhkan'] ?? '' }}">
                                    @error("detail.$i.jumlah_dibutuhkan")<span class="field-error">{{ $message }}</span>@enderror
                                </div>
                            </td>
                            <td>
                                <div class="field @error("detail.$i.stok_dilaporkan") has-error @enderror">
                                    <label class="sr-only" for="detail-{{ $i }}-stok">Stok dilaporkan baris {{ $i + 1 }}</label>
                                    <input class="input num" id="detail-{{ $i }}-stok" name="detail[{{ $i }}][stok_dilaporkan]" inputmode="decimal" value="{{ $baris['stok_dilaporkan'] ?? '' }}">
                                    @error("detail.$i.stok_dilaporkan")<span class="field-error">{{ $message }}</span>@enderror
                                </div>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </section>

    <section class="card" aria-labelledby="judul-lampiran">
        <h2 class="card-title" id="judul-lampiran">Lampiran (opsional)</h2>
        <p class="card-lead">Unggah dokumen pendukung berformat PDF atau JPG (maksimal {{ \App\Http\Requests\Wilayah\BuatLaporanRequest::MAKS_LAMPIRAN }} berkas, masing-masing 5 MB). Berkas disimpan privat.</p>
        <div class="field @if($errors->has('lampiran') || $errors->has('lampiran.*')) has-error @endif">
            <label for="lampiran">Pilih berkas lampiran</label>
            <input class="input" id="lampiran" name="lampiran[]" type="file" accept=".pdf,.jpg,.jpeg,application/pdf,image/jpeg" multiple>
            @error('lampiran')<span class="field-error">{{ $message }}</span>@enderror
            @error('lampiran.*')<span class="field-error">{{ $message }}</span>@enderror
        </div>
    </section>

    <div class="page-actions">
        <button class="btn btn-secondary" type="submit" name="aksi" value="draf">Simpan sebagai draf</button>
        <button class="btn btn-primary" type="submit" name="aksi" value="ajukan">Simpan &amp; ajukan laporan</button>
        <a class="btn btn-ghost" href="{{ route('panel.wilayah.laporan.index') }}">Batal</a>
    </div>
</form>
@endsection
