<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

// UserSeeder - naga-create sa owner account
// the tinderas are added by the owner in the app (Staff page)

class UserSeeder extends Seeder
{
    public function run(): void
    {
        $email = config('tindatrack.owner_email');
        $password = config('tindatrack.owner_password') ?: Str::password(12, symbols: false);

        User::create([
            'name'      => config('tindatrack.owner_name'),
            'email'     => $email,
            'password'  => $password,
            'role'      => 'owner',
            'is_active' => true,
        ]);

        // shown once, only when it was made here
        if (!config('tindatrack.owner_password')) {
            $this->command?->warn("Owner login: {$email} / {$password}  (change it on the Staff page)");
        }
    }
}
