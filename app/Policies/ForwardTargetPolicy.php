<?php

namespace App\Policies;

use App\Models\ForwardTarget;
use App\Models\User;

class ForwardTargetPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isDesa();
    }

    public function view(User $user, ForwardTarget $target): bool
    {
        return $user->isDesa();
    }

    public function create(User $user): bool
    {
        return $user->isDesa();
    }

    public function update(User $user, ForwardTarget $target): bool
    {
        return $user->isDesa();
    }

    public function delete(User $user, ForwardTarget $target): bool
    {
        return $user->isDesa();
    }
}
