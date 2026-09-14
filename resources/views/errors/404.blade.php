{{-- Menampilkan halaman error 404 ketika URL yang diminta tidak ditemukan. --}}
@extends('errors.layout')
@section('title', 'Halaman Tidak Ditemukan')
@section('icon', 'search_off')
@section('heading', 'Halaman Tidak Ditemukan')
@section('message', 'Halaman yang Anda cari tidak ada, sudah dipindahkan, atau URL yang diketik salah. Pastikan tautan yang Anda buka masih berlaku.')