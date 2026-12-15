<?php

namespace App\Policies;

use App\Models\Document;
use App\Models\User;

class DocumentPolicy
{
    public function downloadForKasun(User $user, Document $document): bool
    {
        $application = $document->application;

        return $user->isKasun()
            && $user->hamlet_id !== null
            && $application !== null
            && (int) $application->hamlet_id === (int) $user->hamlet_id;
    }

    public function downloadForDesa(User $user, Document $document): bool
    {
        return $user->isDesa();
    }

    public function delete(User $user, Document $document): bool
    {
        if ($user->isDesa()) {
            return true;
        }

        $application = $document->application;

        return $user->isKasun()
            && $document->uploaded_by !== null
            && (int) $document->uploaded_by === (int) $user->id
            && $user->hamlet_id !== null
            && $application !== null
            && (int) $application->hamlet_id === (int) $user->hamlet_id;
    }
}
