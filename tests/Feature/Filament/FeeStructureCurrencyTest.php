<?php

declare(strict_types=1);

namespace Modules\Memberships\Tests\Feature\Filament;

use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Modules\Memberships\Filament\Resources\FeeStructureResource;
use Modules\Memberships\Filament\Resources\FeeStructureResource\Pages\CreateFeeStructure;
use Modules\Memberships\Infrastructure\Persistence\Eloquent\Models\FeeStructureModel;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\Modules\InteractsWithModulePanel;
use Tests\Support\Modules\ModuleTestCase;

/**
 * A tariff's currency is an ISO 4217 code: three letters, kept in capitals, so the fees offered to
 * other modules never carry one the core refuses (memberships#116).
 */
final class FeeStructureCurrencyTest extends ModuleTestCase
{
    use InteractsWithModulePanel;

    protected ?string $moduleName = 'memberships';

    protected bool $autoEnableModule = true;

    protected function setUp(): void
    {
        parent::setUp();

        $this->registerOnAdminPanel([FeeStructureResource::class]);
        $this->actingAsPanelAdmin();
    }

    public function test_a_currency_in_lower_case_is_saved_in_capitals(): void
    {
        $this->create('usd')->assertHasNoFormErrors();

        $this->assertSame('USD', FeeStructureModel::query()->sole()->currency);
    }

    #[DataProvider('invalidCurrencies')]
    public function test_a_currency_that_is_not_three_letters_is_refused(string $currency): void
    {
        $this->create($currency)->assertHasFormErrors(['currency']);

        $this->assertSame(0, FeeStructureModel::query()->count());
    }

    /**
     * @return array<string, array{string}>
     */
    public static function invalidCurrencies(): array
    {
        return [
            'two letters' => ['EU'],
            'a digit' => ['E1R'],
            'an accented letter' => ['EUŔ'],
            'a trailing newline' => ["EUR\n"],
        ];
    }

    /**
     * @return Testable<CreateFeeStructure>
     */
    private function create(string $currency): Testable
    {
        return Livewire::test(CreateFeeStructure::class)
            ->fillForm([
                'member_type' => 'regular',
                'period_type' => 'calendar_year',
                'amount' => '30',
                'currency' => $currency,
                'valid_from' => '2026-01-01',
                'is_default' => false,
            ])
            ->call('create');
    }
}
