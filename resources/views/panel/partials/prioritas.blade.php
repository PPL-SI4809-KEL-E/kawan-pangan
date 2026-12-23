{{-- PBI-30 / PSKE-146 · Ringkasan prioritas kerja per peran. Variabel: $prioritas (LayananRingkasanPanel::untuk), $peran: admin|instansi|wilayah --}}
@php
    $fmt = fn (int $n): string => number_format($n, 0, ',', '.');
    $stok = $prioritas['stok'];
    $laporan = $prioritas['laporan'];
    $pengiriman = $prioritas['pengiriman'];
    $diKepalaWilayah = $peran === 'wilayah';

    if ($stok['total'] === 0) {
        $badgeStok = ['badge-netral', 'Belum ada data'];
    } elseif ($stok['kritis'] > 0) {
        $badgeStok = ['badge-kritis', 'Perlu ditindak'];
    } elseif ($stok['waspada'] > 0) {
        $badgeStok = ['badge-waspada', 'Pantau'];
    } else {
        $badgeStok = ['badge-aman', 'Aman'];
    }

    $kartu = [
        [
            'kunci' => 'stok',
            'ikon' => 'i-alert',
            'label' => $diKepalaWilayah ? 'Komoditas kritis' : 'Stok kritis',
            'angka' => $stok['kritis'],
            'keterangan' => $stok['total'] === 0
                ? ($diKepalaWilayah ? 'Belum ada gudang yang melayani wilayah Anda.' : 'Belum ada stok yang tercatat.')
                : $fmt($stok['waspada']).' waspada dari '.$fmt($stok['total']).($diKepalaWilayah ? ' komoditas di wilayah Anda.' : ' pasangan gudang dan komoditas.'),
            'badge' => $badgeStok,
            'diperbarui' => $stok['diperbarui'],
            'tautan' => match ($peran) {
                'instansi' => [route('panel.instansi.stok.index'), 'Buka daftar stok'],
                'wilayah' => [url('/'), 'Buka peta'],
                default => null,
            },
        ],
        [
            'kunci' => 'laporan',
            'ikon' => 'i-file',
            'label' => $diKepalaWilayah ? 'Laporan sedang diproses' : 'Laporan menunggu verifikasi',
            'angka' => $laporan['jumlah'],
            'keterangan' => $diKepalaWilayah
                ? $fmt($laporan['draf']).' draf belum diajukan.'
                : 'Laporan kebutuhan yang sudah diajukan Kepala Wilayah.',
            'badge' => $laporan['jumlah'] > 0
                ? ['badge-info', $diKepalaWilayah ? 'Berjalan' : 'Perlu diperiksa']
                : ['badge-aman', $diKepalaWilayah ? 'Tidak ada' : 'Tidak ada antrean'],
            'diperbarui' => $laporan['diperbarui'],
            'tautan' => match ($peran) {
                'wilayah' => [route('panel.wilayah.laporan.index'), 'Buka laporan saya'],
                'instansi' => [route('panel.instansi.laporan.index', ['cakupan' => 'semua']), 'Periksa laporan'],
                default => null,
            },
        ],
        [
            'kunci' => 'pengiriman',
            'ikon' => 'i-truck',
            'label' => $diKepalaWilayah ? 'Pengiriman menuju wilayah' : 'Pengiriman aktif',
            'angka' => $pengiriman['jumlah'],
            'keterangan' => $fmt($pengiriman['dalam_perjalanan']).' sedang dalam perjalanan.',
            'badge' => $pengiriman['jumlah'] > 0 ? ['badge-waspada', 'Berjalan'] : ['badge-netral', 'Tidak ada'],
            'diperbarui' => $pengiriman['diperbarui'],
            'tautan' => $peran === 'instansi' ? [route('panel.instansi.pengiriman.index'), 'Buka daftar pengiriman'] : null,
        ],
    ];
@endphp

<section aria-labelledby="prioritas-judul">
    <div class="section-head">
        <h2 id="prioritas-judul">Prioritas hari ini</h2>
        <p>{{ $diKepalaWilayah ? 'Ringkasan stok, laporan, dan bantuan untuk wilayah Anda.' : ($peran === 'admin' ? 'Ringkasan seluruh gudang, laporan, dan pengiriman.' : 'Ringkasan gudang, laporan, dan pengiriman instansi Anda.') }}</p>
    </div>
    <div class="grid grid-3">
        @foreach ($kartu as $k)
            <article class="card stat-card prioritas-kartu" data-ringkasan="{{ $k['kunci'] }}">
                <div class="prioritas-atas">
                    <span class="tile-icon"><svg class="icon" aria-hidden="true"><use href="#{{ $k['ikon'] }}"/></svg></span>
                    <span class="badge {{ $k['badge'][0] }}">{{ $k['badge'][1] }}</span>
                </div>
                <span class="stat-label">{{ $k['label'] }}</span>
                <span class="stat-value num">{{ $fmt($k['angka']) }}</span>
                <p class="prioritas-keterangan">{{ $k['keterangan'] }}</p>
                <p class="prioritas-waktu">
                    <svg class="icon icon-sm" aria-hidden="true"><use href="#i-clock"/></svg>
                    @if ($k['diperbarui'])
                        <span>Diperbarui <time datetime="{{ $k['diperbarui']->toIso8601String() }}">{{ $k['diperbarui']->translatedFormat('d M Y H:i') }} WIB</time></span>
                    @else
                        <span>Belum ada data</span>
                    @endif
                </p>
                @if ($k['tautan'])
                    <a class="prioritas-tautan" href="{{ $k['tautan'][0] }}">{{ $k['tautan'][1] }} <svg class="icon icon-sm" aria-hidden="true"><use href="#i-arrow-right"/></svg></a>
                @endif
            </article>
        @endforeach
    </div>
</section>
