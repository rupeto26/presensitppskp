@extends('layout')
@section('title', 'Permintaan gagal')
@section('page-icon', 'info')
@section('content')
    <p class="notice error" role="alert">{{ $message }}</p>
    <div><a class="button" href="{{ $returnUrl ?? url('/') }}">{{ $returnLabel ?? 'Kembali ke halaman utama' }}</a></div>
@endsection
