<?php

namespace Database\Seeders;

use App\Events\MessageSent;
use App\Models\ClassGroup;
use App\Models\Conversation;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\HostingAccount;
use App\Models\LiveClass;
use App\Models\Plan;
use App\Models\SubscriptionRequest;
use App\Models\User;
use App\Services\Learning\Progress;
use App\Services\Live\Providers\FakeProvider;
use App\Services\Messaging\Messaging;
use App\Services\Subscriptions\Subscriptions;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;

/** Plans (decision B in docs/DECISIONS.md), subscriptions, groups, enrollments and some progress. */
class LearningDemoSeeder extends Seeder
{
    public function run(): void
    {
        $plans = [
            Plan::query()->create(['name' => ['ar' => 'شهري', 'fr' => 'Mensuel', 'en' => 'Monthly'], 'description' => ['ar' => 'كل الدورات والحصص المباشرة.', 'fr' => 'Tous les cours et les classes en direct.', 'en' => 'All courses and live classes.'], 'price' => 2500, 'duration_months' => 1, 'sort' => 1]),
            Plan::query()->create(['name' => ['ar' => 'فصلي', 'fr' => 'Trimestriel', 'en' => 'Quarterly'], 'description' => ['ar' => 'ثلاثة أشهر بسعر أفضل.', 'fr' => 'Trois mois à meilleur prix.', 'en' => 'Three months at a better price.'], 'price' => 6500, 'duration_months' => 3, 'sort' => 2]),
            Plan::query()->create(['name' => ['ar' => 'سنوي', 'fr' => 'Annuel', 'en' => 'Yearly'], 'description' => ['ar' => 'السنة الدراسية كاملة.', 'fr' => "Toute l'année scolaire.", 'en' => 'The whole school year.'], 'price' => 22000, 'duration_months' => 12, 'sort' => 3]),
        ];

        $staff = User::query()->where('email', 'staff@demo.test')->first();
        $service = app(Subscriptions::class);
        $courses = Course::query()->published()->orderBy('id')->get();

        // Groups for the first two courses.
        $groups = $courses->take(2)->map(fn (Course $c, $i) => ClassGroup::query()->create([
            'course_id' => $c->id,
            'teacher_id' => $c->owner_id,
            'name' => $i === 0 ? 'Groupe A — samedi' : 'Groupe B — mardi',
            'starts_on' => now()->subMonth()->toDateString(),
            'capacity' => 30,
        ]));

        // A "Test" meeting account so live classes work without Zoom/Google credentials.
        $account = HostingAccount::query()->create([
            'provider' => 'fake', 'label' => 'Compte de test', 'capacity' => 100, 'is_default' => true,
            'status' => 'connected', 'credentials' => [],
        ]);
        foreach ($groups as $group) {
            foreach ([[-2, 14], [0, null], [1, 10], [3, 16]] as $n => [$days, $hour]) {
                $start = $hour === null ? now()->addMinutes(10)->startOfMinute() : now(config('taalim.default_timezone'))->addDays($days)->setTime($hour, 0)->utc();
                $id = Str::lower(Str::random(10));
                LiveClass::query()->create([
                    'course_id' => $group->course_id, 'class_group_id' => $group->id, 'teacher_id' => $group->teacher_id,
                    'hosting_account_id' => $account->id, 'provider' => 'fake',
                    'title' => ['Révision', 'Séance de questions', 'Cours en direct', 'Exercices corrigés'][$n].' — '.$group->name,
                    'starts_at' => $start, 'duration_minutes' => 60, 'status' => 'scheduled', 'sync_state' => 'synced',
                    'provider_meeting_id' => $id, 'join_url' => FakeProvider::url($id), 'host_url' => FakeProvider::url($id, host: true),
                ]);
            }
        }

        $students = User::query()->role(User::ROLE_STUDENT)->orderBy('id')->get();
        foreach ($students as $i => $student) {
            // About 2/3 of students have a current subscription; a few lapsed; some never paid.
            if ($i % 3 === 2) {
                if ($i % 2) {
                    SubscriptionRequest::query()->create(['user_id' => $student->id, 'plan_id' => $plans[$i % 3]->id]);
                }

                continue;
            }

            $sub = $service->create($student, $plans[$i % 2], $staff);
            $this->travelBack(fn () => $service->recordPayment($sub, ['amount' => $plans[$i % 2]->price, 'method' => $i % 4 ? 'cash' : 'transfer'], $staff), $i % 5 === 4 ? 40 : 10);
            if ($i % 5 === 4) {
                $service->expireLapsed();

                continue;
            }

            $group = $groups[$i % 2] ?? null;
            foreach ($courses->take(1 + $i % 3) as $j => $course) {
                Enrollment::query()->create([
                    'user_id' => $student->id,
                    'course_id' => $course->id,
                    'class_group_id' => $j === 0 && $group?->course_id === $course->id ? $group->id : null,
                    'enrolled_by' => $staff?->id,
                ]);
                foreach ($course->lessons()->orderBy('sort')->take(($i + $j) % 5)->get() as $lesson) {
                    app(Progress::class)->record($student, $lesson, 120, true);
                }
            }
        }

        $this->messages($groups);
    }

    /** A few messages so the chats aren't empty. */
    protected function messages(Collection $groups): void
    {
        $messaging = app(Messaging::class);
        Event::fake([MessageSent::class]);
        foreach ($groups as $group) {
            $conversation = Conversation::query()->firstOrCreate(['class_group_id' => $group->id], ['type' => 'group']);
            $teacher = User::query()->find($group->teacher_id);
            $students = User::query()->whereIn('id', $group->enrollments()->pluck('user_id'))->take(2)->get();
            $lines = [[$teacher, 'Bonjour à tous ! Les exercices du chapitre 1 sont en ligne.'], [$students[0] ?? $teacher, 'Merci monsieur, on les corrige samedi ?'], [$teacher, 'Oui, pendant la classe en direct.'], [$students[1] ?? $teacher, 'شكرًا أستاذ 👍']];
            foreach ($lines as [$user, $body]) {
                $messaging->send($user, $conversation, (string) Str::uuid(), $body);
            }
        }
        $student = User::query()->where('email', 'student@demo.test')->first();
        if ($student) {
            $support = $messaging->supportFor($student);
            $messaging->send($student, $support, (string) Str::uuid(), 'Bonjour, est-ce que je peux payer par virement ?');
        }
    }

    /** Run as if it were $days ago (payments recorded in the past). */
    protected function travelBack(callable $fn, int $days): void
    {
        Carbon::setTestNow(now()->subDays($days));
        CarbonImmutable::setTestNow(CarbonImmutable::now()->subDays($days));
        try {
            $fn();
        } finally {
            Carbon::setTestNow();
            CarbonImmutable::setTestNow();
        }
    }
}
