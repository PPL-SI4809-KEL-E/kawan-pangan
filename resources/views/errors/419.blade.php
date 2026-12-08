{{-- PSKE-141 · 419 Sesi halaman kedaluwarsa (CSRF token habis) --}}
@extends('errors.layout')

@section('title', 'Sesi Kedaluwarsa')
@section('code', '419')
@section('badge', 'badge-waspada')
@section('label_status', 'Sesi kedaluwarsa')
@section('state_class', 'state-waspada')
@section('ikon', '#i-clock')
@section('heading', 'Sesi halaman sudah kedaluwarsa')
@section('message', 'Halaman ini sudah terlalu lama terbuka. Muat ulang halaman lalu kirim ulang formulir Anda.')
@section('extra_action')
    <a class="btn btn-secondary btn-sm" href="{{ url('/login') }}">Masuk ulang</a>
@endsection
