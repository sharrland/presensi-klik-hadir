{{-- Menampilkan halaman error 419 (sesi kedaluwarsa) untuk pengguna yang halamannya terbuka terlalu lama. --}}
@extends('errors.layout')
@section('title', 'Sesi Berakhir')
@section('icon', 'schedule')
@section('heading', 'Sesi Anda Sudah Berakhir')
@section('message', 'Halaman ini terbuka terlalu lama sehingga sesi Anda kedaluwarsa. Data yang belum disimpan mungkin hilang - silakan masuk kembali dan coba lagi.')