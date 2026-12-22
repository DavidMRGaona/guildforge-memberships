<?php

declare(strict_types=1);

namespace Modules\Memberships\Infrastructure\Services;

use DateTimeImmutable;
use Illuminate\Support\Facades\DB;
use Modules\Memberships\Application\DTOs\MembershipFeeDTO;
use Modules\Memberships\Application\DTOs\RecordPaymentDTO;
use Modules\Memberships\Application\Services\MembershipFeeServiceInterface;
use Modules\Memberships\Domain\Entities\MembershipFee;
use Modules\Memberships\Domain\Enums\PaymentMethod;
use Modules\Memberships\Domain\Exceptions\PaymentNotRecordedException;
use Modules\Memberships\Domain\Repositories\MembershipFeeRepositoryInterface;
use Modules\Memberships\Domain\ValueObjects\MembershipFeeId;
use Modules\Memberships\Domain\ValueObjects\MembershipId;
use Modules\Memberships\Domain\ValueObjects\Money;
use Modules\Memberships\Infrastructure\Persistence\Eloquent\Models\MembershipFeeModel;

final readonly class MembershipFeeService implements MembershipFeeServiceInterface
{
    public function __construct(
        private MembershipFeeRepositoryInterface $feeRepository,
    ) {}

    public function createFee(
        string $membershipId,
        int $amountCents,
        string $currency,
        string $dueDate,
        ?string $notes = null
    ): MembershipFeeDTO {
        $fee = new MembershipFee(
            id: MembershipFeeId::generate(),
            membershipId: MembershipId::fromString($membershipId),
            amount: Money::fromCents($amountCents, $currency),
            dueDate: CalendarDate::parse($dueDate),
            notes: $notes,
        );

        $this->feeRepository->save($fee);

        return MembershipFeeDTO::fromEntity($fee);
    }

    public function recordPayment(RecordPaymentDTO $dto, ?string $read = null): MembershipFeeDTO
    {
        $paidAt = $dto->paidAt !== null
            ? CalendarDate::instant($dto->paidAt)
            : new DateTimeImmutable;

        $paymentMethod = PaymentMethod::from($dto->paymentMethod);

        // Locked: a payment is never saved on a fee that goes meanwhile with its membership
        $fee = DB::transaction(function () use ($dto, $paymentMethod, $paidAt, $read): MembershipFee {
            $fee = $this->feeRepository->findForUpdate(MembershipFeeId::fromString($dto->feeId));

            if ($fee->isPaid()) {
                throw PaymentNotRecordedException::alreadyPaid($dto->feeId);
            }

            if (preg_match('/\A[A-Za-z]{3}\z/', $fee->amount->currency) !== 1) {
                throw PaymentNotRecordedException::wrongCurrency($dto->feeId);
            }

            if ($read !== null) {
                MembershipFeeModel::lockUnchanged($dto->feeId, $read);
            }

            $fee->recordPayment(
                paymentMethod: $paymentMethod,
                transactionReference: $dto->transactionReference,
                paidAt: $paidAt,
            );
            $this->feeRepository->save($fee);

            return $fee;
        });

        return MembershipFeeDTO::fromEntity($fee);
    }

    public function find(string $id): ?MembershipFeeDTO
    {
        $fee = $this->feeRepository->find(MembershipFeeId::fromString($id));

        return $fee instanceof MembershipFee ? MembershipFeeDTO::fromEntity($fee) : null;
    }

    public function findOrFail(string $id): MembershipFeeDTO
    {
        $fee = $this->feeRepository->findOrFail(MembershipFeeId::fromString($id));

        return MembershipFeeDTO::fromEntity($fee);
    }

    /**
     * @return array<MembershipFeeDTO>
     */
    public function findByMembershipId(string $membershipId): array
    {
        $fees = $this->feeRepository->findByMembershipId(MembershipId::fromString($membershipId));

        return array_map(
            MembershipFeeDTO::fromEntity(...),
            $fees
        );
    }

    /**
     * @return array<MembershipFeeDTO>
     */
    public function getOverdueFees(): array
    {
        $fees = $this->feeRepository->getOverdueFees();

        return array_map(
            MembershipFeeDTO::fromEntity(...),
            $fees
        );
    }

    /**
     * @return array<MembershipFeeDTO>
     */
    public function getUnpaidFees(): array
    {
        $fees = $this->feeRepository->getUnpaidFees();

        return array_map(
            MembershipFeeDTO::fromEntity(...),
            $fees
        );
    }

    public function delete(string $id, ?string $read = null): void
    {
        DB::transaction(function () use ($id, $read): void {
            if ($read !== null) {
                MembershipFeeModel::lockUnchanged($id, $read);
            }

            $this->feeRepository->delete(MembershipFeeId::fromString($id));
        });
    }
}
