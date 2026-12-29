<!DOCTYPE html>
<html lang="id">
<head>
    @include('layouts.partials.head')
    <title>Artikel Informasi Pangan | Kawan Pangan</title>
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
            <a href="{{ route('lacak.index') }}">Lacak pengiriman</a>
            <a href="{{ route('artikel.index') }}" aria-current="page">Artikel</a>
            <a href="{{ route('kontak.index') }}">Kontak</a>
        </nav>
        <div class="pub-actions">
            @guest
                <a href="{{ route('login') }}" class="btn btn-ghost btn-sm">Masuk</a>
            @endguest
        </div>
        @include('layouts.partials.menu-publik', ['aktif' => 'artikel'])
    </header>

    <main class="lacak-main">
        <div class="lacak-head">
            <h1>Artikel Informasi Pangan</h1>
            <p>Berita, panduan, dan informasi resmi seputar ketahanan dan distribusi pangan.</p>
        </div>

        <form class="card lacak-form" method="get" action="{{ route('artikel.index') }}" role="search" aria-label="Cari artikel">
            <div class="toolbar">
                <input class="input" type="search" name="q" value="{{ $filter['q'] ?? '' }}" placeholder="Cari judul artikel..." aria-label="Cari judul artikel">
                <select class="input" name="kategori" aria-label="Filter kategori">
                    <option value="">Semua kategori</option>
                    @foreach ($kategoriList as $kat)
                        <option value="{{ $kat }}" @selected(($filter['kategori'] ?? '') === $kat)>{{ $kat }}</option>
                    @endforeach
                </select>
                <button class="btn btn-primary" type="submit">Cari</button>
            </div>
        </form>

        <div class="stack" style="margin-top: 1.5rem;">
            @forelse ($artikel as $item)
                <article class="card">
                    <div class="page-header" style="margin-bottom: 0.5rem;">
                        <div>
                            <h2 style="margin: 0;"><a href="{{ route('artikel.show', $item) }}" class="link-hover">{{ $item->judul }}</a></h2>
                            <p class="muted" style="margin: 0.25rem 0 0;">
                                {{ $item->kategori ?: 'Umum' }} ·
                                {{ $item->diterbitkan_pada?->format('d/m/Y') ?? $item->created_at->format('d/m/Y') }} ·
                                Oleh {{ $item->penulis?->name ?? 'Tim Pangan' }}
                            </p>
                        </div>
                        <a href="{{ route('artikel.show', $item) }}" class="btn btn-sm btn-ghost">Baca</a>
                    </div>
                    <p style="margin: 0;">{{ $item->cuplikan(200) }}</p>
                </article>
            @empty
                <div class="card">
                    <p class="muted" style="margin: 0;">Belum ada artikel yang diterbitkan.</p>
                </div>
            @endforelse
        </div>

        <div style="margin-top: 1.5rem;">
            @if ($artikel->hasPages())
            @include('admin.partials.pagination', ['paginator' => $artikel, 'label' => 'artikel'])
        @endif
        </div>
    </main>

    <footer class="pub-foot">
        <p>Kawan Pangan, proyek PPL SI4809 Kelompok E, Telkom University. 2026.</p>
        <p class="pub-foot-links">
            <a href="{{ url('/') }}">Peta stok</a>
            <a href="{{ route('lacak.index') }}">Lacak pengiriman</a>
            <a href="{{ route('kontak.index') }}">Kontak</a>
        </p>
    </footer>
</body>
</html>
