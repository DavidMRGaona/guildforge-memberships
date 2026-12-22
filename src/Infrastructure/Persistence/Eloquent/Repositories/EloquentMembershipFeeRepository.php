<?php

declare(strict_types=1);

namespace Modules\Memberships\Infrastructure\Persistence\Eloquent\Repositories;

use Illuminate\Support\Facades\DB;
use Modules\Memberships\Domain\Entities\MembershipFee;
use Modules\Memberships\Domain\Enums\MemberType;
use Modules\Memberships\Domain\Exceptions\MembershipFeeNotFoundException;
use Modules\Memberships\Domain\Repositories\MembershipFeeRepositoryInterface;
use Modules\Memberships\Domain\ValueObjects\MembershipFeeId;
use Modules\Memberships\Domain\ValueObjects\MembershipId;
use Modules\Memberships\Domain\ValueObjects\Money;
use Modules\Memberships\Infrastructure\Persistence\Eloquent\Models\MembershipFeeModel;
use Modules\Memberships\Infrastructure\Persistence\Eloquent\Models\MembershipModel;
use Modules\Memberships\Infrastructure\Services\CalendarDate;

final readonly class EloquentMembershipFeeRepository implements MembershipFeeRepositoryInterface
{
    public function save(MembershipFee $fee): void
    {
        MembershipFeeModel::query()->withBlocked()->updateOrCreate(
            ['id' => $fee->id->value],
            $this->toArray($fee),
        );
    }

    public function find(MembershipFeeId $id): ?MembershipFee
    {
        $model = MembershipFeeModel::query()->find($id->value);

        if ($model === null) {
            return null;
        }

        return $this->toEntity($model);
    }

    public function findOrFail(MembershipFeeId $id): MembershipFee
    {
        $fee = $this->find($id);

        if (! $fee instanceof MembershipFee) {
            throw MembershipFeeNotFoundException::notFoundById($id->value);
        }

        return $fee;
    }

    public function findForUpdate(MembershipFeeId $id): MembershipFee
    {
        $model = MembershipFeeModel::query()->whereKey($id->value)->lockForUpdate()->first();

        return $model instanceof MembershipFeeModel
            ? $this->toEntity($model)
            : throw MembershipFeeNotFoundException::notFoundById($id->value);
    }

    /**
     * @return array<MembershipFee>
     */
    public function findByMembershipId(MembershipId $membershipId): array
    {
        return MembershipFeeModel::query()
            ->where('membership_id', $membershipId->value)
            ->get()
            ->map(fn (MembershipFeeModel $model): MembershipFee => $this->toEntity($model))
            ->all();
    }

    /**
     * @param  list<MemberType>  $excludedMemberTypes
     * @return array<MembershipFee>
     */
    public function getOverdueFees(array $excludedMemberTypes = []): array
    {
        $today = CalendarDate::today();

        return MembershipFeeModel::query()
            ->whereNull('paid_at')
            ->where('due_date', '<', $today->format('Y-m-d'))
            ->excludingMemberTypes($excludedMemberTypes)
            ->get()
            ->map(fn (MembershipFeeModel $model): MembershipFee => $this->toEntity($model))
            ->all();
    }

    /**
     * @return array<MembershipFee>
     */
    public function getUnpaidFees(): array
    {
        return MembershipFeeModel::query()
            ->whereNull('paid_at')
            ->get()
            ->map(fn (MembershipFeeModel $model): MembershipFee => $this->toEntity($model))
            ->all();
    }

    public function hasPaidFees(MembershipId $membershipId): bool
    {
        // The membership too: a new fee needs its row, so none is added meanwhile
        MembershipModel::query()->withBlocked()->whereKey($membershipId->value)->lockForUpdate()->first(['id']);

        return MembershipFeeModel::query()
            ->withBlocked()
            ->where('membership_id', $membershipId->value)
            ->lockForUpdate()
            ->get(['id', 'paid_at'])
            ->contains(fn (MembershipFeeModel $fee): bool => $fee->paid_at !== null);
    }

    public function delete(MembershipFeeId $id): void
    {
        // Through the model, so MembershipFeeModelObserver sees the deletion,
        // and locked, so it is announced as it was when it went
        DB::transaction(static fn (): ?bool => MembershipFeeModel::query()->whereKey($id->value)->lockForUpdate()->first()?->delete());
    }

    /**
     * @return array<MembershipFee>
     */
    public function all(): array
    {
        return MembershipFeeModel::query()
            ->get()
            ->map(fn (MembershipFeeModel $model): MembershipFee => $this->toEntity($model))
            ->all();
    }

    /**
     * @param  list<MemberType>  $excludedMemberTypes
     */
    public function countUnpaid(array $excludedMemberTypes = []): int
    {
        return MembershipFeeModel::query()
            ->whereNull('paid_at')
            ->excludingMemberTypes($excludedMemberTypes)
            ->count();
    }

    public function toEntity(MembershipFeeModel $model): MembershipFee
    {
        return new MembershipFee(
            id: new MembershipFeeId($model->id),
            membershipId: new MembershipId($model->membership_id),
            amount: Money::fromAmount((string) $model->amount, $model->currency),
            dueDate: CalendarDate::parse($model->due_date->toDateString()),
            paidAt: $model->paid_at !== null
                ? $model->paid_at->toDateTimeImmutable()
                : null,
            paymentMethod: $model->payment_method,
            transactionReference: $model->transaction_reference,
            notes: $model->notes,
            createdAt: $model->created_at !== null
                ? $model->created_at->toDateTimeImmutable()
                : null,
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function toArray(MembershipFee $fee): array
    {
        return [
            'id' => $fee->id->value,
            'membership_id' => $fee->membershipId->value,
            'amount' => $fee->amount->toAmount(),
            'currency' => $fee->amount->currency,
            'due_date' => $fee->dueDate->format('Y-m-d'),
            'paid_at' => $fee->paidAt,
            'payment_method' => $fee->paymentMethod?->value,
            'transaction_reference' => $fee->transactionReference,
            'notes' => $fee->notes,
        ];
    }
}
