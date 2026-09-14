{{-- Menampilkan halaman error 429 ketika pengguna melakukan terlalu banyak percobaan (mis. login) dalam waktu singkat. --}}
@extends('errors.layout')
@section('title', 'Terlalu Banyak Percobaan')
@section('icon', 'hourglass_top')
@section('heading', 'Terlalu Banyak Percobaan')
@section('message', 'Anda telah mencoba terlalu sering dalam waktu singkat (misalnya mencoba login berkali-kali). Untuk keamanan, sistem membatasi percobaan ini sementara.')
{{-- Menampilkan pesan tambahan berupa estimasi waktu tunggu sebelum percobaan berikutnya. --}}
@section('extra')
    <p class="text-caption text-on-surface-variant bg-surface-container-low rounded-lg py-2.5 px-4">
        Silakan tunggu sekitar 1 menit, lalu coba lagi.
    </p>
@endsection