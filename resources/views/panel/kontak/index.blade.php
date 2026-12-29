@extends($isSuperadmin ? 'layouts.admin' : 'layouts.panel')

@section('title', 'Kelola Kontak')

@section('content')
    <div class="page-header">
        <div>
            <h1>Kelola Kontak</h1>
            <p class="muted">Daftar kontak darurat dan layanan pangan per wilayah.</p>
        </div>
        <a href="{{ route($routePrefix.'create') }}" class="btn btn-primary">Tambah Kontak</a>
    </div>

    <div class="card">
        <form method="get" action="{{ route($routePrefix.'index') }}" class="toolbar">
            <input class="input" type="search" name="q" value="{{ $filter['q'] ?? '' }}" placeholder="Cari nama, jabatan, atau email..." aria-label="Cari kontak">
            <button type="submit" class="btn btn-ghost">Cari</button>
        </form>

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
                        <th>Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($kontak as $item)
                        <tr>
                            <td data-label="Nama"><strong>{{ $item->nama }}</strong></td>
                            <td data-label="Wilayah">{{ $item->wilayah?->nama ?? $item->kode_wilayah }}</td>
                            <td data-label="Instansi">{{ $item->instansi?->nama ?? '—' }}</td>
                            <td data-label="Jabatan">{{ $item->jabatan ?: '—' }}</td>
                            <td data-label="Telepon">{{ $item->telepon ?: '—' }}</td>
                            <td data-label="Email">{{ $item->email ?: '—' }}</td>
                            <td data-label="Aksi">
                                <div class="actions">
                                    <a href="{{ route($routePrefix.'edit', $item) }}" class="btn btn-sm btn-ghost">Ubah</a>
                                    <form method="post" action="{{ route($routePrefix.'destroy', $item) }}" data-confirm="Hapus kontak {{ $item->nama }}?" data-confirm-pesan="Kontak tidak lagi tampil di halaman publik dan tidak bisa dikembalikan." data-confirm-tombol="Ya, hapus" data-confirm-bahaya>
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="btn btn-sm btn-danger">Hapus</button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="muted">Belum ada kontak.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if ($kontak->hasPages())
            @include('admin.partials.pagination', ['paginator' => $kontak, 'label' => 'kontak'])
        @endif
    </div>
@endsection
