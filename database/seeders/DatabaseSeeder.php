<?php

namespace Database\Seeders;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     *
     * Production gets only the first administrator, and only when
     * ADMIN_EMAIL / ADMIN_PASSWORD are provided. Demo members are seeded in
     * local development only.
     */
    public function run(): void
    {
        $this->seedAdministrator();

        if (app()->environment('local')) {
            $this->call(DemoDataSeeder::class);
        }
    }

    private function seedAdministrator(): void
    {
        $email = config('facematch.admin.email') ?? (app()->environment('local') ? 'admin@facematch.test' : null);
        $password = config('facematch.admin.password') ?? (app()->environment('local') ? 'password' : null);

        if (blank($email) || blank($password)) {
            $this->command?->warn('Skipping administrator: set ADMIN_EMAIL and ADMIN_PASSWORD to create one.');

            return;
        }

        $admin = User::query()->firstOrNew(['email' => Str::lower((string) $email)]);
        $admin->forceFill([
            'name' => $admin->name ?? 'Administrator',
            'password' => $admin->exists ? $admin->password : Hash::make((string) $password),
            'email_verified_at' => $admin->email_verified_at ?? now(),
            'role' => UserRole::Administrator,
        ])->save();

        $this->command?->info("Administrator: {$admin->email}");
    }
}
