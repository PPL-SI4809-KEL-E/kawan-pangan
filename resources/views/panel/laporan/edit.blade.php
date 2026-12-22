{{-- PBI-19 · Ubah laporan kebutuhan selama masih Draf (PSKE-120) --}}
@extends('layouts.panel')

@section('title', 'Ubah Laporan ' . $laporan->kode_laporan)

@section('content')
<div class="page-header">
    <div>
        <div class="breadcrumb-bar">
            <a href="{{ route('panel.wilayah.laporan.show', $laporan) }}" class="btn btn-ghost btn-sm btn-back">&larr; Kembali ke detail laporan</a>
        </div>
        <h1>Ubah laporan {{ $laporan->kode_laporan }}</h1>
        <p>{{ $laporan->wilayah?->nama ?? $laporan->kode_wilayah }} · Laporan hanya bisa diubah selama masih berstatus Draf.</p>
    </div>
    <div class="page-actions">
        <span class="badge {{ $laporan->badgeStatus() }}">{{ $laporan->labelStatus() }}</span>
    </div>
</div>

<form class="stack" method="post" action="{{ route('panel.wilayah.laporan.update', $laporan) }}">
    @csrf
    @method('PUT')

    <section class="card" aria-labelledby="judul-informasi">
        <h2 class="card-title" id="judul-informasi">Informasi laporan</h2>
        <div class="grid grid-2">
            <div class="field @error('jenis') has-error @enderror">
                <label for="jenis">Jenis laporan <span class="required">*</span></label>
                <select class="select" id="jenis" name="jenis" required>
                    @foreach (\App\Models\Laporan::PILIHAN_JENIS as $kode => $label)
                        <option value="{{ $kode }}" @selected(old('jenis', $laporan->jenis) === $kode)>{{ $label }}</option>
                    @endforeach
                </select>
                @error('jenis')<span class="field-error">{{ $message }}</span>@enderror
            </div>
            <div class="field @error('urgensi') has-error @enderror">
                <label for="urgensi">Urgensi <span class="required">*</span></label>
                <select class="select" id="urgensi" name="urgensi" required>
                    @foreach (\App\Models\Laporan::PILIHAN_URGENSI as $kode => $label)
                        <option value="{{ $kode }}" @selected(old('urgensi', $laporan->urgensi) === $kode)>{{ $label }}</option>
                    @endforeach
                </select>
                @error('urgensi')<span class="field-error">{{ $message }}</span>@enderror
            </div>
        </div>
        <div class="field @error('deskripsi') has-error @enderror">
            <label for="deskripsi">Deskripsi</label>
            <textarea class="textarea" id="deskripsi" name="deskripsi" maxlength="2000">{{ old('deskripsi', $laporan->deskripsi) }}</textarea>
            @error('deskripsi')<span class="field-error">{{ $message }}</span>@enderror
        </div>
    </section>

    <section class="card" aria-labelledby="judul-item">
        <h2 class="card-title" id="judul-item">Item komoditas</h2>
        <p class="card-lead">Kosongkan komoditas dan jumlah pada sebuah baris untuk menghapus item tersebut. Angka boleh desimal sampai 3 angka, misalnya 12,5.</p>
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
                <tbody>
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

    <div class="page-actions">
        <button class="btn btn-primary" type="submit">Simpan perubahan</button>
        <a class="btn btn-secondary" href="{{ route('panel.wilayah.laporan.show', $laporan) }}">Batal</a>
    </div>
</form>
@endsection
