<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\V1\UserResource;
use App\Models\SignIn;
use App\Services\Auth\SignIns;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;
use Laravel\Fortify\Contracts\UpdatesUserPasswords;
use Laravel\Fortify\Contracts\UpdatesUserProfileInformation;

/**
 * @tags Account
 */
class MeController extends Controller
{
    /** The signed-in user. */
    public function show(Request $request): UserResource
    {
        return new UserResource($request->user());
    }

    /** Update name, email, phone, language or time zone. A new email must be confirmed again. */
    public function update(Request $request, UpdatesUserProfileInformation $updater): UserResource
    {
        $user = $request->user();
        $data = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'email' => ['sometimes', 'required', 'email', 'max:255'],
            'phone' => ['sometimes', 'nullable', 'string', 'max:30'],
            'locale' => ['sometimes', Rule::in(array_keys(config('taalim.locales')))],
            'timezone' => ['sometimes', 'timezone:all'],
        ]);

        if (isset($data['name']) || isset($data['email'])) {
            $updater->update($user, [
                'name' => $data['name'] ?? $user->name,
                'email' => mb_strtolower($data['email'] ?? $user->email),
            ]);
        }

        $user->fill(collect($data)->only('phone', 'locale', 'timezone')->all())->save();

        return new UserResource($user->fresh());
    }

    public function password(Request $request, UpdatesUserPasswords $updater): Response
    {
        $updater->update($request->user(), $request->only('current_password', 'password', 'password_confirmation'));

        // Other devices sign in again; the current one stays signed in.
        $signIns = app(SignIns::class);
        $signIns->endAll($request->user(), SignIn::REVOKED, except: $signIns->current($request)?->id);
        $current = $request->user()->currentAccessToken();
        $request->user()->tokens()->when(
            $current && method_exists($current, 'getKey'),
            fn ($q) => $q->whereKeyNot($current->getKey()),
        )->delete();

        return response()->noContent();
    }
}
