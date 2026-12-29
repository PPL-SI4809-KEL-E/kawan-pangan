{{-- Menu halaman publik di HP; dari lebar tablet ke atas diganti .pub-nav (PSKE-167).
     Memakai <details> supaya tetap bisa dibuka di halaman tanpa JavaScript. $aktif: peta, lacak, artikel, atau kontak. --}}
<details class="pub-menu">
    <summary aria-label="Menu">
        <svg class="icon pub-menu-buka" aria-hidden="true"><use href="#i-menu"/></svg>
        <svg class="icon pub-menu-tutup" aria-hidden="true"><use href="#i-x"/></svg>
    </summary>
    <nav aria-label="Menu halaman publik">
        @foreach ([
            'peta' => [url('/'), 'Peta'],
            'lacak' => [route('lacak.index'), 'Lacak pengiriman'],
            'artikel' => [route('artikel.index'), 'Artikel'],
            'kontak' => [route('kontak.index'), 'Kontak'],
        ] as $kunci => [$tautan, $label])
            <a href="{{ $tautan }}"{!! $aktif === $kunci ? ' aria-current="page"' : '' !!}>{{ $label }}</a>
        @endforeach
    </nav>
</details>
