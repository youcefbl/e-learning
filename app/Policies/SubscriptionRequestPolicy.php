<?php

namespace App\Policies;

use App\Models\SubscriptionRequest;
use App\Models\User;

class SubscriptionRequestPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('payments.view');
    }

    public function view(User $user, SubscriptionRequest $record): bool
    {
        return $user->can('payments.view');
    }

    public function create(User $user): bool
    {
        return false;
    }

    public function update(User $user, SubscriptionRequest $record): bool
    {
        return false;
    }

    public function delete(User $user, SubscriptionRequest $record): bool
    {
        return false;
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }
}
