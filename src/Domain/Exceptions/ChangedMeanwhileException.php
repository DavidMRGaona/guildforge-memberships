<?php

declare(strict_types=1);

namespace Modules\Memberships\Domain\Exceptions;

use DomainException;

/** Somebody changed the record after the form that is being saved read it */
final class ChangedMeanwhileException extends DomainException
{
    public static function since(string $id): self
    {
        return new self("Record {$id} changed after it was read.");
    }
}
