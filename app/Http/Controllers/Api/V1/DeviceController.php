<?php

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\ApiError;
use App\Http\Controllers\Controller;
use App\Models\Device;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * Phones and apps signed in to this account.
 *
 * @tags Account
 */
class DeviceController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $currentId = $this->currentTokenId($request);

        return response()->json([
            'data' => $request->user()->devices()->latest('last_used_at')->get()->map(fn (Device $d) => [
                'id' => $d->id,
                'name' => $d->name,
                'platform' => $d->platform,
                'app_version' => $d->app_version,
                'last_used_at' => $d->last_used_at?->toIso8601String(),
                'current' => $currentId !== null && $d->personal_access_token_id === $currentId,
            ]),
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

        $tokenId = $this->currentTokenId($request)
            ?? throw new ApiError('token_required', __('Only apps signed in with a token have a device.'), 400);

        $device = $request->user()->devices()->where('personal_access_token_id', $tokenId)->firstOrFail();
        $device->fill($data + ['last_used_at' => now()])->save();

        return response()->json(['id' => $device->id]);
    }

    /** Sign a device out (revokes its token). */
    public function destroy(Request $request, int $device): Response
    {
        $device = $request->user()->devices()->findOrFail($device);
        PersonalAccessToken::query()->whereKey($device->personal_access_token_id)->delete();
        $device->delete();

        return response()->noContent();
    }

    protected function currentTokenId(Request $request): ?int
    {
        $token = $request->user()->currentAccessToken();

        return $token instanceof PersonalAccessToken ? $token->getKey() : null;
    }
}
