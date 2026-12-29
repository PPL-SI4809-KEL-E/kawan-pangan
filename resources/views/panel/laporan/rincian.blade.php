{{-- Rincian laporan (PSKE-121), dipakai Kepala Wilayah (M-09) dan Badan Resmi (M-13). Variabel: $laporan, $ruteLampiran, $kebutuhan. --}}
@php
    // Angka kuantitas: pemisah ribuan titik, desimal koma, nol di belakang dibuang.
    $angka = function ($nilai) {
        $teks = number_format((float) $nilai, 3, ',', '.');
        return rtrim(rtrim($teks, '0'), ',');
    };
    $kelasRiwayat = [
        \App\Models\Laporan::STATUS_DIVERIFIKASI => 'is-masuk',
        \App\Models\Laporan::STATUS_SELESAI => 'is-masuk',
        \App\Models\Laporan::STATUS_DITERIMA_SEBAGIAN => 'is-masuk',
        \App\Models\Laporan::STATUS_DIAJUKAN => 'is-keluar',
        \App\Models\Laporan::STATUS_DITOLAK => 'is-rusak',
    ];
@endphp

@if ($laporan->status === \App\Models\Laporan::STATUS_DITOLAK && filled($laporan->alasan_penolakan))
    <div class="alert alert-error" role="note">
        <strong>Alasan penolakan:</strong> {{ $laporan->alasan_penolakan }}
    </div>
@endif
@if (filled($laporan->alasan_penutupan))
    <div class="alert alert-info" role="note">
        <strong>Alasan penutupan:</strong> {{ $laporan->alasan_penutupan }}
    </div>
@endif

<div class="grid grid-2">
    <section class="card" aria-labelledby="judul-informasi">
        <h2 class="card-title" id="judul-informasi">Informasi laporan</h2>
        <table class="kv-table">
            <tr><th scope="row">Jenis</th><td>{{ $laporan->labelJenis() }}</td></tr>
            <tr><th scope="row">Urgensi</th><td>{{ $laporan->labelUrgensi() }}</td></tr>
            <tr><th scope="row">Pelapor</th><td>{{ $laporan->pelapor?->name ?? '–' }}</td></tr>
            <tr><th scope="row">Deskripsi</th><td>{{ filled($laporan->deskripsi) ? $laporan->deskripsi : '–' }}</td></tr>
        </table>
    </section>

    <section class="card" aria-labelledby="judul-riwayat">
        <h2 class="card-title" id="judul-riwayat">Riwayat status</h2>
        <ol class="timeline">
            @foreach ($laporan->riwayatStatus() as $langkah)
                <li class="{{ $kelasRiwayat[$langkah['status']] ?? '' }}" data-riwayat="{{ $langkah['status'] }}">
                    <p class="timeline-title">{{ $langkah['label'] }}</p>
                    <p class="timeline-time">
                        {{ $langkah['waktu']?->translatedFormat('d M Y H:i') ?? 'Waktu tidak tercatat' }}
                        @if ($langkah['oleh']) · {{ $langkah['oleh'] }} @endif
                    </p>
                </li>
            @endforeach
        </ol>
    </section>
</div>

<section class="card" aria-labelledby="judul-item">
    <h2 class="card-title" id="judul-item">Item komoditas</h2>
    <div class="table-wrap" tabindex="0" role="region" aria-label="Item komoditas laporan">
        <table class="table table-kartu">
            <thead>
                <tr>
                    <th scope="col">Komoditas</th>
                    <th scope="col" class="num">Dibutuhkan</th>
                    <th scope="col" class="num">Stok dilaporkan</th>
                    <th scope="col" class="num">Diterima</th>
                    <th scope="col" class="num">Sisa</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($laporan->detail as $item)
                    <tr>
                        <td data-label="Komoditas"><strong>{{ $item->komoditas?->nama ?? '–' }}</strong> <span class="text-muted">({{ $item->komoditas?->satuan ?? '–' }})</span></td>
                        <td class="num" data-label="Dibutuhkan">{{ $angka($item->jumlah_dibutuhkan) }}</td>
                        <td class="num" data-label="Stok dilaporkan">{{ $item->stok_dilaporkan === null ? '–' : $angka($item->stok_dilaporkan) }}</td>
                        <td class="num" data-label="Diterima">{{ $angka($kebutuhan[$item->komoditas_id]['diterima'] ?? 0) }}</td>
                        <td class="num" data-label="Sisa">{{ $angka($kebutuhan[$item->komoditas_id]['sisa'] ?? 0) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="5">Laporan ini belum memiliki item komoditas.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</section>

@if (($gudangStok ?? collect())->isNotEmpty() && $laporan->detail->isNotEmpty())
    @include('panel.laporan.stok-gudang')
@endif

@if (! $laporan->masihDraf())
    <section class="card" aria-labelledby="judul-pengiriman">
        <h2 class="card-title" id="judul-pengiriman">Pengiriman untuk laporan ini</h2>
        @if ($laporan->pengiriman->isEmpty())
            <p class="text-muted">Belum ada pengiriman yang direncanakan.</p>
        @else
            <ul class="stack">
                @foreach ($laporan->pengiriman as $kiriman)
                    @php($info = $kiriman->infoStatus())
                    <li class="cluster">
                        <a class="mono" href="{{ route('lacak.index', ['resi' => $kiriman->no_resi]) }}">{{ $kiriman->no_resi }}</a>
                        <span class="badge {{ $info['kelas'] }}">{{ $info['label'] }}</span>
                        <span class="text-muted text-xs">dari {{ $kiriman->gudangAsal?->nama ?? '–' }}</span>
                    </li>
                @endforeach
            </ul>
        @endif
    </section>
@endif

<section class="card" aria-labelledby="judul-lampiran">
    <h2 class="card-title" id="judul-lampiran">Lampiran</h2>
    <p class="card-lead">Lampiran disimpan privat dan hanya bisa diunduh oleh akun yang berhak melihat laporan ini.</p>
    @if ($laporan->lampiran->isEmpty())
        <p class="text-muted">Tidak ada lampiran.</p>
    @else
        <ul class="stack">
            @foreach ($laporan->lampiran as $lampiran)
                <li class="cluster">
                    <svg class="icon icon-sm" aria-hidden="true"><use href="#i-file"/></svg>
                    <a style="min-width: 0; overflow-wrap: anywhere;" href="{{ route($ruteLampiran, [$laporan, $lampiran]) }}">{{ $lampiran->namaBerkas() }}</a>
                    @if ($lampiran->diunggah_pada)
                        <span class="text-muted text-xs">{{ $lampiran->diunggah_pada->translatedFormat('d M Y H:i') }}</span>
                    @endif
                </li>
            @endforeach
        </ul>
    @endif
</section>
