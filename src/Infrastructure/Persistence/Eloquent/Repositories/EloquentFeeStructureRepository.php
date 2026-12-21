<?php

declare(strict_types=1);

namespace Modules\Memberships\Infrastructure\Persistence\Eloquent\Repositories;

use Illuminate\Database\Eloquent\Builder;
use Modules\Memberships\Domain\Entities\FeeStructure;
use Modules\Memberships\Domain\Enums\MembershipPeriodType;
use Modules\Memberships\Domain\Enums\MemberType;
use Modules\Memberships\Domain\Exceptions\FeeStructureNotFoundException;
use Modules\Memberships\Domain\Repositories\FeeStructureRepositoryInterface;
use Modules\Memberships\Domain\ValueObjects\FeeStructureId;
use Modules\Memberships\Domain\ValueObjects\Money;
use Modules\Memberships\Infrastructure\Persistence\Eloquent\Models\FeeStructureModel;
use Modules\Memberships\Infrastructure\Services\CalendarDate;

final readonly class EloquentFeeStructureRepository implements FeeStructureRepositoryInterface
{
    public function save(FeeStructure $feeStructure): void
    {
        FeeStructureModel::query()->updateOrCreate(
            ['id' => $feeStructure->id->value],
            $this->toArray($feeStructure),
        );
    }

    public function find(FeeStructureId $id): ?FeeStructure
    {
        $model = FeeStructureModel::query()->find($id->value);

        if ($model === null) {
            return null;
        }

        return $this->toEntity($model);
    }

    public function findOrFail(FeeStructureId $id): FeeStructure
    {
        $feeStructure = $this->find($id);

        if (! $feeStructure instanceof FeeStructure) {
            throw FeeStructureNotFoundException::notFoundById($id->value);
        }

        return $feeStructure;
    }

    /**
     * @return array<FeeStructure>
     */
    public function findByMemberType(MemberType $memberType): array
    {
        return FeeStructureModel::query()
            ->where('member_type', $memberType->value)
            ->get()
            ->map(fn (FeeStructureModel $model): FeeStructure => $this->toEntity($model))
            ->all();
    }

    public function getCurrentStructure(MemberType $memberType, MembershipPeriodType $periodType): ?FeeStructure
    {
        $model = $this->validToday()
            ->where('member_type', $memberType->value)
            ->where('period_type', $periodType->value)
            ->first();

        if ($model === null) {
            return null;
        }

        return $this->toEntity($model);
    }

    /**
     * @return list<FeeStructure>
     */
    public function currentStructures(): array
    {
        $current = [];

        // Latest start first, so the first one of each pair is the one getCurrentStructure() gives
        foreach ($this->validToday()->get() as $model) {
            $current[$model->member_type->value.'|'.$model->period_type->value] ??= $this->toEntity($model);
        }

        return array_values($current);
    }

    /**
     * Fee structures valid today, latest start first. Dates are compared as calendar days: the
     * stored value may carry a time part (SQLite keeps `Y-m-d 00:00:00`), which would leave out a
     * structure starting today in a plain comparison with `Y-m-d`.
     *
     * @return Builder<FeeStructureModel>
     */
    private function validToday(): Builder
    {
        $today = CalendarDate::today()->format('Y-m-d');

        return FeeStructureModel::query()
            ->whereDate('valid_from', '<=', $today)
            ->where(static fn (Builder $query): Builder => $query
                ->whereNull('valid_until')
                ->orWhereDate('valid_until', '>=', $today))
            ->orderByDesc('valid_from')
            // Ties: the one created last, then the highest id. A row without a creation time
            // goes after the others on every engine (PostgreSQL sorts nulls first when descending)
            ->orderByRaw('case when created_at is null then 1 else 0 end')
            ->orderByDesc('created_at')
            ->orderByDesc('id');
    }

    public function getDefaultStructure(MemberType $memberType, MembershipPeriodType $periodType): ?FeeStructure
    {
        $model = FeeStructureModel::query()
            ->where('member_type', $memberType->value)
            ->where('period_type', $periodType->value)
            ->where('is_default', true)
            ->first();

        if ($model === null) {
            return null;
        }

        return $this->toEntity($model);
    }

    public function delete(FeeStructureId $id): void
    {
        FeeStructureModel::query()->where('id', $id->value)->delete();
    }

    /**
     * @return array<FeeStructure>
     */
    public function all(): array
    {
        return FeeStructureModel::query()
            ->get()
            ->map(fn (FeeStructureModel $model): FeeStructure => $this->toEntity($model))
            ->all();
    }

    public function toEntity(FeeStructureModel $model): FeeStructure
    {
        return new FeeStructure(
            id: new FeeStructureId($model->id),
            memberType: $model->member_type,
            periodType: $model->period_type,
            amount: Money::fromAmount((string) $model->amount, $model->currency),
            validFrom: CalendarDate::parse($model->valid_from->toDateString()),
            prorationRules: $model->proration_rules,
            validUntil: $model->valid_until !== null
                ? CalendarDate::parse($model->valid_until->toDateString())
                : null,
            description: $model->description,
            isDefault: $model->is_default,
            createdAt: $model->created_at !== null
                ? $model->created_at->toDateTimeImmutable()
                : null,
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function toArray(FeeStructure $feeStructure): array
    {
        return [
            'id' => $feeStructure->id->value,
            'member_type' => $feeStructure->memberType->value,
            'period_type' => $feeStructure->periodType->value,
            'amount' => $feeStructure->amount->toAmount(),
            'currency' => $feeStructure->amount->currency,
            'proration_rules' => $feeStructure->prorationRules,
            'valid_from' => $feeStructure->validFrom->format('Y-m-d'),
            'valid_until' => $feeStructure->validUntil?->format('Y-m-d'),
            'description' => $feeStructure->description,
            'is_default' => $feeStructure->isDefault,
        ];
    }
}
