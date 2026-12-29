@extends('layouts.panel')

@section('title', 'Kelola Artikel')

@section('content')
    <div class="page-header">
        <div>
            <h1>Kelola Artikel</h1>
            <p class="muted">Tambah, ubah, dan terbitkan artikel informasi pangan untuk publik.</p>
        </div>
        <a href="{{ route('panel.instansi.artikel.create') }}" class="btn btn-primary">Tambah Artikel</a>
    </div>

    <div class="card">
        <form method="get" action="{{ route('panel.instansi.artikel.index') }}" class="toolbar">
            <input class="input" type="search" name="q" value="{{ $filter['q'] ?? '' }}" placeholder="Cari judul artikel..." aria-label="Cari judul artikel">
            <select class="input" name="status" aria-label="Filter status">
                <option value="">Semua status</option>
                <option value="terbit" @selected(($filter['status'] ?? '') === 'terbit')>Terbit</option>
                <option value="draf" @selected(($filter['status'] ?? '') === 'draf')>Draf</option>
            </select>
            <button type="submit" class="btn btn-ghost">Cari</button>
        </form>

        <div class="table-wrap">
            <table class="table table-kartu">
                <thead>
                    <tr>
                        <th>Judul</th>
                        <th>Kategori</th>
                        <th>Status</th>
                        <th>Penulis</th>
                        <th>Diterbitkan</th>
                        <th>Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($artikel as $item)
                        <tr>
                            <td data-label="Judul">
                                <a href="{{ route('panel.instansi.artikel.show', $item) }}"><strong>{{ $item->judul }}</strong></a>
                            </td>
                            <td data-label="Kategori">{{ $item->kategori ?: '—' }}</td>
                            <td data-label="Status">
                                @if ($item->terbit)
                                    <span class="badge badge-aman">Terbit</span>
                                @else
                                    <span class="badge badge-netral">Draf</span>
                                @endif
                            </td>
                            <td data-label="Penulis">{{ $item->penulis?->name ?? '—' }}</td>
                            <td data-label="Diterbitkan">{{ $item->diterbitkan_pada?->format('d/m/Y H:i') ?? '—' }}</td>
                            <td data-label="Aksi">
                                <div class="actions">
                                    <a href="{{ route('panel.instansi.artikel.show', $item) }}" class="btn btn-sm btn-ghost">Lihat</a>
                                    <a href="{{ route('panel.instansi.artikel.edit', $item) }}" class="btn btn-sm btn-ghost">Ubah</a>
                                    <form method="post" action="{{ route('panel.instansi.artikel.destroy', $item) }}" data-confirm="Hapus artikel {{ $item->judul }}?" data-confirm-pesan="Artikel dihapus permanen dan tidak bisa dikembalikan." data-confirm-tombol="Ya, hapus" data-confirm-bahaya>
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="btn btn-sm btn-danger">Hapus</button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="muted">Belum ada artikel.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if ($artikel->hasPages())
            @include('admin.partials.pagination', ['paginator' => $artikel, 'label' => 'artikel'])
        @endif
    </div>
@endsection
