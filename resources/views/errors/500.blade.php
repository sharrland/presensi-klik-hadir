{{-- Menampilkan halaman error 500 ketika terjadi kesalahan tak terduga di sisi server. --}}
@extends('errors.layout')
@section('title', 'Terjadi Kesalahan Server')
@section('icon', 'error')
@section('heading', 'Terjadi Kesalahan Server')
@section('message', 'Maaf, ada masalah di sistem kami saat memproses permintaan Anda. Tim kami akan segera menindaklanjuti. Silakan coba lagi beberapa saat lagi.')