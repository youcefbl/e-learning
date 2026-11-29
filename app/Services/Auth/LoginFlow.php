<?php

namespace App\Services\Auth;

use App\Exceptions\ApiError;
use App\Models\SignIn;
use App\Models\User;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Contracts\TwoFactorAuthenticationProvider;
use Laravel\Fortify\Fortify;

/**
 * Sign-in shared by the web app (session cookie) and the mobile apps (bearer token).
 *
 * Step 1 checks email + password. If the account has two-factor on, it returns an
 * encrypted, 5-minute challenge instead of signing in; step 2 sends that challenge
 * with the code. No server session is needed between the steps, so tokens work too.
 */
class LoginFlow
{
    public const MODE_SESSION = 'session';

    public const MODE_TOKEN = 'token';

    public function __construct(protected TwoFactorAuthenticationProvider $twoFactor, protected SignIns $signIns) {}

    public function checkCredentials(string $email, string $password): User
    {
        $user = User::query()->where('email', mb_strtolower(trim($email)))->first();

        if (! $user || ! Hash::check($password, $user->password)) {
            throw ValidationException::withMessages(['email' => __('auth.failed')]);
        }

        if (! $user->is_active) {
            throw new ApiError('account_disabled', __('This account is disabled. Contact the school.'), 403);
        }

        return $user;
    }

    /** @param  array<string, mixed>  $device */
    public function challenge(User $user, string $mode, array $device = [], bool $remember = false): string
    {
        return Crypt::encryptString(json_encode([
            'uid' => $user->getKey(),
            'mode' => $mode,
            'device' => $device,
            'remember' => $remember,
            'exp' => now()->addMinutes(5)->getTimestamp(),
        ]));
    }

    /** @return array{0: User, 1: array<string, mixed>} */
    public function verifyChallenge(string $challenge, ?string $code, ?string $recoveryCode): array
    {
        try {
            $data = json_decode(Crypt::decryptString($challenge), true, flags: JSON_THROW_ON_ERROR);
        } catch (DecryptException|\JsonException) {
            throw new ApiError('challenge_invalid', __('Sign in again.'), 422);
        }

        if (($data['exp'] ?? 0) < now()->getTimestamp()) {
            throw new ApiError('challenge_expired', __('The code took too long. Sign in again.'), 422);
        }

        $user = User::query()->find($data['uid'] ?? 0);
        if (! $user || ! $user->is_active || ! $user->hasEnabledTwoFactorAuthentication()) {
            throw new ApiError('challenge_invalid', __('Sign in again.'), 422);
        }

        if ($recoveryCode) {
            $match = collect($user->recoveryCodes())->first(fn ($c) => hash_equals($c, trim($recoveryCode)));
            if (! $match) {
                throw ValidationException::withMessages(['recovery_code' => __('This recovery code is not valid.')]);
            }
            $user->replaceRecoveryCode($match);
        } elseif (! $code || ! $this->twoFactor->verify(Fortify::currentEncrypter()->decrypt($user->two_factor_secret), preg_replace('/\s+/', '', $code))) {
            throw ValidationException::withMessages(['code' => __('This code is not valid.')]);
        }

        return [$user, $data];
    }

    /**
     * @param  array<string, mixed>  $device
     * @return array<string, mixed> extra response fields (token for mobile)
     */
    public function complete(Request $request, User $user, string $mode, array $device = [], bool $remember = false): array
    {
        // Checked again here: the two-factor step comes after the first check.
        $this->signIns->assertDeviceAllowed($user, $request);
        $user->forceFill(['last_login_at' => now()])->saveQuietly();

        if ($mode === self::MODE_SESSION) {
            if (! $request->hasSession()) {
                throw new ApiError('session_unavailable', __('Cookie sign-in is only for the website. Apps use /auth/token.'), 400);
            }
            // The Login event records the sign-in (RecordWebSignIn) and ends the others for students.
            Auth::guard('web')->login($user, $remember);
            $request->session()->regenerate();

            return [];
        }

        $token = $user->createToken(mb_substr($device['name'] ?? 'App', 0, 100));

        $this->signIns->start($user, $request, SignIn::APP, [
            'personal_access_token_id' => $token->accessToken->getKey(),
            'name' => mb_substr($device['name'] ?? 'App', 0, 100),
            'platform' => $device['platform'] ?? 'web',
            'app_version' => $device['app_version'] ?? null,
        ]);

        return ['token' => $token->plainTextToken, 'token_type' => 'Bearer'];
    }
}
