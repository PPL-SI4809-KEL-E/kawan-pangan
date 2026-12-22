{{-- PSKE-141 · 403 Akses ditolak (acuan PSKE-65: jangan bocorkan nama/isi data wilayah lain) --}}
@extends('errors.layout')

@section('title', 'Akses Ditolak')
@section('code', '403')
@section('badge', 'badge-kritis')
@section('label_status', 'Akses ditolak')
@section('state_class', 'state-kritis')
@section('ikon', '#i-lock')
@section('heading', 'Halaman ini di luar penugasan Anda')
@section('message', 'Anda hanya bisa membuka data wilayah atau instansi yang ditugaskan kepada Anda.')
