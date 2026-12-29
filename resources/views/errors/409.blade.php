{{-- PSKE-167 · 409 Status data sudah berubah --}}
@extends('errors.layout')

@section('title', 'Status Sudah Berubah')
@section('code', '409')
@section('badge', 'badge-info')
@section('label_status', 'Sudah berubah')
@section('state_class', 'state-info')
@section('ikon', '#i-map')
@section('heading', 'Data ini sudah diproses')
@section('message', $exception->getMessage() ?: 'Muat ulang daftar untuk melihat status terbaru.')
