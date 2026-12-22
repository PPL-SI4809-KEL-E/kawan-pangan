<!DOCTYPE html>
<html lang="id">
<head>
    @include('layouts.partials.head')
    <title>Daftar Kontak Layanan Pangan | Kawan Pangan</title>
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
            <a href="{{ route('artikel.index') }}">Artikel</a>
            <a href="{{ route('kontak.index') }}" aria-current="page">Kontak</a>
        </nav>
        <div class="pub-actions">
            @guest
                <a href="{{ route('login') }}" class="btn btn-ghost btn-sm">Masuk</a>
            @endguest
        </div>
    </header>

    <main class="lacak-main">
        <div class="lacak-head">
            <h1>Daftar Kontak Layanan Pangan</h1>
            <p>Hubungi petugas atau instansi resmi terkait ketersediaan dan bantuan pangan di wilayah Anda.</p>
        </div>

        <form class="card lacak-form" method="get" action="{{ route('kontak.index') }}" role="search" aria-label="Cari kontak">
            <div class="toolbar">
                <input class="input" type="search" name="q" value="{{ $filter['q'] ?? '' }}" placeholder="Cari nama, jabatan, wilayah, atau instansi..." aria-label="Cari kontak">
                <button class="btn btn-primary" type="submit">Cari</button>
            </div>
        </form>

        <div class="card" style="margin-top: 1.5rem;">
            <div class="table-wrap">
                <table>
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
                                <td><strong>{{ $item->nama }}</strong></td>
                                <td>{{ $item->wilayah?->nama ?? $item->kode_wilayah }}</td>
                                <td>{{ $item->instansi?->nama ?? '—' }}</td>
                                <td>{{ $item->jabatan ?: '—' }}</td>
                                <td>{{ $item->telepon ?: '—' }}</td>
                                <td>{{ $item->email ?: '—' }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" class="muted">Belum ada data kontak.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            {{ $kontak->links() }}
        </div>
    </main>
</body>
</html>
