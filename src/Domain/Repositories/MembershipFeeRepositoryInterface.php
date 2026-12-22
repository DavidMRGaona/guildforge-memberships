<?php

declare(strict_types=1);

namespace Modules\Memberships\Domain\Repositories;

use Modules\Memberships\Domain\Entities\MembershipFee;
use Modules\Memberships\Domain\Enums\MemberType;
use Modules\Memberships\Domain\Exceptions\MembershipFeeNotFoundException;
use Modules\Memberships\Domain\ValueObjects\MembershipFeeId;
use Modules\Memberships\Domain\ValueObjects\MembershipId;

interface MembershipFeeRepositoryInterface
{
    /**
     * Save a membership fee (create or update).
     */
    public function save(MembershipFee $fee): void;

    /**
     * Find a membership fee by ID.
     */
    public function find(MembershipFeeId $id): ?MembershipFee;

    /**
     * Find a membership fee by ID or throw an exception.
     *
     * @throws MembershipFeeNotFoundException
     */
    public function findOrFail(MembershipFeeId $id): MembershipFee;

    /**
     * The fee as it is now, locked until the transaction ends: nobody pays, changes or deletes it, nor
     * its membership, before what is done with it is saved.
     *
     * @throws MembershipFeeNotFoundException
     */
    public function findForUpdate(MembershipFeeId $id): MembershipFee;

    /**
     * Find all fees for a membership.
     *
     * @return array<MembershipFee>
     */
    public function findByMembershipId(MembershipId $membershipId): array;

    /**
     * Get all overdue fees (unpaid and dueDate < today).
     *
     * @param  list<MemberType>  $excludedMemberTypes  leave out the fees of members of these types
     * @return array<MembershipFee>
     */
    public function getOverdueFees(array $excludedMemberTypes = []): array;

    /**
     * Get all unpaid fees.
     *
     * @return array<MembershipFee>
     */
    public function getUnpaidFees(): array;

    /**
     * Whether any fee of the membership is marked as paid. Locks the membership and its fees, so
     * inside a transaction none is added or paid between the answer and what is done with it.
     */
    public function hasPaidFees(MembershipId $membershipId): bool;

    /**
     * Delete a membership fee by ID.
     */
    public function delete(MembershipFeeId $id): void;

    /**
     * Get all membership fees.
     *
     * @return array<MembershipFee>
     */
    public function all(): array;

    /**
     * Count unpaid fees.
     *
     * @param  list<MemberType>  $excludedMemberTypes  leave out the fees of members of these types
     */
    public function countUnpaid(array $excludedMemberTypes = []): int;
}
