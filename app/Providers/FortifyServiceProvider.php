<?php

namespace App\Providers;

use App\Actions\Fortify\CreateNewUser;
use App\Actions\Fortify\ResetUserPassword;
use App\Actions\Fortify\UpdateUserPassword;
use App\Actions\Fortify\UpdateUserProfileInformation;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Laravel\Fortify\Fortify;

/**
 * Fortify supplies the actions and two-factor logic; its routes are off. The
 * app (web and mobile) signs in through /api/v1/auth/* (see AuthController),
 * so the same flow works with cookies and with tokens.
 */
class FortifyServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        Fortify::ignoreRoutes();
    }

    public function boot(): void
    {
        Fortify::createUsersUsing(CreateNewUser::class);
        Fortify::updateUserProfileInformationUsing(UpdateUserProfileInformation::class);
        Fortify::updateUserPasswordsUsing(UpdateUserPassword::class);
        Fortify::resetUserPasswordsUsing(ResetUserPassword::class);

        // Links in emails open the app (/app/...), which mobile apps also claim as deep links.
        ResetPassword::createUrlUsing(fn ($user, string $token) => url('/app/reset-password').'?'.http_build_query([
            'token' => $token,
            'email' => $user->getEmailForPasswordReset(),
        ]));

        VerifyEmail::createUrlUsing(function ($user) {
            $signed = URL::temporarySignedRoute('api.v1.auth.verify-email', now()->addMinutes(60), [
                'id' => $user->getKey(),
                'hash' => sha1($user->getEmailForVerification()),
            ], absolute: false);

            // The app posts the signed path back to the API.
            return url('/app/verify-email').'?'.http_build_query(['url' => $signed]);
        });

        RateLimiter::for('login', function (Request $request) {
            $key = Str::transliterate(Str::lower((string) $request->input('email')).'|'.$request->ip());

            return [Limit::perMinute(5)->by($key), Limit::perMinute(30)->by($request->ip())];
        });

        RateLimiter::for('two-factor', fn (Request $request) => Limit::perMinute(5)->by(
            sha1((string) $request->input('challenge')).'|'.$request->ip()
        ));

        RateLimiter::for('auth-mail', fn (Request $request) => [
            Limit::perMinute(3)->by(Str::lower((string) $request->input('email')).'|'.$request->ip()),
            Limit::perHour(20)->by($request->ip()),
        ]);

        // Signed-in users (cookie or token) are limited per account. Anonymous requests per IP,
        // with a high ceiling: Algerian mobile networks put many users behind one IP (CGNAT).
        RateLimiter::for('api', function (Request $request) {
            $user = $request->user() ?? $request->user('sanctum');

            return $user
                ? Limit::perMinute(240)->by('u'.$user->id)
                : Limit::perMinute(1200)->by('ip'.$request->ip());
        });
    }
}
