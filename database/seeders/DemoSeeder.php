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

        // Plain loop (no Faker): the seeder also runs on staging copies built without dev packages.
        $first = ['Amine', 'Sara', 'Yasmine', 'Mehdi', 'Nour', 'Rayan', 'Ines', 'Walid', 'Lina', 'Karim', 'Meriem', 'Anis', 'Imane', 'Sofiane', 'Hiba', 'Bilal', 'Asma', 'Riad', 'Chaima', 'Islam'];
        $last = ['Benali', 'Haddad', 'Bouzid', 'Cherif', 'Mansouri', 'Belkacem', 'Saidi', 'Khelifi'];
        foreach (range(1, 40) as $i) {
            $student = User::query()->updateOrCreate(['email' => "eleve{$i}@demo.test"], [
                'name' => $first[$i % count($first)].' '.$last[$i % count($last)],
                'password' => 'password',
                'locale' => $i % 3 === 0 ? 'fr' : 'ar',
            ]);
            $student->forceFill(['email_verified_at' => now()])->save();
            $student->syncRoles([User::ROLE_STUDENT]);
        }

        $this->call([CourseDemoSeeder::class, LearningDemoSeeder::class]);
    }
}
