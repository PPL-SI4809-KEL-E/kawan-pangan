{{-- Stok gudang instansi untuk komoditas di laporan (PSKE-167), supaya tidak perlu membuka Daftar stok. Variabel: $laporan, $kebutuhan, $gudangStok, $stokPerGudang. --}}
@php
    $tampil = fn ($nilai) => \App\Support\AngkaIndonesia::tampil($nilai);
    $komoditasLaporan = $laporan->detail->unique('komoditas_id');
@endphp
<section class="card" aria-labelledby="judul-stok-gudang">
    <h2 class="card-title" id="judul-stok-gudang">Stok gudang untuk laporan ini</h2>
    <p class="card-lead">Stok tersedia, sudah dikurangi yang dicadangkan untuk pengiriman lain.</p>
    <div class="table-wrap" tabindex="0" role="region" aria-label="Stok gudang untuk komoditas di laporan">
        <table class="table table-kartu">
            <thead>
                <tr>
                    <th scope="col">Gudang</th>
                    @foreach ($komoditasLaporan as $item)
                        <th scope="col" class="num">
                            {{ $item->komoditas?->nama ?? '–' }}
                            <br><span class="text-muted text-xs">perlu dikirim {{ $tampil($kebutuhan[$item->komoditas_id]['belum_direncanakan'] ?? 0) }} {{ $item->komoditas?->satuan }}</span>
                        </th>
                    @endforeach
                </tr>
            </thead>
            <tbody>
                @foreach ($gudangStok as $gudang)
                    <tr data-stok-gudang="{{ $gudang->id }}">
                        <td data-label="Gudang"><strong>{{ $gudang->nama }}</strong></td>
                        @foreach ($komoditasLaporan as $item)
                            @php
                                $stok = $stokPerGudang[$gudang->id][$item->komoditas_id] ?? '0';
                                $perlu = $kebutuhan[$item->komoditas_id]['belum_direncanakan'] ?? '0';
                            @endphp
                            <td class="num" data-label="{{ $item->komoditas?->nama ?? '–' }}">
                                <div>
                                {{ $tampil($stok) }} {{ $item->komoditas?->satuan }}
                                @if (bccomp($stok, '0', 3) <= 0)
                                    <span class="badge badge-kritis">Kosong</span>
                                @elseif (bccomp($perlu, '0', 3) > 0)
                                    <span class="badge {{ bccomp($stok, $perlu, 3) >= 0 ? 'badge-aman' : 'badge-waspada' }}">{{ bccomp($stok, $perlu, 3) >= 0 ? 'Cukup' : 'Kurang' }}</span>
                                @endif
                                </div>
                            </td>
                        @endforeach
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</section>
