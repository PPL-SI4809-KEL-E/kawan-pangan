@extends('layouts.panel')
@section('title', 'Konfirmasi penerimaan')
@section('content')
<a href="{{ route('panel.wilayah.penerimaan.index') }}">Kembali ke pengiriman masuk</a>
<h1>Penerimaan {{ $pengiriman->no_resi }}</h1>
@php
    $draf = $pengiriman->draf_penerimaan ?? [];
    $angka = fn ($nilai) => rtrim(rtrim(number_format((float) $nilai, 3, ',', '.'), '0'), ',');
@endphp
<form class="stack" method="post" action="{{ route('panel.wilayah.penerimaan.simpan', $pengiriman) }}" enctype="multipart/form-data">
    @csrf
    @method('PUT')
    @foreach ($pengiriman->detail as $detail)
        @php $id = $detail->id; @endphp
        <section class="card stack" data-dikirim="{{ $detail->jumlah_dikirim }}" role="group" aria-labelledby="judul-item-{{ $id }}" style="min-width:0">
            <h2 class="card-title" id="judul-item-{{ $id }}">{{ $detail->komoditas->nama }}</h2>
            <p>Dikirim {{ $angka($detail->jumlah_dikirim) }} {{ $detail->komoditas->satuan }}</p>
            <label class="field">Jumlah diterima ({{ $detail->komoditas->satuan }})
                <input class="input" name="item[{{ $id }}][jumlah]" type="text" inputmode="decimal" autocomplete="off" data-jumlah
                    value="{{ old("item.$id.jumlah") !== null ? str_replace('.', ',', (string) old("item.$id.jumlah")) : \App\Support\AngkaIndonesia::isian($draf['item'][$id]['jumlah'] ?? null) }}">
            </label>
            <output class="badge badge-netral" aria-live="polite" style="justify-self:start;align-self:flex-start">Belum diisi</output>
            <label class="field">Alasan selisih
                <select class="select" name="item[{{ $id }}][alasan]">
                    <option value="">Pilih alasan jika jumlah berbeda</option>
                    @foreach ($alasan as $opsi)
                        <option @selected(old("item.$id.alasan", $draf['item'][$id]['alasan'] ?? '') === $opsi)>{{ $opsi }}</option>
                    @endforeach
                </select>
            </label>
        </section>
    @endforeach
    <div class="card stack">
        <p data-ringkasan></p>
        <label class="field">Gudang tujuan
            <select class="select" name="gudang_tujuan_id">
                <option value="">Pilih gudang tujuan</option>
                @foreach ($gudangTujuan as $gudang)
                    <option value="{{ $gudang->id }}" @selected((string) old('gudang_tujuan_id', $draf['gudang_tujuan_id'] ?? '') === (string) $gudang->id)>{{ $gudang->nama }}</option>
                @endforeach
            </select>
        </label>
        @if ($gudangTujuan->isEmpty())
            <p>Wilayah tujuan belum memiliki gudang penerima. Konfirmasi tetap dicatat sebagai barang yang langsung dibagikan ke warga, tanpa menambah stok gudang.</p>
        @endif
        <label class="field">Catatan (opsional)
            <textarea class="input" name="catatan" maxlength="500">{{ old('catatan', $draf['catatan'] ?? '') }}</textarea>
        </label>
        <label class="field">Bukti penerimaan (1–3 JPG/PNG, maksimal {{ \App\Support\BatasUnggahan::LABEL }} per foto)
            <input class="input" type="file" accept="image/jpeg,image/png" capture="environment" multiple name="foto[]">
        </label>
        @if (!empty($draf['foto']))
            <p>{{ count($draf['foto']) }} foto tersimpan. Pilih foto baru untuk mengganti semuanya.</p>
        @endif
        @php($pesanFinal = 'Konfirmasi bersifat final. '.($gudangTujuan->isEmpty() ? 'Wilayah tujuan belum punya gudang, jadi stok gudang tidak bertambah.' : 'Stok gudang tujuan bertambah sesuai jumlah yang diterima.'))
        <button class="btn btn-secondary" @disabled($pengiriman->detail->isEmpty())>Simpan sebagai draf</button>
        <button class="btn btn-primary" name="final" value="1" data-confirm="Kirim konfirmasi penerimaan?" data-confirm-pesan="{{ $pesanFinal }}" data-confirm-tombol="Ya, kirim" @disabled($pengiriman->detail->isEmpty())>Kirim konfirmasi</button>
        <p>{{ $pesanFinal }}</p>
    </div>
</form>
<script type="module">
    const baris = document.querySelectorAll('[data-dikirim]');
    function perbaruiSelisih() {
        let berbeda = 0;
        for (const item of baris) {
            const input = item.querySelector('[data-jumlah]');
            const badge = item.querySelector('output');
            const selisih = Math.round(bacaAngka(input.value) * 1000) - Math.round(Number(item.dataset.dikirim) * 1000);
            const diisi = Number.isFinite(selisih);
            const beda = diisi && selisih !== 0;
            if (beda) berbeda++;
            badge.textContent = !diisi ? 'Belum diisi' : beda ? 'Selisih ' + (selisih / 1000).toLocaleString('id-ID', {signDisplay:'always'}) : 'Sesuai';
            badge.className = 'badge ' + (!diisi ? 'badge-netral' : beda ? 'badge-waspada' : 'badge-aman');
            item.querySelector('select').required = beda;
        }
        document.querySelector('[data-ringkasan]').textContent = baris.length + ' item · ' + berbeda + ' item dengan selisih';
    }
    for (const item of baris) item.addEventListener('input', perbaruiSelisih);
    perbaruiSelisih();
</script>
@endsection
