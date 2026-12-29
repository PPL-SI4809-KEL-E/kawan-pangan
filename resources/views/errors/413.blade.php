{{-- PSKE-167 · 413 Total unggahan melebihi batas server --}}
@extends('errors.layout')

@section('title', 'Berkas Terlalu Besar')
@section('code', '413')
@section('badge', 'badge-waspada')
@section('label_status', 'Berkas terlalu besar')
@section('state_class', 'state-waspada')
@section('ikon', '#i-file')
@section('heading', 'Unggahan terlalu besar')
@section('message', 'Total berkas dalam satu kali kirim melebihi batas '.\App\Support\BatasUnggahan::LABEL.'. Kembali, lalu pilih berkas yang lebih kecil atau lebih sedikit.')
