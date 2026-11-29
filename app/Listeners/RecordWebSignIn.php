<?php

namespace App\Listeners;

use App\Models\SignIn;
use App\Models\User;
use App\Services\Auth\SignIns;
use Illuminate\Auth\Events\Login;
use Illuminate\Support\Facades\Auth;

/**
 * Every website sign-in (the app's cookie sign-in, the back office, or a "remember me" cookie
 * coming back) is recorded, and its id kept in the session for EnsureCurrentSignIn.
 */
class RecordWebSignIn
{
    public function __construct(protected SignIns $signIns) {}

    public function handle(Login $event): void
    {
        $request = request();
        if ($event->guard !== 'web' || ! $event->user instanceof User || ! $request->hasSession()) {
            return;
        }

        // A remembered browser coming back after its session expired keeps its sign-in.
        if (Auth::guard('web')->viaRemember()) {
            $key = $this->signIns->deviceKey($request);
            $existing = SignIn::query()->active()->where('user_id', $event->user->id)
                ->where('kind', SignIn::WEB)->where('remember', true)
                ->when($key, fn ($query) => $query->where('device_key', $key), fn ($query) => $query->where('user_agent', mb_substr((string) $request->userAgent(), 0, 255)))
                ->latest('id')->first();
            if ($existing) {
                $request->session()->put('sign_in_id', $existing->id);

                return;
            }
        }

        $signIn = $this->signIns->start($event->user, $request, SignIn::WEB, ['remember' => $event->remember]);
        $request->session()->put('sign_in_id', $signIn->id);
    }
}
