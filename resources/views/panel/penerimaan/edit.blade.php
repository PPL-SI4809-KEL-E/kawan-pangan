@extends('layouts.panel')
@section('title', 'Draf penerimaan')
@section('content')
<a href="{{ route('panel.wilayah.penerimaan.index') }}">Kembali ke pengiriman masuk</a>
<h1>Penerimaan {{ $pengiriman->no_resi }}</h1>
@php $draf = $pengiriman->draf_penerimaan ?? []; @endphp
<form class="stack" method="post" action="{{ route('panel.wilayah.penerimaan.simpan', $pengiriman) }}" enctype="multipart/form-data">
    @csrf
    @method('PUT')
    @foreach ($pengiriman->detail as $detail)
        @php $id = $detail->id; @endphp
        <fieldset class="card stack" data-dikirim="{{ $detail->jumlah_dikirim }}" style="min-width:0">
            <legend>{{ $detail->komoditas->nama }}</legend>
            <p>Dikirim {{ $detail->jumlah_dikirim }} {{ $detail->komoditas->satuan }}</p>
            <label class="field">Jumlah diterima ({{ $detail->komoditas->satuan }})
                <input class="input" name="item[{{ $id }}][jumlah]" type="number" min="0" max="99999999999.999" step="0.001" data-jumlah
                    value="{{ old("item.$id.jumlah", $draf['item'][$id]['jumlah'] ?? '') }}">
            </label>
            <output class="badge badge-netral" aria-live="polite">Belum diisi</output>
            <label class="field">Alasan selisih
                <select class="select" name="item[{{ $id }}][alasan]">
                    <option value="">Pilih alasan jika jumlah berbeda</option>
                    @foreach ($alasan as $opsi)
                        <option @selected(old("item.$id.alasan", $draf['item'][$id]['alasan'] ?? '') === $opsi)>{{ $opsi }}</option>
                    @endforeach
                </select>
            </label>
        </fieldset>
    @endforeach
    <div class="card stack">
        <p data-ringkasan></p>
        <label class="field">Catatan (opsional)
            <textarea class="input" name="catatan" maxlength="500">{{ old('catatan', $draf['catatan'] ?? '') }}</textarea>
        </label>
        <label class="field">Bukti penerimaan (1–3 JPG/PNG, maksimal 5 MB per foto)
            <input class="input" type="file" accept="image/jpeg,image/png" capture="environment" multiple name="foto[]">
        </label>
        @if (!empty($draf['foto']))
            <p>{{ count($draf['foto']) }} foto tersimpan. Pilih foto baru untuk mengganti semuanya.</p>
        @endif
        <button class="btn btn-primary" @disabled($pengiriman->detail->isEmpty())>Simpan sebagai draf</button>
    </div>
</form>
<script>
    const baris = document.querySelectorAll('[data-dikirim]');
    function perbaruiSelisih() {
        let berbeda = 0;
        for (const item of baris) {
            const input = item.querySelector('[data-jumlah]');
            const badge = item.querySelector('output');
            const selisih = Math.round(input.valueAsNumber * 1000) - Math.round(Number(item.dataset.dikirim) * 1000);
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
