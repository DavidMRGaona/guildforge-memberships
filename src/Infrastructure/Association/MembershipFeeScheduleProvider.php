<?php

declare(strict_types=1);

namespace Modules\Memberships\Infrastructure\Association;

use App\Application\Association\Fees\Contracts\FeeScheduleProviderInterface;
use App\Application\Association\Fees\DTOs\CurrentFeeDTO;
use App\Domain\Association\Fees\FeePeriod;
use Modules\Memberships\Domain\Entities\FeeStructure;
use Modules\Memberships\Domain\Enums\MembershipPeriodType;
use Modules\Memberships\Domain\Enums\MemberType;
use Modules\Memberships\Domain\Repositories\FeeStructureRepositoryInterface;

/**
 * The fees in force for the core's fee schedule (core#1018, memberships#116): one per member type
 * and period type, the tariff valid today with the latest start, ordered by member type and then
 * period type as the enums list them. Only tariffs: never a member or a payment.
 *
 * A stored currency is given in capitals; one that is still not three letters makes the DTO throw,
 * so the whole schedule is unavailable rather than shown without that fee.
 */
final readonly class MembershipFeeScheduleProvider implements FeeScheduleProviderInterface
{
    public function __construct(
        private FeeStructureRepositoryInterface $feeStructures,
    ) {}

    public function currentFees(): array
    {
        $structures = $this->feeStructures->currentStructures();

        usort($structures, static fn (FeeStructure $a, FeeStructure $b): int => [self::position($a->memberType), self::position($a->periodType)]
            <=> [self::position($b->memberType), self::position($b->periodType)]);

        return array_map(static fn (FeeStructure $structure): CurrentFeeDTO => new CurrentFeeDTO(
            label: __('memberships::memberships.fee_schedule.label', ['member_type' => $structure->memberType->label()]),
            amountCents: $structure->amount->toCents(),
            currency: strtoupper(trim($structure->amount->currency)),
            period: self::period($structure->periodType),
            memberType: $structure->memberType->label(),
        ), $structures);
    }

    private static function period(MembershipPeriodType $periodType): FeePeriod
    {
        return match ($periodType) {
            MembershipPeriodType::CalendarYear => FeePeriod::CalendarYear,
            MembershipPeriodType::AcademicYear => FeePeriod::AcademicYear,
            // Twelve months counted from joining
            MembershipPeriodType::Rolling => FeePeriod::TwelveMonths,
        };
    }

    private static function position(MemberType|MembershipPeriodType $case): int
    {
        return (int) array_search($case, $case::cases(), true);
    }
}
