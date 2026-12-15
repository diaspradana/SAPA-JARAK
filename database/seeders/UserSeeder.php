<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use App\Models\User;
use App\Models\Hamlet;
use Illuminate\Support\Facades\Hash;

class UserSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        if (!app()->environment(['local', 'testing'])) {
            return;
        }

        $kls = Hamlet::where('code', 'KLS')->first();
        $jl  = Hamlet::where('code', 'JL')->first();
        $jk  = Hamlet::where('code', 'JK')->first();
        $sg  = Hamlet::where('code', 'SG')->first();
        $sb  = Hamlet::where('code', 'SB')->first();

        $users = [
            // Admin Desa
            [
                'name' => 'Admin Desa SAPA-JARAK',
                'email' => 'admin@jarak-kediri.desa.id',
                'phone' => '081234567000',
                'password' => Hash::make('password'),
                'role' => 'admin',
                'hamlet_id' => null,
            ],
            // Admin Desa roles can use individual names but share one permission role.
            [
                'name' => 'Bpk. Ahmad Fauzi (Kasi Kesra)',
                'email' => 'kesra@jarak-kediri.desa.id',
                'phone' => '081234567001',
                'password' => Hash::make('password'),
                'role' => 'admin',
                'hamlet_id' => null,
            ],
            [
                'name' => 'Bpk. Hendro Siswanto (Sekretaris Desa)',
                'email' => 'sekdes@jarak-kediri.desa.id',
                'phone' => '081234567002',
                'password' => Hash::make('password'),
                'role' => 'admin',
                'hamlet_id' => null,
            ],
            [
                'name' => 'Bpk. Drs. H. Supriyadi (Kepala Desa Jarak)',
                'email' => 'kades@jarak-kediri.desa.id',
                'phone' => '081234567003',
                'password' => Hash::make('password'),
                'role' => 'admin',
                'hamlet_id' => null,
            ],
            // 4 Kepala Dusun (Kasun) Resmi
            [
                'name' => 'Putro Dwi S. (Kasun Jarak Lor)',
                'email' => 'kasun.jaraklor@jarak-kediri.desa.id',
                'phone' => '081234567801',
                'password' => Hash::make('123456'),
                'role' => 'kasun',
                'hamlet_id' => $jl?->id,
            ],
            [
                'name' => 'Miftahudin (Kasun Sagi)',
                'email' => 'kasun.sagi@jarak-kediri.desa.id',
                'phone' => '081234567804',
                'password' => Hash::make('123456'),
                'role' => 'kasun',
                'hamlet_id' => $sg?->id,
            ],
            [
                'name' => 'SeptianYoga P. (Kasun Kalasan Timur)',
                'email' => 'kasun.kalasantimur@jarak-kediri.desa.id',
                'phone' => '081234567803',
                'password' => Hash::make('123456'),
                'role' => 'kasun',
                'hamlet_id' => $kls?->id,
            ],
            [
                'name' => 'Rindi Egawanto (Kasun Kalasan Barat)',
                'email' => 'kasun.kalasanbarat@jarak-kediri.desa.id',
                'phone' => '081234567805',
                'password' => Hash::make('123456'),
                'role' => 'kasun',
                'hamlet_id' => $sb?->id,
            ],
            [
                'name' => 'Bpk. Budi Santoso (Kasun Jarak Kidul)',
                'email' => 'kasun.jarakkidul@jarak-kediri.desa.id',
                'phone' => '081234567802',
                'password' => Hash::make('123456'),
                'role' => 'kasun',
                'hamlet_id' => $jk?->id,
            ],
            // Warga / Masyarakat Demo
            [
                'name' => 'Danang Prasetyo (Warga)',
                'email' => 'warga@jarak-kediri.desa.id',
                'phone' => '081399881234',
                'password' => Hash::make('password'),
                'role' => 'public',
                'hamlet_id' => $kls?->id,
            ],
        ];

        foreach ($users as $u) {
            $u['status'] = 'active';
            $role = $u['role'];
            unset($u['role']);
            $user = User::firstOrNew(['phone' => $u['phone']]);
            $user->fill($u);
            $user->role = $role;
            $user->save();
        }
    }
}
