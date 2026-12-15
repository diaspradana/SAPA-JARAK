<?php

namespace App\Policies;

use App\Models\SurveyCriterion;
use App\Models\User;

class SurveyCriterionPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isDesa();
    }

    public function view(User $user, SurveyCriterion $criterion): bool
    {
        return $user->isDesa();
    }

    public function create(User $user): bool
    {
        return $user->isDesa();
    }

    public function update(User $user, SurveyCriterion $criterion): bool
    {
        return $user->isDesa();
    }

    public function delete(User $user, SurveyCriterion $criterion): bool
    {
        return $user->isDesa();
    }

    public function reorder(User $user): bool
    {
        return $user->isDesa();
    }
}
