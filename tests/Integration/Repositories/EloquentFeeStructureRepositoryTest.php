<?php

declare(strict_types=1);

namespace Modules\Memberships\Tests\Integration\Repositories;

use Carbon\CarbonImmutable;
use Illuminate\Support\Str;
use Modules\Memberships\Domain\Entities\FeeStructure;
use Modules\Memberships\Domain\Enums\MembershipPeriodType;
use Modules\Memberships\Domain\Enums\MemberType;
use Modules\Memberships\Domain\Repositories\FeeStructureRepositoryInterface;
use Modules\Memberships\Infrastructure\Persistence\Eloquent\Models\FeeStructureModel;
use Tests\Support\Modules\ModuleTestCase;

/**
 * The tariff in force today is found by calendar day, whatever time part the database keeps with
 * the date (SQLite stores `Y-m-d 00:00:00`): its first and last days count.
 */
final class EloquentFeeStructureRepositoryTest extends ModuleTestCase
{
    protected ?string $moduleName = 'memberships';

    protected bool $autoEnableModule = true;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(CarbonImmutable::parse('2026-06-15 12:00:00', 'Europe/Madrid'));
    }

    public function test_a_tariff_starting_today_is_the_current_one(): void
    {
        $structure = $this->feeStructure(from: '2026-06-15');

        $this->assertSame($structure->id, $this->current()?->id->value);
    }

    public function test_a_tariff_ending_today_is_the_current_one(): void
    {
        $structure = $this->feeStructure(from: '2026-01-01', until: '2026-06-15');

        $this->assertSame($structure->id, $this->current()?->id->value);
    }

    public function test_a_tariff_starting_tomorrow_or_ended_yesterday_is_not(): void
    {
        $this->feeStructure(from: '2026-06-16');
        $this->feeStructure(from: '2026-01-01', until: '2026-06-14');

        $this->assertNull($this->current());
    }

    public function test_the_tariff_with_the_latest_start_wins(): void
    {
        $this->feeStructure(from: '2025-01-01');
        $latest = $this->feeStructure(from: '2026-06-15');

        $this->assertSame($latest->id, $this->current()?->id->value);
    }

    private function current(): ?FeeStructure
    {
        return $this->app->make(FeeStructureRepositoryInterface::class)
            ->getCurrentStructure(MemberType::Regular, MembershipPeriodType::CalendarYear);
    }

    private function feeStructure(string $from, ?string $until = null): FeeStructureModel
    {
        return FeeStructureModel::query()->create([
            'id' => (string) Str::uuid(),
            'member_type' => 'regular',
            'period_type' => 'calendar_year',
            'amount' => '30.00',
            'currency' => 'EUR',
            'valid_from' => $from,
            'valid_until' => $until,
            'is_default' => false,
        ]);
    }
}
