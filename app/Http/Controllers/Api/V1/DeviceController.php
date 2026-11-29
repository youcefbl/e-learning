<?php

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\ApiError;
use App\Http\Controllers\Controller;
use App\Models\SignIn;
use App\Services\Auth\SignIns;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Where this account is signed in: website sessions and apps.
 *
 * @tags Account
 */
class DeviceController extends Controller
{
    public function __construct(protected SignIns $signIns) {}

    /**
     * Current sign-ins, most recently used first. `device_limit` is set for accounts limited to
     * one sign-in at a time (students): how many new devices were used in 30 days, out of how many.
     */
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $current = $this->signIns->current($request);

        return response()->json([
            'data' => SignIn::query()->active()->where('user_id', $user->id)->latest('last_seen_at')->get()->map(fn (SignIn $s) => [
                'id' => $s->id,
                'kind' => $s->kind,
                'name' => $s->name ?? __('Browser'),
                'platform' => $s->platform,
                'app_version' => $s->app_version,
                'signed_in_at' => $s->created_at?->toIso8601String(),
                'last_used_at' => $s->last_seen_at?->toIso8601String(),
                'current' => $current?->id === $s->id,
            ]),
            'one_sign_in' => $this->signIns->isLimited($user),
            'device_limit' => $this->signIns->isLimited($user) && $this->signIns->deviceLimit() > 0
                ? ['used' => $this->signIns->newDevicesCount($user), 'max' => $this->signIns->deviceLimit()]
                : null,
        ]);
    }

    /** The app reports its push token, version and language after sign-in and on change. */
    public function updateCurrent(Request $request): JsonResponse
    {
        $data = $request->validate([
            'push_token' => ['nullable', 'string', 'max:255'],
            'app_version' => ['nullable', 'string', 'max:20'],
            'locale' => ['nullable', 'string', 'max:5'],
        ]);

        $signIn = $this->signIns->current($request)
            ?? throw new ApiError('sign_in_required', __('This device has no current sign-in.'), 400);
        $signIn->fill($data + ['last_seen_at' => now()])->save();

        return response()->json(['id' => $signIn->id]);
    }

    /** Sign a device out. */
    public function destroy(Request $request, int $device): Response
    {
        $signIn = SignIn::query()->active()->where('user_id', $request->user()->id)->findOrFail($device);
        $this->signIns->end($signIn, SignIn::REVOKED);

        return response()->noContent();
    }

    /** Sign out every other device, keeping this one. */
    public function signOutOthers(Request $request): JsonResponse
    {
        $count = $this->signIns->endAll($request->user(), SignIn::REVOKED, except: $this->signIns->current($request)?->id);

        return response()->json(['signed_out' => $count]);
    }
}
