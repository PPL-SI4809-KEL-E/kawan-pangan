{{-- PSKE-141 · 429 Terlalu banyak percobaan (rate limit) --}}
@extends('errors.layout')

@section('title', 'Terlalu Banyak Percobaan')
@section('code', '429')
@section('badge', 'badge-waspada')
@section('label_status', 'Batas laju')
@section('state_class', 'state-waspada')
@section('ikon', '#i-alert')
@section('heading', 'Terlalu banyak percobaan')
@section('message', 'Permintaan Anda terlalu cepat dalam waktu singkat. Tunggu sebentar lalu coba lagi.')
