<?php

declare(strict_types=1);

namespace Modules\Memberships\Infrastructure\Payments;

use InvalidArgumentException;
use Ramsey\Uuid\Uuid;

/**
 * The opaque cursor of the fee payments history (core#1024): the last fee read, marked with this
 * source and encoded. Anything else throws, so a walk never starts again from the top and a cursor of
 * another source is never read as one of this one.
 */
final class FeePaymentCursor
{
    private const string PREFIX = 'mf1|';

    public static function after(string $feeId): string
    {
        return rtrim(strtr(base64_encode(self::PREFIX.$feeId), '+/', '-_'), '=');
    }

    /**
     * @return string the fee the next page starts after
     *
     * @throws InvalidArgumentException when it is not a cursor of this source
     */
    public static function read(string $cursor): string
    {
        $decoded = base64_decode(strtr($cursor, '-_', '+/'), true);
        $feeId = is_string($decoded) && str_starts_with($decoded, self::PREFIX) ? substr($decoded, strlen(self::PREFIX)) : '';

        if (! Uuid::isValid($feeId)) {
            throw new InvalidArgumentException('The fee payments history cursor cannot be read.');
        }

        return $feeId;
    }
}
