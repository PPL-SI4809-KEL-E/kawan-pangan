@if (isset($notifikasi) && $notifikasi->isNotEmpty())
    <section aria-labelledby="judul-notifikasi">
        <div class="section-head">
            <h2 id="judul-notifikasi">{{ $judul ?? 'Notifikasi' }}</h2>
            <p>{{ $keterangan ?? 'Pembaruan penting terkait tugas Anda.' }}</p>
        </div>
        <ul class="card stack">
            @foreach ($notifikasi as $n)
                <li class="cluster">
                    @unless ($n->dibaca)<span class="badge badge-info">Baru</span>@endunless
                    @if ($n->tautan)
                        <a href="{{ url($n->tautan) }}">{{ $n->pesan }}</a>
                    @else
                        <span>{{ $n->pesan }}</span>
                    @endif
                    <span class="text-muted text-xs">{{ $n->dibuat_pada?->translatedFormat('d M Y H:i') }}</span>
                    @unless ($n->dibaca)
                        <form method="post" action="{{ route('panel.notifikasi.dibaca', $n) }}" class="inline-form">
                            @csrf
                            <button type="submit" class="btn btn-ghost btn-sm">Tandai dibaca</button>
                        </form>
                    @endunless
                </li>
            @endforeach
        </ul>
    </section>
@endif
