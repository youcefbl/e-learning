<?php

namespace App\Providers;

use App\Models\User;
use App\Policies\ActivityPolicy;
use App\Policies\RolePolicy;
use App\Services\Settings\Settings;
use Illuminate\Auth\Events\Login;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use Spatie\Activitylog\Models\Activity;
use Spatie\Permission\Models\Role;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(Settings::class);
        // v1: payments at the school office only. Swap for an online gateway later.
        $this->app->bind(\App\Services\Payments\PaymentGateway::class, \App\Services\Payments\ManualGateway::class);
    }

    public function boot(): void
    {
        // Catch N+1 queries and attribute typos while developing.
        Model::shouldBeStrict(! $this->app->isProduction());

        // Single objects are returned bare; lists use {data, meta}.
        JsonResource::withoutWrapping();

        // The admin role has every permission ("courses.review" style names). Policy
        // rules still apply to other abilities, so an admin can't delete their own account.
        Gate::before(fn (User $user, string $ability) => str_contains($ability, '.') && $user->hasRole(User::ROLE_ADMIN) ? true : null);
        Gate::policy(Role::class, RolePolicy::class);
        Gate::policy(Activity::class, ActivityPolicy::class);
        Gate::policy(\App\Models\Course::class, \App\Policies\CoursePolicy::class);

        // Admin panel sign-ins (the API records its own in LoginFlow).
        Event::listen(Login::class, function (Login $event) {
            if ($event->user instanceof User) {
                $event->user->forceFill(['last_login_at' => now()])->saveQuietly();
            }
        });
    }
}
