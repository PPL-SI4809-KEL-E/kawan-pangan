<!DOCTYPE html>
<html lang="id">
<head>
    @include('layouts.partials.head')
    <title>{{ $artikel->judul }} | Kawan Pangan</title>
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
        <div style="margin-bottom: 1rem;">
            <a href="{{ route('artikel.index') }}" class="btn btn-sm btn-ghost">← Kembali ke daftar artikel</a>
        </div>

        <article class="card stack">
            <div>
                <p class="muted" style="margin: 0 0 0.5rem;">
                    {{ $artikel->kategori ?: 'Umum' }} ·
                    {{ $artikel->diterbitkan_pada?->format('d/m/Y H:i') ?? $artikel->created_at->format('d/m/Y H:i') }} ·
                    Oleh {{ $artikel->penulis?->name ?? 'Tim Pangan' }}
                </p>
                <h1 style="margin: 0;">{{ $artikel->judul }}</h1>
            </div>
            {{-- Teks penulis di-escape dulu, baru penanda ## dan - diubah menjadi subjudul dan poin. --}}
        <div class="artikel-isi">{!! \Illuminate\Support\Str::markdown(e($artikel->isi), ['allow_unsafe_links' => false, 'renderer' => ['soft_break' => "<br>\n"]]) !!}</div>
        </article>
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
