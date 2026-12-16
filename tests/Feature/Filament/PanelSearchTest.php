<?php

declare(strict_types=1);

namespace Modules\Memberships\Tests\Feature\Filament;

use Filament\GlobalSearch\GlobalSearchResult;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Collection;
use Modules\Memberships\Domain\Enums\MemberStatus;
use Modules\Memberships\Domain\Enums\MemberType;
use Modules\Memberships\Filament\Resources\MemberResource;
use Modules\Memberships\Infrastructure\Persistence\Eloquent\Models\MemberModel;
use Modules\Memberships\MembershipsServiceProvider;
use Tests\Support\Authorization\CreatesUsersWithPermissions;
use Tests\Support\Filament\AdminPanel;
use Tests\Support\Filament\AssertsGlobalSearchConvention;
use Tests\Support\Modules\InteractsWithModulePanel;
use Tests\Support\Modules\ModuleTestCase;

/**
 * The panel search (Cmd/Ctrl+K) finds members (memberships#110) by name, surnames, member number
 * and email, with the same query and permission as the list; fee structures stay out on purpose.
 */
final class PanelSearchTest extends ModuleTestCase
{
    use AssertsGlobalSearchConvention;
    use CreatesUsersWithPermissions;
    use InteractsWithModulePanel;

    protected ?string $moduleName = 'memberships';

    protected bool $autoEnableModule = true;

    protected function setUp(): void
    {
        parent::setUp();

        $this->registerOnAdminPanel(array_values((new MembershipsServiceProvider($this->app))->registerFilamentResources()));
        $this->actingAsPanelAdmin();
    }

    public function test_every_resource_says_how_the_panel_search_finds_it(): void
    {
        $this->assertPanelResourcesDeclareGlobalSearch('Modules\\Memberships\\');
    }

    public function test_a_member_is_found_by_first_name_and_by_surnames(): void
    {
        $this->member('Lucía', 'Prado Vega');

        $this->assertSame(['Lucía Prado Vega'], $this->titles($this->search('Lucía')));
        $this->assertSame(['Lucía Prado Vega'], $this->titles($this->search('Prado')));
    }

    public function test_a_member_is_found_by_member_number_and_email(): void
    {
        $this->member('Lucía', 'Prado', number: '2025-0042', email: 'lucia@example.test');

        $this->assertSame(['Lucía Prado'], $this->titles($this->search('2025-0042')));
        $this->assertSame(['Lucía Prado'], $this->titles($this->search('lucia@example')));
    }

    public function test_the_result_is_titled_by_the_full_name_with_number_and_status(): void
    {
        $this->member('Lucía', 'Prado', number: '2025-0042', status: MemberStatus::Suspended);

        $result = $this->only($this->search('Prado'));

        $this->assertSame('Lucía Prado', $this->title($result));
        $this->assertSame([
            __('memberships::memberships.fields.member_number') => '2025-0042',
            __('memberships::memberships.fields.status') => MemberStatus::Suspended->label(),
        ], $result->details);
    }

    public function test_a_deleted_member_is_not_found(): void
    {
        $this->member('Lucía', 'Prado')->delete();

        $this->assertSame([], $this->titles($this->search('Prado')));
    }

    public function test_phone_address_and_notes_are_not_searched(): void
    {
        MemberModel::create([
            'first_name' => 'Lucía',
            'last_name' => 'Prado',
            'phone' => '600123456',
            'address' => 'Calle Mayor 7',
            'notes' => 'alergia al marisco',
            'member_type' => MemberType::Regular,
            'status' => MemberStatus::Active,
            'joined_at' => now(),
        ]);

        foreach (['600123456', 'Calle Mayor', 'marisco'] as $term) {
            $this->assertSame([], $this->titles($this->search($term)), $term);
        }
    }

    public function test_whoever_may_edit_members_opens_the_edit_page(): void
    {
        $member = $this->member('Lucía', 'Prado');

        $result = $this->only($this->search('Prado'));

        $this->assertSame(MemberResource::getUrl('edit', ['record' => $member]), $result->url);
    }

    public function test_whoever_may_only_view_members_goes_back_to_the_list_searched_by_name(): void
    {
        $this->actingAs($this->editorWithPermissions(['memberships:members.view_any']));
        $this->member('Lucía', 'Prado');

        $result = $this->only($this->search('Prado'));

        $this->assertSame(MemberResource::getUrl('index', ['search' => 'Lucía Prado']), $result->url);
    }

    public function test_nobody_without_the_members_permission_finds_them(): void
    {
        $this->actingAs($this->editorWithPermissions(['events.view_any']));
        $this->member('Lucía', 'Prado');

        $this->assertSame([], $this->titles($this->search('Prado')));
    }

    private function member(
        string $firstName,
        string $lastName,
        ?string $number = null,
        ?string $email = null,
        MemberStatus $status = MemberStatus::Active,
    ): MemberModel {
        return MemberModel::create([
            'member_number' => $number,
            'first_name' => $firstName,
            'last_name' => $lastName,
            'email' => $email,
            'member_type' => MemberType::Regular,
            'status' => $status,
            'joined_at' => now(),
        ]);
    }

    /**
     * @return array<string, list<GlobalSearchResult>>
     */
    private function search(string $query): array
    {
        $provider = AdminPanel::get()->getGlobalSearchProvider();
        $this->assertNotNull($provider);
        $results = $provider->getResults($query);
        $this->assertNotNull($results);

        $groups = [];

        foreach ($results->getCategories() as $group => $groupResults) {
            $groups[(string) $group] = array_values(array_filter(
                $groupResults instanceof Collection ? $groupResults->all() : (array) $groupResults,
                static fn (mixed $result): bool => $result instanceof GlobalSearchResult,
            ));
        }

        return $groups;
    }

    /**
     * @param  array<string, list<GlobalSearchResult>>  $results
     * @return list<string>
     */
    private function titles(array $results): array
    {
        return array_map($this->title(...), $results[mb_ucfirst(MemberResource::getPluralModelLabel())] ?? []);
    }

    /**
     * @param  array<string, list<GlobalSearchResult>>  $results
     */
    private function only(array $results): GlobalSearchResult
    {
        $group = $results[mb_ucfirst(MemberResource::getPluralModelLabel())] ?? [];
        $this->assertCount(1, $group);

        return $group[0];
    }

    private function title(GlobalSearchResult $result): string
    {
        return $result->title instanceof Htmlable ? $result->title->toHtml() : $result->title;
    }
}
