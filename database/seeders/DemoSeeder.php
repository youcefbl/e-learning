<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use RuntimeException;

/** Local demo data. Every demo account uses the password "password". */
class DemoSeeder extends Seeder
{
    public function run(): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('DemoSeeder must not run in production.');
        }

        $accounts = [
            ['admin@demo.test', 'Admin Demo', User::ROLE_ADMIN, 'fr'],
            ['staff@demo.test', 'Amina Bureau', User::ROLE_STAFF, 'ar'],
            ['teacher@demo.test', 'Karim Benali', User::ROLE_TEACHER, 'ar'],
            ['teacher2@demo.test', 'Sarah Haddad', User::ROLE_TEACHER, 'fr'],
            ['student@demo.test', 'Yacine Student', User::ROLE_STUDENT, 'ar'],
            ['etudiant@demo.test', 'Lina Étudiante', User::ROLE_STUDENT, 'fr'],
        ];

        foreach ($accounts as [$email, $name, $role, $locale]) {
            $user = User::query()->updateOrCreate(['email' => $email], [
                'name' => $name,
                'password' => 'password',
                'locale' => $locale,
                'is_active' => true,
            ]);
            $user->forceFill(['email_verified_at' => now()])->save();
            $user->syncRoles([$role]);
        }

        User::factory()->count(40)->create()->each(fn (User $u) => $u->assignRole(User::ROLE_STUDENT));

        $this->call([CourseDemoSeeder::class, LearningDemoSeeder::class]);
    }
}
