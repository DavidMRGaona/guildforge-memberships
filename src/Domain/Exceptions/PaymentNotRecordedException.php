<?php

declare(strict_types=1);

namespace Modules\Memberships\Domain\Exceptions;

use DomainException;

/** Why the payment of a fee is not recorded; `reason` is the key of its text in the panel */
final class PaymentNotRecordedException extends DomainException
{
    private function __construct(
        public readonly string $reason,
        string $message,
    ) {
        parent::__construct($message);
    }

    public static function alreadyPaid(string $feeId): self
    {
        return new self('already_paid', "Membership fee {$feeId} is already paid.");
    }

    /** Its payment would read as recorded and be no payment for whoever keeps the book */
    public static function wrongCurrency(string $feeId): self
    {
        return new self('wrong_currency', "The currency of membership fee {$feeId} is not a three-letter code.");
    }
}
