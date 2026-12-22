<?php

declare(strict_types=1);

namespace Modules\Memberships\Application\Services;

use Modules\Memberships\Application\DTOs\CreateMembershipDTO;
use Modules\Memberships\Application\DTOs\MembershipDTO;
use Modules\Memberships\Domain\Exceptions\ChangedMeanwhileException;
use Modules\Memberships\Domain\Exceptions\MembershipHasPaymentsException;

interface MembershipServiceInterface
{
    public function create(CreateMembershipDTO $dto): MembershipDTO;

    public function activate(string $id): MembershipDTO;

    public function expire(string $id): MembershipDTO;

    public function cancel(string $id): MembershipDTO;

    public function find(string $id): ?MembershipDTO;

    public function findOrFail(string $id): MembershipDTO;

    /**
     * @return array<MembershipDTO>
     */
    public function findByMemberId(string $memberId): array;

    public function findActiveMembership(string $memberId): ?MembershipDTO;

    /**
     * @return array<MembershipDTO>
     */
    public function getExpiringMemberships(int $daysFromNow = 30): array;

    /**
     * Deletes the membership with its unpaid fees.
     *
     * @param  string|null  $read  fingerprint of the membership shown to whoever deletes it, when a dialog was open
     *
     * @throws MembershipHasPaymentsException when any of its fees is marked as paid
     * @throws ChangedMeanwhileException when it is no longer as it was read
     */
    public function delete(string $id, ?string $read = null): void;
}
