<?php

declare(strict_types=1);

namespace Modules\Memberships\Infrastructure\Persistence\Eloquent\Observers;

use Modules\Memberships\Infrastructure\Payments\AnnouncesFeePayments;
use Modules\Memberships\Infrastructure\Persistence\Eloquent\Models\MembershipFeeModel;

/**
 * Announces the payments of the fees (core#1024), whatever saved or deleted them: the panel, the
 * services, the import or a command.
 *
 * Mass updates and deletes fire no model events; the module does not use them on fees. Neither does
 * the database when it takes the fees of a member deleted for good, which is right: the association
 * did receive that money, so nothing is withdrawn.
 */
final readonly class MembershipFeeModelObserver
{
    public function __construct(
        private AnnouncesFeePayments $payments,
    ) {}

    public function created(MembershipFeeModel $fee): void
    {
        $this->payments->created($fee);
    }

    public function updated(MembershipFeeModel $fee): void
    {
        $this->payments->updated($fee);
    }

    public function deleted(MembershipFeeModel $fee): void
    {
        $this->payments->deleted($fee);
    }
}
