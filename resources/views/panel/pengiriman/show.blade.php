{{-- PBI-24 / PSKE-113 · Detail, keberangkatan, dan update checkpoint pengiriman (mobile-first 360px+) --}}
@extends('layouts.panel')

@section('title', 'Pengiriman '.$pengiriman->no_resi)

@push('head')
<style>
  .kirim-detail-grid { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-4); }
  .kirim-meta-list { display: grid; grid-template-columns: repeat(auto-fit, minmax(150px, 1fr)); gap: var(--space-3); margin: 0; }
  .kirim-meta-list dt { font-size: var(--font-size-xs); color: var(--color-text-muted); }
  .kirim-meta-list dd { margin: 2px 0 0; font-size: var(--font-size-sm); font-weight: var(--font-weight-medium); overflow-wrap: anywhere; }
  .kirim-jenis-grid { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-2); }
  .kirim-jenis-opsi { display: flex; align-items: flex-start; gap: var(--space-3); padding: var(--space-3); border: 1px solid var(--color-border-strong); border-radius: var(--radius-md); background: var(--color-surface); cursor: pointer; }
  .kirim-jenis-opsi:has(input:checked) { border-color: var(--color-primary); background: var(--color-primary-soft); }
  .kirim-jenis-opsi input { margin-top: 3px; accent-color: var(--color-primary); }
  .kirim-jenis-opsi strong { display: block; font-size: var(--font-size-sm); }
  .kirim-jenis-opsi small { display: block; font-size: var(--font-size-xs); color: var(--color-text-muted); }
  .kirim-gps-bar { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: var(--space-2); margin-bottom: var(--space-2); }
  .kirim-foto-preview { display: inline-flex; align-items: center; gap: var(--space-2); margin-top: var(--space-2); font-size: var(--font-size-xs); color: var(--color-primary); font-weight: var(--font-weight-medium); }
  .kirim-action-desktop { margin-top: var(--space-4); }
  @media (min-width: 768px) {
    .kirim-jenis-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); }
    .kirim-action-bar { position: static; padding: 0; border-top: 0; background: transparent; backdrop-filter: none; margin-top: var(--space-4); }
    .kirim-action-bar .btn-block { width: auto; min-width: 220px; }
  }
</style>
@endpush

@section('content')
@php($info = $pengiriman->infoStatus())
@php($prefixRute = $prefixRute ?? 'panel.instansi.pengiriman')

<div class="page-header">
    <div>
        <a class="btn btn-ghost btn-sm btn-back" href="{{ route($prefixRute.'.index') }}">
            <svg class="icon icon-sm" aria-hidden="true"><use href="#i-arrow-left"/></svg>Daftar pengiriman
        </a>
        <h1>Pengiriman <span class="mono">{{ $pengiriman->no_resi }}</span></h1>
        <p>Pantau rute, berangkatkan armada, dan catat posisi checkpoint dari ponsel.</p>
    </div>
    <div class="page-actions">
        <span class="badge {{ $info['kelas'] }}">{{ $info['label'] }}</span>
        {{-- PSKE-143 · Tautan halaman lacak publik untuk dibagikan ke warga penerima. --}}
        <a class="btn btn-ghost btn-sm" href="{{ route('lacak.index', ['resi' => $pengiriman->no_resi]) }}" target="_blank" rel="noopener">
            <svg class="icon icon-sm" aria-hidden="true"><use href="#i-search"/></svg>Halaman lacak publik
        </a>
    </div>
</div>

<div class="kirim-detail-grid">
    {{-- Ringkasan Rute & Informasi --}}
    <section class="sheet" aria-labelledby="judul-rute">
        <div class="sheet-section">
            <div class="sheet-head">
                <h2 id="judul-rute">Rute dan petugas</h2>
                @if ($pengiriman->is_contoh)
                    <span class="badge badge-netral">Data contoh</span>
                @endif
            </div>
            <ol class="route">
                <li>
                    <span class="route-label">Gudang asal</span>
                    <span class="route-place">{{ $pengiriman->gudangAsal?->nama ?? '-' }}</span>
                </li>
                <li>
                    <span class="route-label">Wilayah tujuan</span>
                    <span class="route-place">{{ $pengiriman->wilayahTujuan?->nama ?? $pengiriman->kode_wilayah_tujuan }} <span class="mono text-xs text-muted">({{ $pengiriman->kode_wilayah_tujuan }})</span></span>
                </li>
            </ol>
        </div>
        <div class="sheet-section">
            <dl class="kirim-meta-list">
                <div>
                    <dt>Laporan kebutuhan</dt>
                    <dd>{{ $pengiriman->laporan?->kode_laporan ?? '-' }}</dd>
                </div>
                <div>
                    <dt>Jadwal berangkat</dt>
                    <dd class="num">{{ $pengiriman->jadwal_berangkat ? $pengiriman->jadwal_berangkat->translatedFormat('d M Y, H:i') : '-' }}</dd>
                </div>
                <div>
                    <dt>Petugas lapangan</dt>
                    <dd>{{ $pengiriman->petugas?->name ?? '-' }}</dd>
                </div>
                <div>
                    <dt>Disetujui oleh</dt>
                    <dd>{{ $pengiriman->penyetuju?->name ?? '-' }}</dd>
                </div>
                <div>
                    <dt>Disetujui pada</dt>
                    <dd class="num">{{ $pengiriman->disetujui_pada ? $pengiriman->disetujui_pada->translatedFormat('d M Y, H:i') : '-' }}</dd>
                </div>
                <div>
                    <dt>Berangkat pada</dt>
                    <dd class="num">{{ $pengiriman->berangkat_pada ? $pengiriman->berangkat_pada->translatedFormat('d M Y, H:i') : 'Belum berangkat' }}</dd>
                </div>
                <div>
                    <dt>Estimasi tiba</dt>
                    <dd class="num">{{ $pengiriman->estimasi_tiba ? $pengiriman->estimasi_tiba->translatedFormat('d M Y, H:i') : '-' }}</dd>
                </div>
            </dl>
        </div>
    </section>

    {{-- Informasi Pembatalan --}}
    @if ($pengiriman->status === \App\Models\Pengiriman::STATUS_DIBATALKAN)
        <section class="sheet" aria-labelledby="judul-pembatalan">
            <div class="sheet-section">
                <div class="sheet-head">
                    <h2 id="judul-pembatalan">Pengiriman dibatalkan</h2>
                    <span class="badge badge-kritis">Dibatalkan</span>
                </div>
                <dl class="kirim-meta-list">
                    <div>
                        <dt>Alasan pembatalan</dt>
                        <dd>{{ $pengiriman->alasan_batal ?: '-' }}</dd>
                    </div>
                </dl>
                <p class="text-xs text-muted" style="margin: var(--space-3) 0 0;">
                    Seluruh cadangan stok yang sebelumnya aktif untuk pengiriman ini telah dilepas menjadi Batal.
                </p>
            </div>
        </section>
    @endif

    {{-- Daftar Komoditas Dikirim --}}
    <section class="sheet" aria-labelledby="judul-muatan">
        <div class="sheet-section">
            <div class="sheet-head">
                <h2 id="judul-muatan">Muatan pengiriman</h2>
                <span class="text-xs text-muted num">{{ $pengiriman->detail->count() }} komoditas</span>
            </div>
            @if ($pengiriman->detail->isEmpty())
                <p class="text-sm text-muted">Belum ada item komoditas tercatat.</p>
            @else
                <div class="table-wrap">
                    <table class="table table-kartu">
                        <thead>
                            <tr>
                                <th scope="col">Komoditas</th>
                                <th scope="col" class="actions">Jumlah dikirim</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($pengiriman->detail as $item)
                                <tr>
                                    <td data-label="Komoditas"><strong>{{ $item->komoditas?->nama ?? 'Komoditas #'.$item->komoditas_id }}</strong></td>
                                    <td class="actions num" data-label="Jumlah dikirim">
                                        {{ rtrim(rtrim(number_format((float) $item->jumlah_dikirim, 3, ',', '.'), '0'), ',') }}
                                        {{ $item->komoditas?->satuan ?? '' }}
                                        @if ($terima = $penerimaan[$item->komoditas_id] ?? null)
                                            <br><small>Diterima {{ \App\Support\AngkaIndonesia::tampil($terima->jumlah_diterima) }} {{ $item->komoditas?->satuan }}@if ($terima->alasan_selisih) · {{ $terima->alasan_selisih }}@endif</small>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
    </section>

    {{-- Ringkasan Cadangan Stok --}}
    @if ($pengiriman->cadangan->isNotEmpty())
        <section class="sheet" aria-labelledby="judul-cadangan">
            <div class="sheet-section">
                <div class="sheet-head">
                    <h2 id="judul-cadangan">Cadangan stok</h2>
                    <span class="text-xs text-muted num">{{ $pengiriman->cadangan->count() }} baris</span>
                </div>
                <div class="table-wrap">
                    <table class="table table-kartu">
                        <thead>
                            <tr>
                                <th scope="col">Komoditas</th>
                                <th scope="col" class="actions">Jumlah dicadangkan</th>
                                <th scope="col">Status</th>
                                <th scope="col">Dicatat pada</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($pengiriman->cadangan as $cadangan)
                                @php($kelasCadangan = match ($cadangan->status) {
                                    \App\Models\Cadangan::STATUS_AKTIF => 'badge-info',
                                    \App\Models\Cadangan::STATUS_SELESAI => 'badge-aman',
                                    default => 'badge-netral',
                                })
                                @php($labelCadangan = match ($cadangan->status) {
                                    \App\Models\Cadangan::STATUS_AKTIF => 'Aktif',
                                    \App\Models\Cadangan::STATUS_SELESAI => 'Selesai',
                                    \App\Models\Cadangan::STATUS_BATAL => 'Batal',
                                    default => $cadangan->status,
                                })
                                <tr>
                                    <td data-label="Komoditas"><strong>{{ $cadangan->stok?->komoditas?->nama ?? 'Stok #'.$cadangan->stok_id }}</strong></td>
                                    <td class="actions num" data-label="Jumlah dicadangkan">
                                        {{ rtrim(rtrim(number_format((float) $cadangan->jumlah, 3, ',', '.'), '0'), ',') }}
                                        {{ $cadangan->stok?->komoditas?->satuan ?? '' }}
                                    </td>
                                    <td data-label="Status"><span class="badge {{ $kelasCadangan }}">{{ $labelCadangan }}</span></td>
                                    <td class="num" data-label="Dicatat pada">{{ $cadangan->dibuat_pada ? $cadangan->dibuat_pada->translatedFormat('d M Y, H:i') : '-' }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        </section>
    @endif

    {{-- Aksi 0: Setujui Pengiriman (DIRENCANAKAN -> DISETUJUI + Cadangan AKTIF) --}}
    @if (! empty($bolehSetujui))
        <form class="sheet" method="POST" action="{{ route($prefixRute.'.setujui', $pengiriman) }}" data-confirm="Setujui pengiriman {{ $pengiriman->no_resi }}?" data-confirm-pesan="Stok gudang asal langsung dicadangkan sesuai jumlah muatan." data-confirm-tombol="Ya, setujui">
            @csrf
            <div class="sheet-section">
                <div class="sheet-head">
                    <h2>Persetujuan pengiriman</h2>
                    <span class="badge badge-netral">Direncanakan</span>
                </div>
                <p class="text-sm text-muted">
                    Saat disetujui, status pengiriman berubah menjadi <strong>Siap berangkat</strong> dan stok gudang asal dicadangkan aktif sesuai jumlah muatan dalam satu transaksi atomik.
                </p>
            </div>

            <div class="action-bar kirim-action-bar">
                <button type="submit" class="btn btn-primary btn-block">
                    <svg class="icon icon-sm" aria-hidden="true"><use href="#i-check"/></svg>
                    Setujui pengiriman
                </button>
            </div>
        </form>
    @endif

    {{-- Aksi 1: Berangkatkan Pengiriman (DISETUJUI -> DIKIRIM) --}}
    @if ($bolehBerangkatkan)
        <form class="sheet" method="POST" action="{{ route('panel.instansi.pengiriman.berangkat', $pengiriman) }}" data-confirm="Berangkatkan pengiriman {{ $pengiriman->no_resi }}?" data-confirm-pesan="Stok gudang asal langsung berkurang, dan pengiriman tidak bisa dibatalkan lagi." data-confirm-tombol="Ya, berangkatkan">
            @csrf
            <div class="sheet-section">
                <div class="sheet-head">
                    <h2>Berangkatkan pengiriman</h2>
                    <span class="badge badge-info">Siap berangkat</span>
                </div>
                <p class="text-sm text-muted">Saat diberangkatkan, stok gudang asal dikurangi sesuai jumlah muatan, cadangan diselesaikan, dan checkpoint awal dicatat.</p>

                <div class="grid grid-2" style="margin-top: var(--space-4);">
                    <div class="field @error('lokasi') has-error @enderror">
                        <label for="lokasi-berangkat">Titik keberangkatan (opsional)</label>
                        <input class="input" id="lokasi-berangkat" name="lokasi" maxlength="255" value="{{ old('lokasi') }}" placeholder="Misalnya Pintu Muat Gudang {{ $pengiriman->gudangAsal?->nama }}">
                        @error('lokasi')<span class="field-error">{{ $message }}</span>@enderror
                    </div>
                    <div class="field @error('catatan') has-error @enderror">
                        <label for="catatan-berangkat">Catatan keberangkatan (opsional)</label>
                        <input class="input" id="catatan-berangkat" name="catatan" maxlength="500" value="{{ old('catatan') }}" placeholder="Misalnya nomor polisi kendaraan atau kondisi segel">
                        @error('catatan')<span class="field-error">{{ $message }}</span>@enderror
                    </div>
                </div>
            </div>

            <div class="action-bar kirim-action-bar">
                <button type="submit" class="btn btn-primary btn-block">
                    <svg class="icon icon-sm" aria-hidden="true"><use href="#i-truck"/></svg>
                    Berangkatkan pengiriman
                </button>
            </div>
        </form>
    @endif

    {{-- Aksi Pembatalan Pengiriman (DIRENCANAKAN / DISETUJUI -> DIBATALKAN + Lepas Cadangan) --}}
    @if (! empty($bolehBatalkan))
        <form class="sheet" method="POST" action="{{ route($prefixRute.'.batalkan', $pengiriman) }}" data-confirm="Batalkan pengiriman {{ $pengiriman->no_resi }}?" data-confirm-pesan="Pengiriman yang dibatalkan tidak bisa dijalankan lagi. Cadangan stoknya, jika ada, kembali tersedia." data-confirm-tombol="Ya, batalkan pengiriman" data-confirm-bahaya>
            @csrf
            <div class="sheet-section">
                <div class="sheet-head">
                    <h2>Batalkan pengiriman</h2>
                    <span class="badge badge-kritis">Pembatalan</span>
                </div>
                <p class="text-sm text-muted">
                    @if ($pengiriman->status === \App\Models\Pengiriman::STATUS_DISETUJUI)
                        Membatalkan pengiriman akan mengubah status menjadi <strong>Dibatalkan</strong> dan otomatis melepas seluruh cadangan stok aktif menjadi <strong>Batal</strong> sehingga stok kembali tersedia.
                    @else
                        Membatalkan rencana pengiriman akan mengubah status menjadi <strong>Dibatalkan</strong>.
                    @endif
                </p>

                <div class="field @error('alasan_batal') has-error @enderror" style="margin-top: var(--space-4); margin-bottom: 0;">
                    <label for="alasan-batal">Alasan pembatalan <span class="required">*</span></label>
                    <textarea
                        class="textarea"
                        id="alasan-batal"
                        name="alasan_batal"
                        rows="2"
                        maxlength="255"
                        required
                        placeholder="Tuliskan alasan pembatalan pengiriman, misalnya armada dialihkan atau kebutuhan sudah terpenuhi"
                    >{{ old('alasan_batal') }}</textarea>
                    <span class="field-help">Wajib diisi, maksimal 255 karakter.</span>
                    @error('alasan_batal')<span class="field-error">{{ $message }}</span>@enderror
                </div>
            </div>

            <div class="action-bar kirim-action-bar">
                <button type="submit" class="btn btn-danger btn-block">
                    Batalkan pengiriman
                </button>
            </div>
        </form>
    @endif

    {{-- Aksi 2: Update Checkpoint (DIKIRIM -> PERJALANAN / TIBA) --}}
    @if ($bolehUpdateCheckpoint)
        <form class="sheet" method="POST" action="{{ route('panel.instansi.pengiriman.checkpoint.store', $pengiriman) }}" data-confirm="Simpan checkpoint ini?" data-confirm-pesan="Checkpoint langsung tampil di halaman lacak dan tidak bisa diubah lagi." data-confirm-tombol="Ya, simpan" enctype="multipart/form-data">
            @csrf
            <div class="sheet-section">
                <div class="sheet-head">
                    <h2>Perbarui checkpoint</h2>
                    <span class="badge badge-waspada">Dalam perjalanan</span>
                </div>

                <fieldset class="field @error('jenis') has-error @enderror" style="border: 0; padding: 0;">
                    <legend style="font-size: var(--font-size-sm); font-weight: var(--font-weight-medium); margin-bottom: var(--space-2);">
                        Status checkpoint <span class="required">*</span>
                    </legend>
                    <div class="kirim-jenis-grid">
                        <label class="kirim-jenis-opsi">
                            <input type="radio" name="jenis" value="PERJALANAN" @checked(old('jenis', 'PERJALANAN') === 'PERJALANAN')>
                            <span>
                                <strong>Masih dalam perjalanan</strong>
                                <small>Catat lokasi singgah / pantauan rute.</small>
                            </span>
                        </label>
                        <label class="kirim-jenis-opsi">
                            <input type="radio" name="jenis" value="TIBA" @checked(old('jenis') === 'TIBA')>
                            <span>
                                <strong>Sudah tiba di tujuan</strong>
                                <small>Status pengiriman berubah menjadi Tiba untuk dikonfirmasi penerima.</small>
                            </span>
                        </label>
                    </div>
                    @error('jenis')<span class="field-error">{{ $message }}</span>@enderror
                </fieldset>

                <div class="field @error('lokasi') has-error @enderror">
                    <div class="kirim-gps-bar">
                        <label for="lokasi-cp">Lokasi saat ini <span class="required">*</span></label>
                        <button type="button" class="btn btn-secondary btn-sm" id="btn-gps">
                            <svg class="icon icon-sm" aria-hidden="true"><use href="#i-locate"/></svg>
                            Ambil koordinat GPS
                        </button>
                    </div>
                    <input class="input" id="lokasi-cp" name="lokasi" maxlength="255" required value="{{ old('lokasi') }}" placeholder="Misalnya Posko Kecamatan Dayeuhkolot">
                    <span class="field-help" id="status-gps">Isi nama lokasi. Tombol GPS opsional untuk melengkapi titik koordinat.</span>
                    @error('lokasi')<span class="field-error">{{ $message }}</span>@enderror
                </div>

                <div class="grid grid-2">
                    <div class="field @error('lat') has-error @enderror">
                        <label for="lat-cp">Latitude (opsional)</label>
                        <input class="input mono" id="lat-cp" name="lat" type="number" step="0.0000001" inputmode="decimal" value="{{ old('lat') }}" placeholder="-6.9876543">
                        @error('lat')<span class="field-error">{{ $message }}</span>@enderror
                    </div>
                    <div class="field @error('lng') has-error @enderror">
                        <label for="lng-cp">Longitude (opsional)</label>
                        <input class="input mono" id="lng-cp" name="lng" type="number" step="0.0000001" inputmode="decimal" value="{{ old('lng') }}" placeholder="107.6123456">
                        @error('lng')<span class="field-error">{{ $message }}</span>@enderror
                    </div>
                </div>

                <div class="field @error('foto') has-error @enderror">
                    <label for="foto-cp">Foto bukti (opsional)</label>
                    <label class="dropzone" for="foto-cp">
                        <input type="file" id="foto-cp" name="foto" accept="image/jpeg,image/png" capture="environment">
                        <svg class="icon" aria-hidden="true"><use href="#i-camera"/></svg>
                        <span class="dropzone-title">Ambil foto atau pilih gambar</span>
                        <span class="dropzone-hint">JPG atau PNG, maksimal {{ \App\Support\BatasUnggahan::LABEL }}.</span>
                    </label>
                    <span class="kirim-foto-preview" id="nama-foto-cp" hidden></span>
                    @error('foto')<span class="field-error">{{ $message }}</span>@enderror
                </div>

                <div class="field @error('catatan') has-error @enderror" style="margin-bottom: 0;">
                    <label for="catatan-cp">Catatan kondisi perjalanan (opsional)</label>
                    <textarea class="textarea" id="catatan-cp" name="catatan" rows="2" maxlength="500" placeholder="Misalnya lalu lintas lancar, muatan dalam kondisi baik">{{ old('catatan') }}</textarea>
                    @error('catatan')<span class="field-error">{{ $message }}</span>@enderror
                </div>
            </div>

            <div class="action-bar kirim-action-bar">
                <button type="submit" class="btn btn-primary btn-block">
                    <svg class="icon icon-sm" aria-hidden="true"><use href="#i-check"/></svg>
                    Simpan checkpoint
                </button>
            </div>
        </form>
    @elseif ($pengiriman->status === \App\Models\Pengiriman::STATUS_DIKIRIM && ! $bolehUpdateCheckpoint)
        <div class="alert alert-warning" role="status">
            Hanya petugas yang ditugaskan (<strong>{{ $pengiriman->petugas?->name ?? '-' }}</strong>) yang dapat memperbarui checkpoint perjalanan ini.
        </div>
    @endif

    {{-- Timeline Riwayat Checkpoint --}}
    <section class="sheet" aria-labelledby="judul-riwayat">
        <div class="sheet-section">
            <div class="sheet-head">
                <h2 id="judul-riwayat">Riwayat checkpoint</h2>
                <span class="text-xs text-muted num">{{ $pengiriman->checkpoints->count() }} catatan</span>
            </div>

            @if ($pengiriman->checkpoints->isEmpty())
                <p class="text-sm text-muted">Belum ada checkpoint tercatat. Checkpoint awal dibuat otomatis saat pengiriman diberangkatkan.</p>
            @else
                <ol class="timeline">
                    @foreach ($pengiriman->checkpoints as $cp)
                        <li class="{{ $cp->jenis === 'TIBA' ? 'is-masuk' : 'is-keluar' }}">
                            <p class="timeline-title">{{ $cp->labelJenis() }} — {{ $cp->lokasi ?? '-' }}</p>
                            <p class="timeline-time num">
                                {{ $cp->waktu ? $cp->waktu->translatedFormat('d M Y, H:i') : '-' }}
                                · oleh {{ $cp->petugas?->name ?? '-' }}
                                @if ($cp->lat !== null && $cp->lng !== null)
                                    · <span class="mono">({{ $cp->lat }}, {{ $cp->lng }})</span>
                                @endif
                            </p>
                            @if ($cp->catatan)
                                <p class="text-sm" style="margin: var(--space-1) 0 0;">{{ $cp->catatan }}</p>
                            @endif
                            @if ($cp->foto)
                                <p style="margin: var(--space-1) 0 0;">
                                    <a class="btn btn-ghost btn-sm" href="{{ route($prefixRute.'.checkpoint.foto', [$pengiriman, $cp]) }}" target="_blank" rel="noopener">
                                        <svg class="icon icon-sm" aria-hidden="true"><use href="#i-camera"/></svg>Lihat foto bukti
                                    </a>
                                </p>
                            @endif
                        </li>
                    @endforeach
                </ol>
            @endif
        </div>
    </section>
</div>
@endsection

@push('scripts')
<script>
(() => {
    const btnGps = document.getElementById('btn-gps');
    const latInput = document.getElementById('lat-cp');
    const lngInput = document.getElementById('lng-cp');
    const statusGps = document.getElementById('status-gps');

    if (btnGps && latInput && lngInput) {
        btnGps.addEventListener('click', () => {
            if (!navigator.geolocation) {
                if (statusGps) statusGps.textContent = 'Peramban tidak mendukung GPS. Isi nama lokasi secara manual.';
                return;
            }
            btnGps.disabled = true;
            if (statusGps) statusGps.textContent = 'Mengambil koordinat GPS...';

            navigator.geolocation.getCurrentPosition(
                (pos) => {
                    latInput.value = pos.coords.latitude.toFixed(7);
                    lngInput.value = pos.coords.longitude.toFixed(7);
                    if (statusGps) statusGps.textContent = 'Koordinat GPS berhasil diisi.';
                    btnGps.disabled = false;
                },
                () => {
                    if (statusGps) statusGps.textContent = 'Gagal membaca GPS. Pastikan izin lokasi aktif atau isi lokasi manual.';
                    btnGps.disabled = false;
                },
                { enableHighAccuracy: true, timeout: 10000 }
            );
        });
    }

    const fotoInput = document.getElementById('foto-cp');
    const namaFoto = document.getElementById('nama-foto-cp');
    if (fotoInput && namaFoto) {
        fotoInput.addEventListener('change', () => {
            const berkas = fotoInput.files?.[0];
            if (berkas) {
                namaFoto.textContent = `Berkas dipilih: ${berkas.name}`;
                namaFoto.hidden = false;
            } else {
                namaFoto.textContent = '';
                namaFoto.hidden = true;
            }
        });
    }
})();
</script>
@endpush
