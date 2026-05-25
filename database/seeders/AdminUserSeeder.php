<?php

namespace Database\Seeders;

use App\Models\AdminUser;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class AdminUserSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        AdminUser::firstOrCreate(
            ['phone' => '13800138000'],
            [
                'name' => '超级管理员',
                'password' => Hash::make('123456'),
                'avatar' => null,
                'status' => 1,
            ]
        );
    }
}
