{{-- PSKE-141 · 500 Gangguan server --}}
@extends('errors.layout')

@section('title', 'Gangguan Server')
@section('code', '500')
@section('badge', 'badge-kritis')
@section('label_status', 'Gangguan sistem')
@section('state_class', 'state-kritis')
@section('ikon', '#i-alert')
@section('heading', 'Terjadi gangguan di server')
@section('message', 'Permintaan belum dapat diproses saat ini. Coba muat ulang beberapa saat lagi atau kembali ke beranda.')
