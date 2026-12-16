<?php

namespace App\Exceptions;

use RuntimeException;

/** Why Health ID or Provider ID did not say who somebody is. `detail` is the service's own short message, for admins. */
class ProviderIdException extends RuntimeException
{
    public const UNREACHABLE = 'unreachable';

    public const NO_PROVIDER = 'no_provider';

    public const REJECTED = 'rejected';

    /** @param int $step 1 = Health ID token, 2 = Provider ID token, 3 = Provider ID profile */
    public function __construct(public readonly int $step, public readonly string $reason, public readonly string $detail = '')
    {
        parent::__construct("Provider ID sign-in stopped at step {$step}: {$reason}");
    }
}
