<?php

namespace App\Policies;

use App\Models\DocumentRequirement;
use App\Models\User;

class DocumentRequirementPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isDesa();
    }

    public function view(User $user, DocumentRequirement $requirement): bool
    {
        return $user->isDesa();
    }

    public function create(User $user): bool
    {
        return $user->isDesa();
    }

    public function update(User $user, DocumentRequirement $requirement): bool
    {
        return $user->isDesa();
    }

    public function delete(User $user, DocumentRequirement $requirement): bool
    {
        return $user->isDesa();
    }

    public function bulk(User $user): bool
    {
        return $user->isDesa();
    }
}
