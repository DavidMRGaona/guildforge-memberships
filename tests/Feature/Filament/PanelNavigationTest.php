<?php

declare(strict_types=1);

namespace Modules\Memberships\Tests\Feature\Filament;

use App\Application\Modules\DTOs\NavigationItemDTO;
use App\Filament\Clusters\SettingsCluster;
use App\Filament\Support\PanelNavigationGroup;
use Modules\Memberships\Filament\Pages\MembershipSettings;
use Modules\Memberships\Filament\Resources\FeeStructureResource;
use Modules\Memberships\Filament\Resources\MemberResource;
use Modules\Memberships\MembershipsServiceProvider;
use Tests\Support\Modules\InteractsWithModulePanel;
use Tests\Support\Modules\ModuleTestCase;

/**
 * The panel menu is grouped by task (core#409): members sit in «Asociación» (core#928) with the fee
 * structures under them, and the settings join the «Configuración» cluster.
 */
final class PanelNavigationTest extends ModuleTestCase
{
    use InteractsWithModulePanel;

    protected ?string $moduleName = 'memberships';

    protected bool $autoEnableModule = true;

    protected function setUp(): void
    {
        parent::setUp();

        $this->registerOnAdminPanel(
            [MemberResource::class, FeeStructureResource::class],
            [MembershipSettings::class],
        );
        $this->actingAsPanelAdmin();
    }

    public function test_members_sit_in_the_association_group_in_their_own_slot(): void
    {
        $this->assertSame(PanelNavigationGroup::Association->getLabel(), MemberResource::getNavigationGroup());
        $this->assertSame(10, MemberResource::getNavigationSort());
        $this->assertSame('Socios', MemberResource::getNavigationLabel());
        $this->assertNull(MemberResource::getNavigationParentItem());
    }

    public function test_fee_structures_are_a_child_of_members_in_the_same_group(): void
    {
        $this->assertSame(PanelNavigationGroup::Association->getLabel(), FeeStructureResource::getNavigationGroup());
        $this->assertSame(MemberResource::getNavigationLabel(), FeeStructureResource::getNavigationParentItem());
        $this->assertSame('Tarifas', FeeStructureResource::getNavigationLabel());
    }

    public function test_the_registered_navigation_items_follow_the_association_group(): void
    {
        $items = (new MembershipsServiceProvider($this->app))->registerNavigation();

        $this->assertCount(2, $items);
        $this->assertSame(
            [PanelNavigationGroup::Association->getLabel(), PanelNavigationGroup::Association->getLabel()],
            array_map(static fn (NavigationItemDTO $item): string => $item->group, $items),
        );
        $this->assertSame([10, 11], array_map(static fn (NavigationItemDTO $item): int => $item->sort, $items));
    }

    public function test_settings_join_the_settings_cluster(): void
    {
        $this->assertSame(SettingsCluster::class, MembershipSettings::getCluster());
        $this->assertSame(170, MembershipSettings::getNavigationSort());
        $this->assertSame('Socios', MembershipSettings::getNavigationLabel());
        $this->assertNull(MembershipSettings::getNavigationGroup());
        $this->assertSame('Sistema', SettingsCluster::getNavigationGroup());
        $this->assertStringStartsWith('/admin/configuracion/', (string) parse_url(MembershipSettings::getUrl(), PHP_URL_PATH));
    }

    public function test_the_panel_menu_shows_members_under_the_association_group(): void
    {
        $this->get(MemberResource::getUrl())
            ->assertOk()
            ->assertSeeInOrder([PanelNavigationGroup::Association->getLabel(), 'Socios']);
    }
}
