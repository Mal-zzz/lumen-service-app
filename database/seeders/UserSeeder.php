<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use App\Models\User;

class UserSeeder extends Seeder
{
    /**
     * Run the database seeds.
     * Membuat 3 user dengan role berbeda: admin, editor, reader.
     */
    public function run()
    {
        $users = [
            ['name' => 'Admin',  'email' => 'admin@example.com',  'password' => 'admin123',  'role' => 'admin'],
            ['name' => 'Editor', 'email' => 'editor@example.com', 'password' => 'editor123', 'role' => 'editor'],
            ['name' => 'Reader', 'email' => 'reader@example.com', 'password' => 'reader123', 'role' => 'reader'],
        ];

        foreach ($users as $data) {
            $user = User::where('email', $data['email'])->first() ?: new User;
            $user->name = $data['name'];
            $user->email = $data['email'];
            $user->password = app('hash')->make($data['password']);
            $user->role = $data['role'];
            $user->save();
        }
    }
}
