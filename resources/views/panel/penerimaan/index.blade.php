@extends('layouts.panel')
@section('title', 'Penerimaan bantuan')
@section('content')
<h1>Penerimaan bantuan</h1>
<section class="card stack">
    @forelse ($pengiriman as $kiriman)
        <span>{{ $kiriman->no_resi }}</span>
    @empty
        <p>Belum ada pengiriman yang tiba di wilayah Anda.</p>
    @endforelse
</section>
@include('admin.partials.pagination', ['paginator' => $pengiriman, 'label' => 'pengiriman'])
@endsection
