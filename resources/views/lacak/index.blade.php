{{-- PBI-25 · Lacak pengiriman publik dengan nomor resi (PSKE-143).
     Halaman tanpa login. Hanya data operasional pengiriman yang ditampilkan;
     nama, akun, foto, catatan, dan koordinat petugas tidak ditampilkan. --}}
@php
    // Angka muatan: pemisah ribuan titik, desimal koma, nol di belakang dibuang.
    $angka = fn ($nilai) => rtrim(rtrim(number_format((float) $nilai, 3, ',', '.'), '0'), ',');
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
    @include('layouts.partials.head')
    <title>{{ $pengiriman ? 'Resi '.$pengiriman->no_resi : 'Lacak pengiriman' }} | Kawan Pangan</title>
    <meta name="description" content="Lacak status dan perjalanan pengiriman bantuan pangan dengan nomor resi.">
    <meta name="robots" content="noindex">
    @vite(['resources/css/design-system.css', 'resources/css/beranda.css', 'resources/css/lacak.css'])
</head>
<body class="beranda">
    @include('layouts.partials.ikon')

    <header class="pub-bar">
        <a class="app-brand" href="{{ url('/') }}">
            <span class="app-brand-mark" aria-hidden="true">KP</span>Kawan Pangan
        </a>
        <nav class="pub-nav" aria-label="Navigasi publik">
            <a href="{{ url('/') }}">Peta</a>
            <a href="{{ route('lacak.index') }}" aria-current="page">Lacak pengiriman</a>
            <a href="{{ route('artikel.index') }}">Artikel</a>
            <a href="{{ route('kontak.index') }}">Kontak</a>
        </nav>
        <div class="pub-actions">
            @guest
                <a href="{{ route('login') }}" class="btn btn-ghost btn-sm">Masuk</a>
            @endguest
        </div>
        @include('layouts.partials.menu-publik', ['aktif' => 'lacak'])
    </header>

    <main class="lacak-main">
        <div class="lacak-head">
            <h1>Lacak pengiriman</h1>
            <p>Masukkan nomor resi dari petugas atau surat jalan untuk melihat status dan perjalanan bantuan pangan.</p>
        </div>

        <form class="card lacak-form" method="get" action="{{ route('lacak.index') }}" role="search" aria-label="Cari pengiriman dengan nomor resi">
            <div class="field @if ($tidakDitemukan || $formatSalah) has-error @endif">
                <label for="resi">Nomor resi</label>
                <div class="lacak-form-baris">
                    <input class="input" id="resi" name="resi" value="{{ $resi }}" required maxlength="{{ \App\Http\Controllers\LacakPengirimanController::PANJANG_MAKS_RESI }}"
                           placeholder="Contoh: KP-20261229-4ZDHJC" autocomplete="off" autocapitalize="characters" spellcheck="false"
                           aria-describedby="resi-help" @if ($tidakDitemukan || $formatSalah) aria-invalid="true" @endif>
                    <button class="btn btn-primary" type="submit">
                        <svg class="icon icon-sm" aria-hidden="true"><use href="#i-search"/></svg>Lacak
                    </button>
                </div>
                <span class="field-help" id="resi-help">Huruf besar atau kecil tidak berpengaruh.</span>
            </div>
        </form>

        @if ($formatSalah)
            <div class="alert alert-error lacak-hasil" role="alert" data-lacak="format-salah">
                <strong>Format nomor resi tidak valid.</strong>
                Nomor resi hanya berisi huruf, angka, dan tanda hubung, misalnya KP-20261229-4ZDHJC.
            </div>
        @elseif ($tidakDitemukan)
            <div class="alert alert-warning lacak-hasil" role="alert" data-lacak="tidak-ditemukan">
                <strong>Nomor resi <span class="lacak-resi">{{ $resi }}</span> tidak ditemukan.</strong>
                Periksa kembali penulisan nomor resi. Jika sudah benar, pengiriman mungkin belum didaftarkan. Hubungi petugas atau kantor kelurahan Anda.
            </div>
        @elseif ($pengiriman)
            @php($status = $pengiriman->infoStatus())
            <section class="card lacak-hasil" aria-labelledby="judul-hasil" data-lacak="ditemukan">
                <div class="lacak-ringkas">
                    <h2 id="judul-hasil">Resi <span class="lacak-resi">{{ $pengiriman->no_resi }}</span></h2>
                    <span class="badge {{ $status['kelas'] }}">{{ $status['label'] }}</span>
                </div>

                <table class="kv-table">
                    <tr>
                        <th scope="row">Dari</th>
                        <td>
                            {{ $pengiriman->gudangAsal?->nama ?? '–' }}
                            @if ($pengiriman->gudangAsal?->instansi)
                                <br><span class="text-muted text-sm">{{ $pengiriman->gudangAsal->instansi->nama }}</span>
                            @endif
                        </td>
                    </tr>
                    <tr>
                        <th scope="row">Tujuan</th>
                        <td>
                            {{ $pengiriman->wilayahTujuan?->nama ?? $pengiriman->kode_wilayah_tujuan }}@if ($pengiriman->wilayahTujuan?->induk)<span class="text-muted">, {{ $pengiriman->wilayahTujuan->induk->nama }}</span>@endif
                        </td>
                    </tr>
                    <tr>
                        <th scope="row">Jadwal berangkat</th>
                        <td>{{ $pengiriman->jadwal_berangkat?->translatedFormat('d M Y H:i') ?? '–' }}</td>
                    </tr>
                    @if ($pengiriman->berangkat_pada)
                        <tr>
                            <th scope="row">Berangkat</th>
                            <td>{{ $pengiriman->berangkat_pada->translatedFormat('d M Y H:i') }}</td>
                        </tr>
                    @endif
                    @if ($pengiriman->estimasi_tiba && ! in_array($pengiriman->status, [\App\Models\Pengiriman::STATUS_TIBA, \App\Models\Pengiriman::STATUS_SELESAI, \App\Models\Pengiriman::STATUS_DIBATALKAN], true))
                        <tr>
                            <th scope="row">Perkiraan tiba</th>
                            <td>{{ $pengiriman->estimasi_tiba->translatedFormat('d M Y H:i') }}</td>
                        </tr>
                    @endif
                    <tr>
                        <th scope="row">Muatan</th>
                        <td>
                            @forelse ($pengiriman->detail as $item)
                                {{ $item->komoditas?->nama ?? '–' }}: <span class="num">{{ $angka($item->jumlah_dikirim) }}</span> {{ $item->komoditas?->satuan }}@if (! $loop->last)<br>@endif
                            @empty
                                –
                            @endforelse
                        </td>
                    </tr>
                </table>

                <h3 class="card-title lacak-sub" id="judul-perjalanan">Perjalanan</h3>
                @if ($pengiriman->checkpoints->isEmpty())
                    <p class="text-sm text-muted" data-lacak="belum-berangkat">
                        @if ($pengiriman->status === \App\Models\Pengiriman::STATUS_DIBATALKAN)
                            Pengiriman dibatalkan sebelum berangkat.
                        @else
                            Belum ada catatan perjalanan. Riwayat muncul setelah pengiriman diberangkatkan dari gudang.
                        @endif
                    </p>
                @else
                    {{-- Urutan terbaru di atas, sama seperti relasi checkpoints(). --}}
                    <ol class="timeline" aria-labelledby="judul-perjalanan">
                        @foreach ($pengiriman->checkpoints as $cp)
                            <li class="{{ $cp->jenis === \App\Models\Checkpoint::JENIS_TIBA ? 'is-masuk' : 'is-keluar' }}" data-checkpoint="{{ $cp->jenis }}">
                                <p class="timeline-title">{{ $cp->labelJenis() }}@if (filled($cp->lokasi)) · {{ $cp->lokasi }}@endif</p>
                                <p class="timeline-time num">{{ $cp->waktu?->translatedFormat('d M Y H:i') ?? 'Waktu tidak tercatat' }}</p>
                            </li>
                        @endforeach
                    </ol>
                @endif

                @if ($pengiriman->status === \App\Models\Pengiriman::STATUS_DIBATALKAN)
                    <p class="alert alert-info" role="note">Pengiriman ini dibatalkan. Hubungi petugas atau kantor kelurahan untuk informasi pengganti.</p>
                @endif
            </section>
        @endif
    </main>

    <footer class="pub-foot">
        <p>Kawan Pangan, proyek PPL SI4809 Kelompok E, Telkom University. 2026.</p>
        <p class="pub-foot-links">
            <a href="{{ url('/') }}">Peta stok</a>
            @guest
                <a href="{{ route('login') }}">Masuk</a>
            @endguest
        </p>
    </footer>
</body>
</html>
