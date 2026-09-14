{{-- Menampilkan halaman error 503 ketika sistem sedang dalam masa pemeliharaan. --}}
@extends('errors.layout')
@section('title', 'Sedang Pemeliharaan')
@section('icon', 'build')
@section('heading', 'Sistem Sedang Pemeliharaan')
@section('message', 'KlikHadir sedang dalam pemeliharaan singkat untuk peningkatan layanan. Silakan coba buka kembali beberapa saat lagi.')