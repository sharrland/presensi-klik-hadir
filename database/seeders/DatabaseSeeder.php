<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

/**
 * Seeds akun admin saja.
 *
 * PERINGATAN KEAMANAN: akun admin/admin123 yang dibuat di sini HANYA untuk
 * demo/pengembangan lokal. 
 * segera mengganti passwordnya lewat menu Profil > Ganti
 */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        User::create([
            'nama' => 'Admin',
            'username' => 'admin',
            'email' => 'admin@klikhadir.com',
            'password' => Hash::make('admin123'),
            'role' => 'admin',
            'status' => 'aktif',
        ]);

        $this->command->info('Seeding selesai. Login: admin/admin123 (Admin).');
        $this->command->warn('PERINGATAN: password di atas adalah password demo. Segera ganti lewat menu Profil > Ganti Password sebelum aplikasi dipakai sungguhan / di-deploy ke produksi.');
    }
}