<?php

declare(strict_types=1);

namespace Modules\Memberships\Domain\Exceptions;

use DomainException;

/**
 * A membership with paid fees is not deleted: they would go with it, and nobody would know the money
 * they stand for. Its payments are deleted first, one by one.
 */
final class MembershipHasPaymentsException extends DomainException
{
    public static function forMembership(string $id): self
    {
        return new self("Membership {$id} has paid fees and cannot be deleted.");
    }
}
