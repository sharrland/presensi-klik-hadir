{{-- Menampilkan halaman error 403 (akses ditolak) ketika role pengguna tidak diizinkan membuka halaman terkait. --}}
@extends('errors.layout')
@section('title', 'Akses Ditolak')
@section('icon', 'lock')
@section('heading', 'Anda Tidak Punya Akses')
@section('message', 'Halaman ini khusus untuk peran tertentu (misalnya Admin) dan akun Anda saat ini tidak memiliki izin untuk membukanya. Hubungi admin jika Anda merasa ini keliru.')