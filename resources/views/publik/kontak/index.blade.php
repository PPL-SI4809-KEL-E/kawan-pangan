<!DOCTYPE html>
<html lang="id">
<head>
    @include('layouts.partials.head')
    <title>Daftar Kontak Layanan Pangan | Kawan Pangan</title>
    @vite(['resources/css/design-system.css', 'resources/css/beranda.css', 'resources/css/lacak.css', 'resources/js/kontak.js'])
</head>
<body class="beranda">
    @include('layouts.partials.ikon')

    <header class="pub-bar">
        <a class="app-brand" href="{{ url('/') }}">
            <span class="app-brand-mark" aria-hidden="true">KP</span>Kawan Pangan
        </a>
        <nav class="pub-nav" aria-label="Navigasi publik">
            <a href="{{ url('/') }}">Peta</a>
            <a href="{{ route('lacak.index') }}">Lacak pengiriman</a>
            <a href="{{ route('artikel.index') }}">Artikel</a>
            <a href="{{ route('kontak.index') }}" aria-current="page">Kontak</a>
        </nav>
        <div class="pub-actions">
            @guest
                <a href="{{ route('login') }}" class="btn btn-ghost btn-sm">Masuk</a>
            @endguest
        </div>
        @include('layouts.partials.menu-publik', ['aktif' => 'kontak'])
    </header>

    <main class="lacak-main kontak-main">
        <div class="lacak-head">
            <h1>Daftar Kontak Layanan Pangan</h1>
            <p>Hubungi petugas atau instansi resmi terkait ketersediaan dan bantuan pangan di wilayah Anda.</p>
        </div>

        <form class="card lacak-form" method="get" action="{{ route('kontak.index') }}" role="search" aria-label="Cari kontak">
            {{-- PBI-26 · Pencarian bertingkat (PSKE-151). --}}
            <fieldset class="kontak-wilayah" id="kontak-wilayah" data-url="{{ route('kontak.opsi-wilayah') }}">
                <legend>Pilih daerah Anda</legend>
                <div class="kontak-wilayah-grid">
                    @foreach ($tingkat as $item)
                        <div class="field">
                            <label for="kontak-{{ $item['nama'] }}">{{ $item['label'] }}</label>
                            <select class="select" id="kontak-{{ $item['nama'] }}" name="{{ $item['nama'] }}" data-label="Semua" @disabled($item['opsi']->isEmpty())>
                                <option value="">Semua</option>
                                @foreach ($item['opsi'] as $opsi)
                                    <option value="{{ $opsi->kode }}" @selected($item['nilai'] === $opsi->kode)>{{ $opsi->nama }}</option>
                                @endforeach
                            </select>
                        </div>
                    @endforeach
                </div>
                <p class="field-help" id="kontak-wilayah-status" role="status"></p>
            </fieldset>
            <div class="field">
                <label for="kontak-q">Kata kunci (opsional)</label>
                <input class="input" type="search" id="kontak-q" name="q" value="{{ $filter['q'] ?? '' }}" maxlength="150" placeholder="Nama, jabatan, atau instansi">
            </div>
            <div class="kontak-aksi">
                <button class="btn btn-primary" type="submit">Cari kontak</button>
                @if ($terpilih || filled($filter['q'] ?? null))
                    <a class="btn btn-ghost" href="{{ route('kontak.index') }}">Hapus pencarian</a>
                @endif
            </div>
        </form>

        @if ($terpilih)
            <p class="kontak-ringkas">{{ $kontak->total() }} kontak untuk <strong>{{ $terpilih->nama }}</strong>, termasuk kontak tingkat di atas dan di bawahnya.</p>
        @endif

        <div class="card" style="margin-top: 1.5rem;">
            <div class="table-wrap">
                <table class="table table-kartu">
                    <thead>
                        <tr>
                            <th>Nama</th>
                            <th>Wilayah</th>
                            <th>Instansi</th>
                            <th>Jabatan</th>
                            <th>Telepon</th>
                            <th>Email</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($kontak as $item)
                            <tr>
                                <td data-label="Nama"><strong>{{ $item->nama }}</strong></td>
                                <td data-label="Wilayah">{{ $item->wilayah?->nama ?? $item->kode_wilayah }}</td>
                                <td data-label="Instansi">{{ $item->instansi?->nama ?? '—' }}</td>
                                <td data-label="Jabatan">{{ $item->jabatan ?: '—' }}</td>
                                <td data-label="Telepon">@if ($item->telepon)<a class="kontak-telepon table-link" href="tel:{{ preg_replace('/[^0-9+]/', '', $item->telepon) }}">{{ $item->telepon }}</a>@else — @endif</td>
                                <td data-label="Email">@if ($item->email)<a class="table-link" href="mailto:{{ $item->email }}">{{ $item->email }}</a>@else — @endif</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" class="muted">{{ $terpilih || filled($filter['q'] ?? null) ? 'Tidak ada kontak yang cocok. Coba pilih tingkat wilayah di atasnya.' : 'Belum ada data kontak.' }}</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            @if ($kontak->hasPages())
            @include('admin.partials.pagination', ['paginator' => $kontak, 'label' => 'kontak'])
        @endif
        </div>
    </main>

    <footer class="pub-foot">
        <p>Kawan Pangan, proyek PPL SI4809 Kelompok E, Telkom University. 2026.</p>
        <p class="pub-foot-links">
            <a href="{{ url('/') }}">Peta stok</a>
            <a href="{{ route('artikel.index') }}">Artikel</a>
            <a href="{{ route('lacak.index') }}">Lacak pengiriman</a>
        </p>
    </footer>
</body>
</html>
