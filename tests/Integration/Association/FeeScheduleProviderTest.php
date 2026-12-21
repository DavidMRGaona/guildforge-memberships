<?php

declare(strict_types=1);

namespace Modules\Memberships\Tests\Integration\Association;

use App\Application\Association\Fees\Contracts\FeeScheduleProviderInterface;
use App\Application\Association\Fees\DTOs\CurrentFeeDTO;
use App\Application\Association\Fees\Services\FeeScheduleInterface;
use App\Domain\Association\Fees\Exceptions\InvalidFeeException;
use App\Domain\Association\Fees\FeePeriod;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Str;
use Modules\Memberships\Domain\Enums\MemberType;
use Modules\Memberships\Infrastructure\Association\MembershipFeeScheduleProvider;
use Modules\Memberships\Infrastructure\Persistence\Eloquent\Models\FeeStructureModel;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\Association\Fees\FeeScheduleProviderTestCase;

/**
 * The fees in force offered to other modules through the core's fee schedule (memberships#116):
 * one per member type and period type, the tariff valid today with the latest start, as
 * EloquentFeeStructureRepository::getCurrentStructure() picks it.
 */
final class FeeScheduleProviderTest extends FeeScheduleProviderTestCase
{
    protected ?string $moduleName = 'memberships';

    protected function setUp(): void
    {
        parent::setUp();

        // 15 June 2026 at noon in the display zone
        $this->travelTo(CarbonImmutable::parse('2026-06-15 12:00:00', 'Europe/Madrid'));
    }

    protected function feeScheduleProvider(): FeeScheduleProviderInterface
    {
        return $this->app->make(MembershipFeeScheduleProvider::class);
    }

    protected function createCurrentFee(): void
    {
        $this->feeStructure(from: '2026-01-01');
    }

    protected function createFeeNotInForce(): void
    {
        $this->feeStructure(memberType: 'student', from: '2025-01-01', until: '2025-12-31');
    }

    public function test_a_fee_gives_its_label_member_type_amount_currency_and_period(): void
    {
        $this->feeStructure(memberType: 'student', periodType: 'academic_year', amount: '25.50');

        $this->assertEquals(
            [new CurrentFeeDTO('Cuota de estudiante', 2550, 'EUR', FeePeriod::AcademicYear, 'Estudiante')],
            $this->feeScheduleProvider()->currentFees(),
        );
    }

    public function test_each_period_type_maps_onto_the_core_period(): void
    {
        $this->feeStructure(periodType: 'calendar_year');
        $this->feeStructure(periodType: 'academic_year');
        $this->feeStructure(periodType: 'rolling');

        $this->assertSame(
            [FeePeriod::CalendarYear, FeePeriod::AcademicYear, FeePeriod::TwelveMonths],
            array_map(static fn (CurrentFeeDTO $fee): FeePeriod => $fee->period, $this->feeScheduleProvider()->currentFees()),
        );
    }

    public function test_overlapping_tariffs_give_one_fee_the_one_with_the_latest_start(): void
    {
        $this->feeStructure(amount: '20.00', from: '2025-01-01');
        $this->feeStructure(amount: '30.00', from: '2026-03-01');
        $this->feeStructure(amount: '25.00', from: '2026-01-01', until: '2026-12-31');

        $fees = $this->feeScheduleProvider()->currentFees();

        $this->assertCount(1, $fees);
        $this->assertSame(3000, $fees[0]->amountCents);
    }

    public function test_fees_are_ordered_by_member_type_then_period_type(): void
    {
        $this->feeStructure(memberType: 'founder', periodType: 'calendar_year');
        $this->feeStructure(memberType: 'student', periodType: 'rolling');
        $this->feeStructure(memberType: 'regular', periodType: 'rolling');
        $this->feeStructure(memberType: 'student', periodType: 'calendar_year');
        $this->feeStructure(memberType: 'regular', periodType: 'calendar_year');

        $this->assertSame(
            [
                ['Regular', FeePeriod::CalendarYear],
                ['Regular', FeePeriod::TwelveMonths],
                ['Estudiante', FeePeriod::CalendarYear],
                ['Estudiante', FeePeriod::TwelveMonths],
                ['Fundador', FeePeriod::CalendarYear],
            ],
            array_map(
                static fn (CurrentFeeDTO $fee): array => [$fee->memberType, $fee->period],
                $this->feeScheduleProvider()->currentFees(),
            ),
        );
    }

    public function test_a_tariff_starting_today_or_ending_today_is_in_force(): void
    {
        $this->feeStructure(memberType: 'regular', from: '2026-06-15');
        $this->feeStructure(memberType: 'student', from: '2026-01-01', until: '2026-06-15');

        $this->assertSame(['Regular', 'Estudiante'], $this->memberTypes());
    }

    public function test_a_tariff_starting_tomorrow_or_ended_yesterday_is_left_out(): void
    {
        $this->feeStructure(memberType: 'regular', from: '2026-06-16');
        $this->feeStructure(memberType: 'student', from: '2026-01-01', until: '2026-06-14');

        $this->assertSame([], $this->feeScheduleProvider()->currentFees());
    }

    public function test_a_currency_in_lower_case_is_given_in_capitals(): void
    {
        $this->feeStructure(currency: 'eur');

        $this->assertSame('EUR', $this->feeScheduleProvider()->currentFees()[0]->currency);
    }

    #[DataProvider('invalidCurrencies')]
    public function test_a_currency_that_is_not_three_letters_makes_the_fees_unavailable(string $currency): void
    {
        $this->feeStructure(memberType: 'regular');
        $this->feeStructure(memberType: 'student', currency: $currency);

        try {
            $this->feeScheduleProvider()->currentFees();
            $this->fail('A broken currency must never be left out in silence: the list would be incomplete.');
        } catch (InvalidFeeException) {
            // Expected
        }

        $this->assertFalse($this->app->make(FeeScheduleInterface::class)->currentFees()->isRead());
    }

    /**
     * @return array<string, array{string}>
     */
    public static function invalidCurrencies(): array
    {
        return [
            'a digit' => ['E1R'],
            // Never trimmed: a stored currency with spaces is not a code
            'a space' => [' EUR'],
        ];
    }

    public function test_every_member_type_has_its_own_fee_label(): void
    {
        foreach (MemberType::cases() as $type) {
            $this->feeStructure(memberType: $type->value);
        }

        $this->assertSame(
            ['Cuota de socio regular', 'Cuota de estudiante', 'Cuota de socio senior', 'Cuota de socio honorario', 'Cuota de socio fundador'],
            array_map(static fn (CurrentFeeDTO $fee): string => $fee->label, $this->feeScheduleProvider()->currentFees()),
        );

        foreach (MemberType::cases() as $type) {
            $this->assertTrue(Lang::has('memberships::memberships.fee_schedule.labels.'.$type->value, 'en', false), "No English fee label for {$type->value}.");
        }
    }

    public function test_today_is_the_display_day_not_the_utc_one(): void
    {
        // 00:30 on 15 June in Madrid is still 14 June in UTC
        $this->travelTo(CarbonImmutable::parse('2026-06-15 00:30:00', 'Europe/Madrid'));
        $this->feeStructure(memberType: 'regular', from: '2026-06-15');
        $this->feeStructure(memberType: 'student', from: '2026-01-01', until: '2026-06-14');

        $this->assertSame(['Regular'], $this->memberTypes());
    }

    /**
     * @return list<string|null>
     */
    private function memberTypes(): array
    {
        return array_map(static fn (CurrentFeeDTO $fee): ?string => $fee->memberType, $this->feeScheduleProvider()->currentFees());
    }

    private function feeStructure(
        string $memberType = 'regular',
        string $periodType = 'calendar_year',
        string $amount = '30.00',
        string $currency = 'EUR',
        string $from = '2026-01-01',
        ?string $until = null,
    ): FeeStructureModel {
        return FeeStructureModel::query()->create([
            'id' => (string) Str::uuid(),
            'member_type' => $memberType,
            'period_type' => $periodType,
            'amount' => $amount,
            'currency' => $currency,
            'valid_from' => $from,
            'valid_until' => $until,
            'is_default' => false,
        ]);
    }
}
