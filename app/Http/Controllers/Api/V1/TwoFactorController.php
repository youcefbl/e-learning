<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Actions\ConfirmTwoFactorAuthentication;
use Laravel\Fortify\Actions\DisableTwoFactorAuthentication;
use Laravel\Fortify\Actions\EnableTwoFactorAuthentication;
use Laravel\Fortify\Actions\GenerateNewRecoveryCodes;

/**
 * Two-factor sign-in with an authenticator app. Changes need the current password.
 *
 * @tags Account
 */
class TwoFactorController extends Controller
{
    /** Start setup: returns the QR code (SVG) and the secret to type by hand. */
    public function enable(Request $request, EnableTwoFactorAuthentication $enable): JsonResponse
    {
        $this->confirmPassword($request);
        $user = $request->user();

        if (! $user->hasEnabledTwoFactorAuthentication()) {
            $enable($user, force: true);
        }

        $user->refresh();

        return response()->json([
            'qr_svg' => $user->twoFactorQrCodeSvg(),
            'secret' => decrypt($user->two_factor_secret),
        ]);
    }

    /** Finish setup with a code from the app; returns the recovery codes once. */
    public function confirm(Request $request, ConfirmTwoFactorAuthentication $confirm): JsonResponse
    {
        $request->validate(['code' => ['required', 'string']]);
        $confirm($request->user(), preg_replace('/\s+/', '', $request->string('code')));

        return response()->json(['recovery_codes' => $request->user()->fresh()->recoveryCodes()]);
    }

    public function disable(Request $request, DisableTwoFactorAuthentication $disable): Response
    {
        $this->confirmPassword($request);
        $disable($request->user());

        return response()->noContent();
    }

    public function recoveryCodes(Request $request, GenerateNewRecoveryCodes $generate): JsonResponse
    {
        $this->confirmPassword($request);
        $generate($request->user());

        return response()->json(['recovery_codes' => $request->user()->fresh()->recoveryCodes()]);
    }

    protected function confirmPassword(Request $request): void
    {
        $request->validate(['password' => ['required', 'string']]);

        if (! Hash::check($request->string('password'), $request->user()->password)) {
            throw ValidationException::withMessages(['password' => __('The password is incorrect.')]);
        }
    }
}
