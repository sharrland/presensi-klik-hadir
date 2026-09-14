{{-- Menampilkan pesan notifikasi ketika session toast tersedia. --}}
@if(session('toast'))
<script>document.addEventListener('DOMContentLoaded', () => showToast(@json(session('toast')['type']), @json(session('toast')['message'])));</script>
@endif

{{-- Menampilkan pesan error ketika validasi input gagal. --}}
@if($errors->any())
<script>document.addEventListener('DOMContentLoaded', () => showToast('error', @json($errors->first())));</script>
@endif