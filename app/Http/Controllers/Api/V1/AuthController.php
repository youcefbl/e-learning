<?php

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\ApiError;
use App\Http\Controllers\Controller;
use App\Http\Resources\V1\UserResource;
use App\Models\SignIn;
use App\Models\User;
use App\Services\Auth\LoginFlow;
use App\Services\Auth\SignIns;
use App\Services\Security\Turnstile;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Auth\Events\Registered;
use Illuminate\Auth\Events\Verified;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Password;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Contracts\CreatesNewUsers;
use Laravel\Fortify\Contracts\ResetsUserPasswords;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * @tags Auth
 */
class AuthController extends Controller
{
    public function __construct(protected LoginFlow $flow, protected SignIns $signIns) {}

    /**
     * Sign in with a session cookie (website).
     *
     * Call `GET /sanctum/csrf-cookie` first. If two-factor is on, the response is
     * `{two_factor: true, challenge}`; send it to `POST /auth/two-factor`.
     *
     * @unauthenticated
     */
    public function login(Request $request): JsonResponse
    {
        $data = $request->validate([
            'email' => ['required', 'string', 'email'],
            'password' => ['required', 'string'],
            'remember' => ['sometimes', 'boolean'],
        ]);

        return $this->signIn($request, $data, LoginFlow::MODE_SESSION, [], (bool) ($data['remember'] ?? false));
    }

    /**
     * Sign in and get a bearer token (mobile apps).
     *
     * @unauthenticated
     */
    public function token(Request $request): JsonResponse
    {
        $data = $request->validate([
            'email' => ['required', 'string', 'email'],
            'password' => ['required', 'string'],
            'device_name' => ['required', 'string', 'max:100'],
            'platform' => ['required', Rule::in(['ios', 'android', 'web'])],
            'app_version' => ['nullable', 'string', 'max:20'],
        ]);

        return $this->signIn($request, $data, LoginFlow::MODE_TOKEN, [
            'name' => $data['device_name'],
            'platform' => $data['platform'],
            'app_version' => $data['app_version'] ?? null,
        ]);
    }

    /**
     * Second step when two-factor is on: the 6-digit code or a recovery code.
     *
     * @unauthenticated
     */
    public function twoFactor(Request $request): JsonResponse
    {
        $data = $request->validate([
            'challenge' => ['required', 'string'],
            'code' => ['nullable', 'string', 'max:10', 'required_without:recovery_code'],
            'recovery_code' => ['nullable', 'string', 'max:50'],
        ]);

        [$user, $challenge] = $this->flow->verifyChallenge($data['challenge'], $data['code'] ?? null, $data['recovery_code'] ?? null);

        $extra = $this->flow->complete($request, $user, $challenge['mode'], $challenge['device'] ?? [], (bool) ($challenge['remember'] ?? false));

        return response()->json(['user' => new UserResource($user)] + $extra);
    }

    /** @param  array<string, mixed>  $data */
    protected function signIn(Request $request, array $data, string $mode, array $device, bool $remember = false): JsonResponse
    {
        $user = $this->flow->checkCredentials($data['email'], $data['password']);
        // Before the two-factor step, so a refused device is not asked for a code first.
        $this->signIns->assertDeviceAllowed($user, $request);

        if ($user->hasEnabledTwoFactorAuthentication()) {
            return response()->json([
                'two_factor' => true,
                'challenge' => $this->flow->challenge($user, $mode, $device, $remember),
            ]);
        }

        $extra = $this->flow->complete($request, $user, $mode, $device, $remember);

        return response()->json(['two_factor' => false, 'user' => new UserResource($user)] + $extra);
    }

    /**
     * Create a student account.
     *
     * @unauthenticated
     */
    public function register(Request $request, CreatesNewUsers $creator, Turnstile $turnstile): JsonResponse
    {
        if (! setting('registration.open')) {
            throw new ApiError('registration_closed', __('Accounts are created by the school. Contact us to join.'), 403);
        }

        // Bot check (decision 61), off until the Turnstile keys are set.
        $turnstile->verify($request, 'register');

        $mode = $request->input('mode', LoginFlow::MODE_SESSION);
        $request->validate([
            'mode' => ['sometimes', Rule::in([LoginFlow::MODE_SESSION, LoginFlow::MODE_TOKEN])],
            'device_name' => ['required_if:mode,token', 'nullable', 'string', 'max:100'],
            'platform' => ['required_if:mode,token', 'nullable', Rule::in(['ios', 'android', 'web'])],
        ]);

        $user = $creator->create($request->only('name', 'email', 'phone', 'locale', 'password', 'password_confirmation'));
        event(new Registered($user));

        $extra = $this->flow->complete($request, $user, $mode, [
            'name' => $request->input('device_name'),
            'platform' => $request->input('platform'),
            'app_version' => $request->input('app_version'),
        ]);

        return response()->json(['user' => new UserResource($user->fresh())] + $extra, 201);
    }

    /**
     * Who is signed in, if anyone. Always 200, so the app can check without an error.
     *
     * When this device's sign-in was ended (the account signed in elsewhere, or was signed out
     * from another device), `user` is null and `signed_out` says why, for the sign-in screen.
     *
     * @unauthenticated
     */
    public function session(Request $request): JsonResponse
    {
        $user = $request->user('sanctum');
        $reason = null;

        if ($user?->is_active) {
            $reason = $this->signIns->verify($request, $user);
        } elseif (! $user) {
            $reason = $this->signIns->endedTokenReason($request->bearerToken());
        }

        return response()->json([
            'user' => $user?->is_active && ! $reason ? new UserResource($user) : null,
            /** @var array{code: string, message: string}|null */
            'signed_out' => $reason ? $this->signIns->signedOutError($reason) : null,
        ])->header('Cache-Control', 'no-store');
    }

    /** Sign out: ends the session, or revokes the token used for this request. */
    public function logout(Request $request): Response
    {
        $token = $request->user()->currentAccessToken();
        if ($signIn = $this->signIns->current($request)) {
            $this->signIns->end($signIn, SignIn::SIGNED_OUT);
        }

        if ($token instanceof PersonalAccessToken) {
            $token->delete();
        } else {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }

        return response()->noContent();
    }

    /**
     * Send a password reset link. Always answers 202 so emails can't be probed.
     *
     * @unauthenticated
     */
    public function forgotPassword(Request $request, Turnstile $turnstile): JsonResponse
    {
        $request->validate(['email' => ['required', 'email']]);
        $turnstile->verify($request, 'forgot_password');

        Password::broker()->sendResetLink(['email' => mb_strtolower($request->string('email'))]);

        return response()->json(['message' => __('If this email has an account, a reset link is on its way.')], 202);
    }

    /** @unauthenticated */
    public function resetPassword(Request $request, ResetsUserPasswords $resetter): JsonResponse
    {
        $request->validate([
            'token' => ['required', 'string'],
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        $status = Password::broker()->reset(
            $request->only('email', 'password', 'password_confirmation', 'token'),
            function (User $user) use ($request, $resetter) {
                $resetter->reset($user, $request->only('password', 'password_confirmation'));
                // Signing out everywhere: a reset usually means the password leaked.
                $this->signIns->endAll($user, SignIn::PASSWORD_RESET);
                $user->tokens()->delete();
                event(new PasswordReset($user));
            },
        );

        if ($status !== Password::PASSWORD_RESET) {
            throw ValidationException::withMessages(['email' => __($status)]);
        }

        return response()->json(['message' => __($status)]);
    }

    /**
     * Confirm the email address with the signed link from the email.
     *
     * The app receives `/app/verify-email?url=...` and posts that signed path here.
     *
     * @unauthenticated
     */
    public function verifyEmail(Request $request, int $id, string $hash): JsonResponse
    {
        if (! $request->hasValidSignature(absolute: false)) {
            throw new ApiError('link_invalid', __('This link is invalid or has expired.'), 403);
        }

        $user = User::query()->findOrFail($id);
        if (! hash_equals(sha1($user->getEmailForVerification()), $hash)) {
            throw new ApiError('link_invalid', __('This link is invalid or has expired.'), 403);
        }

        if (! $user->hasVerifiedEmail() && $user->markEmailAsVerified()) {
            event(new Verified($user));
        }

        return response()->json(['message' => __('Email confirmed.'), 'verified' => true]);
    }

    public function resendVerification(Request $request): JsonResponse
    {
        if (! $request->user()->hasVerifiedEmail()) {
            $request->user()->sendEmailVerificationNotification();
        }

        return response()->json(['message' => __('A new link is on its way.')], 202);
    }
}
