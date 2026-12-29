{{-- Isian bersama form buat (PSKE-118) dan ubah laporan (PSKE-120). $laporan bernilai null saat membuat laporan baru. --}}
<section class="card" aria-labelledby="judul-informasi">
    <h2 class="card-title" id="judul-informasi">Informasi laporan</h2>
    <div class="grid grid-2">
        <div class="field @error('jenis') has-error @enderror">
            <label for="jenis">Jenis laporan <span class="required">*</span></label>
            <select class="select" id="jenis" name="jenis" required>
                @foreach (\App\Models\Laporan::PILIHAN_JENIS as $kode => $label)
                    <option value="{{ $kode }}" @selected(old('jenis', $laporan?->jenis) === $kode)>{{ $label }}</option>
                @endforeach
            </select>
            @error('jenis')<span class="field-error">{{ $message }}</span>@enderror
        </div>
        <div class="field @error('urgensi') has-error @enderror">
            <label for="urgensi">Urgensi <span class="required">*</span></label>
            <select class="select" id="urgensi" name="urgensi" required>
                @foreach (\App\Models\Laporan::PILIHAN_URGENSI as $kode => $label)
                    <option value="{{ $kode }}" @selected(old('urgensi', $laporan?->urgensi) === $kode)>{{ $label }}</option>
                @endforeach
            </select>
            @error('urgensi')<span class="field-error">{{ $message }}</span>@enderror
        </div>
    </div>
    <div class="field @error('deskripsi') has-error @enderror">
        <label for="deskripsi">Deskripsi</label>
        <textarea class="textarea" id="deskripsi" name="deskripsi" maxlength="2000">{{ old('deskripsi', $laporan?->deskripsi) }}</textarea>
        @error('deskripsi')<span class="field-error">{{ $message }}</span>@enderror
    </div>
</section>

<section class="card" aria-labelledby="judul-item">
    <h2 class="card-title" id="judul-item">Item komoditas</h2>
    <p class="card-lead">{{ $laporan ? 'Kosongkan komoditas dan jumlah pada sebuah baris untuk menghapus item tersebut.' : 'Isi minimal satu komoditas. Baris yang tidak dipakai boleh dikosongkan.' }} Angka boleh desimal sampai 3 angka, misalnya 12,5. Seribu boleh ditulis 1000 atau 1.000.</p>
    @error('detail')<p class="field-error">{{ $message }}</p>@enderror

    <div class="table-wrap" tabindex="0" role="region" aria-label="Item komoditas">
        <table class="table table-kartu">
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
                        <td data-label="Komoditas">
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
                        <td data-label="Jumlah dibutuhkan">
                            <div class="field @error("detail.$i.jumlah_dibutuhkan") has-error @enderror">
                                <label class="sr-only" for="detail-{{ $i }}-jumlah">Jumlah dibutuhkan baris {{ $i + 1 }}</label>
                                <input class="input num" id="detail-{{ $i }}-jumlah" name="detail[{{ $i }}][jumlah_dibutuhkan]" inputmode="decimal" value="{{ $baris['jumlah_dibutuhkan'] ?? '' }}">
                                @error("detail.$i.jumlah_dibutuhkan")<span class="field-error">{{ $message }}</span>@enderror
                            </div>
                        </td>
                        <td data-label="Stok dilaporkan">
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
