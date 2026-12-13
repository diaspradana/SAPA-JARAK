<?php

namespace App\Policies;

use App\Models\Application;
use App\Models\User;

class ApplicationPolicy
{
    public function accessKasun(User $user, Application $application): bool
    {
        return $user->isKasun()
            && $user->hamlet_id !== null
            && (int) $user->hamlet_id === (int) $application->hamlet_id;
    }
}
