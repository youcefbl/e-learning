<?php

namespace App\Console\Commands;

use App\Models\ClassGroup;
use App\Models\Conversation;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Plan;
use App\Models\User;
use App\Services\Subscriptions\Subscriptions;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Notification;

#[Signature('taalim:loadtest-seed {--users=1000} {--output=loadtest/tokens.json}')]
#[Description('Create subscribed test students with API tokens for the k6 load test (not in production)')]
class LoadtestSeed extends Command
{
    public function handle(Subscriptions $subscriptions): int
    {
        if (app()->isProduction()) {
            $this->error('Refusing to create load-test users in production.');

            return self::FAILURE;
        }
        Notification::fake();

        $course = Course::query()->published()->with('lessons')->orderBy('id')->firstOrFail();
        $group = ClassGroup::query()->firstOrCreate(['course_id' => $course->id, 'name' => 'Load test'], ['capacity' => null]);
        $conversation = Conversation::query()->firstOrCreate(['class_group_id' => $group->id], ['type' => 'group']);
        $plan = Plan::query()->where('is_active', true)->orderBy('price')->firstOrFail();

        $rows = [];
        $bar = $this->output->createProgressBar((int) $this->option('users'));
        for ($i = 1; $i <= (int) $this->option('users'); $i++) {
            $user = User::query()->firstOrCreate(['email' => "load{$i}@loadtest.invalid"], ['name' => "Load {$i}", 'password' => 'password', 'locale' => ['ar', 'fr'][$i % 2]]);
            $user->forceFill(['email_verified_at' => now()])->save();
            $user->syncRoles([User::ROLE_STUDENT]);
            if (! $user->currentSubscription()) {
                $subscriptions->recordPayment($subscriptions->create($user, $plan), ['amount' => $plan->price, 'method' => 'cash']);
            }
            Enrollment::query()->updateOrCreate(['user_id' => $user->id, 'course_id' => $course->id], ['class_group_id' => $group->id, 'source' => 'subscription', 'status' => 'active']);
            $user->tokens()->where('name', 'loadtest')->delete();
            $rows[] = ['token' => $user->createToken('loadtest')->plainTextToken, 'locale' => $user->locale];
            $bar->advance();
        }
        $bar->finish();

        file_put_contents(base_path($this->option('output')), json_encode([
            'course_slug' => $course->slug,
            'lessons' => $course->lessons->pluck('id')->values(),
            'conversation' => $conversation->id,
            'users' => $rows,
        ]));
        $this->newLine();
        $this->info('Wrote '.count($rows).' tokens to '.$this->option('output'));

        return self::SUCCESS;
    }
}
