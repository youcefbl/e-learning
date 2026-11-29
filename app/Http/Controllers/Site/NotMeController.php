<?php

namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;
use App\Models\SignIn;
use App\Services\Auth\SignIns;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Password;
use Illuminate\View\View;

/**
 * The "This wasn't me" link from the new-device email (signed, 7 days). It works without
 * signing in, because the owner may have just been signed out by whoever got in.
 */
class NotMeController extends Controller
{
    public function show(SignIn $signIn): View
    {
        return view('public.not-me', ['signIn' => $signIn, 'done' => false]);
    }

    public function secure(Request $request, SignIn $signIn, SignIns $signIns): View
    {
        $user = $signIn->user()->firstOrFail();

        $signIns->endAll($user, SignIn::SECURED);
        $user->tokens()->delete();
        Password::broker()->sendResetLink(['email' => $user->email]);

        activity('security')->causedBy($user)->performedOn($signIn)
            ->withProperties(['ip' => $request->ip()])
            ->event('secured')->log('sign_in.not_me');

        return view('public.not-me', ['signIn' => $signIn, 'done' => true]);
    }
}
