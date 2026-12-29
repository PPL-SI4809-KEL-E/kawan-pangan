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
            <table>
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
                            <td><strong>{{ $item->nama }}</strong></td>
                            <td>{{ $item->wilayah?->nama ?? $item->kode_wilayah }}</td>
                            <td>{{ $item->instansi?->nama ?? '—' }}</td>
                            <td>{{ $item->jabatan ?: '—' }}</td>
                            <td>{{ $item->telepon ?: '—' }}</td>
                            <td>{{ $item->email ?: '—' }}</td>
                            <td>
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

        {{ $kontak->links() }}
    </div>
@endsection
