<?php

namespace Database\Seeders;

use App\Models\User;
use App\Repository\UserRepository;
use App\Service\PhotoService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;
use RuntimeException;

/** The super admin for developing. The password is SEED_ADMIN_PASSWORD in .env, and is saved as a hash. */
class AdminSeeder extends Seeder
{
    public function run(UserRepository $users, PhotoService $photos): void
    {
        if (app()->environment('production')) {
            throw new RuntimeException('This account is not for the live website. Use "php artisan admin:create" there.');
        }
        if (User::where('login_id', 'admin')->exists()) {
            return;
        }

        $password = config('elms.seed_admin_password') ?: Str::password(16, symbols: false);
        $admin = $users->create([
            'role' => 'super_admin', 'first_name' => 'Prince', 'last_name' => 'Sestoso', 'email' => 'prince.sestoso@enj.example',
            'login_id' => 'admin', 'password' => $password,
        ]);
        $photos->change($admin, file_get_contents(__DIR__.'/photos/admin.webp'));

        $this->command?->info("Administrator: User ID \"admin\", password \"{$password}\"");
    }
}
