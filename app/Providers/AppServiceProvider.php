<?php

namespace App\Providers;

use App\Models\Course;
use App\Models\User;
use App\Notifications\Channels\PushChannel;
use App\Policies\ActivityPolicy;
use App\Policies\CoursePolicy;
use App\Policies\RolePolicy;
use App\Services\Payments\ManualGateway;
use App\Services\Payments\PaymentGateway;
use App\Services\Push\LogPushSender;
use App\Services\Push\PushSender;
use App\Services\Settings\Settings;
use Illuminate\Auth\Events\Login;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\ServiceProvider;
use Spatie\Activitylog\Models\Activity;
use Spatie\Permission\Models\Role;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(Settings::class);
        // v1: payments at the school office only. Swap for an online gateway later.
        $this->app->bind(PaymentGateway::class, ManualGateway::class);
        // v1: push notifications are only logged (no mobile app yet).
        $this->app->bind(PushSender::class, LogPushSender::class);
    }

    public function boot(): void
    {
        $proxies = config('taalim.trusted_proxies');
        TrustProxies::at($proxies === ['*'] ? '*' : $proxies);

        // Catch N+1 queries and attribute typos while developing.
        Model::shouldBeStrict(! $this->app->isProduction());

        // Single objects are returned bare; lists use {data, meta}.
        JsonResource::withoutWrapping();

        // The admin role has every permission ("courses.review" style names). Policy
        // rules still apply to other abilities, so an admin can't delete their own account.
        Gate::before(fn (User $user, string $ability) => str_contains($ability, '.') && $user->hasRole(User::ROLE_ADMIN) ? true : null);
        Gate::policy(Role::class, RolePolicy::class);
        // API docs (/docs/api): open locally, admins only elsewhere.
        Gate::define('viewApiDocs', fn (?User $user) => app()->isLocal() || $user?->isAdmin());
        Gate::policy(Activity::class, ActivityPolicy::class);
        Gate::policy(Course::class, CoursePolicy::class);

        Notification::extend('push', fn ($app) => $app->make(PushChannel::class));

        // Admin panel sign-ins (the API records its own in LoginFlow).
        Event::listen(Login::class, function (Login $event) {
            if ($event->user instanceof User) {
                $event->user->forceFill(['last_login_at' => now()])->saveQuietly();
            }
        });
    }
}
