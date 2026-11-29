<?php

namespace App\Http\Resources\V1;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin User */
class UserResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'phone' => $this->phone,
            'avatar_url' => $this->avatarUrl(),
            'locale' => $this->locale,
            'timezone' => $this->timezone,
            'email_verified' => $this->hasVerifiedEmail(),
            'two_factor_enabled' => $this->hasEnabledTwoFactorAuthentication(),
            'roles' => $this->getRoleNames()->values(),
            'permissions' => $this->when($request->user()?->is($this->resource), fn () => $this->getAllPermissions()->pluck('name')->values()),
            'can_open_admin' => $this->hasAnyRole(config('taalim.admin_panel_roles')),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
