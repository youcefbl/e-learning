<?php

namespace App\Policies;

use App\Models\Payment;
use App\Models\User;

class PaymentPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('payments.view');
    }

    public function view(User $user, Payment $record): bool
    {
        return $user->can('payments.view');
    }

    public function create(User $user): bool
    {
        return false;
    }

    public function update(User $user, Payment $record): bool
    {
        return false;
    }

    public function delete(User $user, Payment $record): bool
    {
        return false;
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }
}
