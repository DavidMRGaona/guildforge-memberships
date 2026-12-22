<?php

declare(strict_types=1);

namespace Modules\Memberships\Application\Services;

use Modules\Memberships\Application\DTOs\MembershipFeeDTO;
use Modules\Memberships\Application\DTOs\RecordPaymentDTO;
use Modules\Memberships\Domain\Exceptions\ChangedMeanwhileException;
use Modules\Memberships\Domain\Exceptions\MembershipFeeNotFoundException;
use Modules\Memberships\Domain\Exceptions\PaymentNotRecordedException;

interface MembershipFeeServiceInterface
{
    public function createFee(
        string $membershipId,
        int $amountCents,
        string $currency,
        string $dueDate,
        ?string $notes = null
    ): MembershipFeeDTO;

    /**
     * @param  string|null  $read  fingerprint of the fee shown to whoever records it, when a form was open
     *
     * @throws MembershipFeeNotFoundException when it is gone
     * @throws PaymentNotRecordedException when it is already paid or its currency is none
     * @throws ChangedMeanwhileException when it is no longer as it was read
     */
    public function recordPayment(RecordPaymentDTO $dto, ?string $read = null): MembershipFeeDTO;

    public function find(string $id): ?MembershipFeeDTO;

    public function findOrFail(string $id): MembershipFeeDTO;

    /**
     * @return array<MembershipFeeDTO>
     */
    public function findByMembershipId(string $membershipId): array;

    /**
     * @return array<MembershipFeeDTO>
     */
    public function getOverdueFees(): array;

    /**
     * @return array<MembershipFeeDTO>
     */
    public function getUnpaidFees(): array;

    /**
     * @param  string|null  $read  fingerprint of the fee shown to whoever deletes it, when a dialog was open
     *
     * @throws ChangedMeanwhileException when it is no longer as it was read
     */
    public function delete(string $id, ?string $read = null): void;
}
