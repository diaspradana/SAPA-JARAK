<?php

namespace App\Exceptions;

use DomainException;

class InvalidApplicationStatusTransitionException extends DomainException
{
    public function __construct(
        public readonly string $currentStatus,
        public readonly string $targetStatus,
    ) {
        parent::__construct("Status pengajuan tidak dapat berpindah dari {$currentStatus} ke {$targetStatus}.");
    }
}
