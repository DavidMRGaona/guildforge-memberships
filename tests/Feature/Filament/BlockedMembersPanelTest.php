<?php

declare(strict_types=1);

namespace Modules\Memberships\Tests\Feature\Filament;

use App\Application\Privacy\Services\RetentionPolicyInterface;
use App\Domain\Privacy\Enums\RetentionPeriodKey;
use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use Filament\Actions\Testing\TestAction;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Livewire\Component;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Modules\Memberships\Domain\Enums\MemberStatus;
use Modules\Memberships\Filament\RelationManagers\FeesRelationManager;
use Modules\Memberships\Filament\RelationManagers\MembershipsRelationManager;
use Modules\Memberships\Filament\Resources\FeeStructureResource;
use Modules\Memberships\Filament\Resources\MemberResource;
use Modules\Memberships\Filament\Resources\MemberResource\Pages\CreateMember;
use Modules\Memberships\Filament\Resources\MemberResource\Pages\EditMember;
use Modules\Memberships\Filament\Resources\MemberResource\Pages\ListMembers;
use Modules\Memberships\Filament\Widgets\ExpiringMembershipsWidget;
use Modules\Memberships\Filament\Widgets\OverdueFeesWidget;
use Modules\Memberships\Infrastructure\Persistence\Eloquent\Models\MemberModel;
use Modules\Memberships\Infrastructure\Persistence\Eloquent\Models\MembershipFeeModel;
use Modules\Memberships\Tests\Support\CreatesBlockedMembers;
use Tests\Support\Modules\InteractsWithModulePanel;
use Tests\Support\Modules\ModuleTestCase;
use Tests\Support\Privacy\FakeRetentionPolicy;

require_once __DIR__.'/../../Support/CreatesBlockedMembers.php';

/** The records of whoever left, in the panel (memberships#122): only for `members.view_blocked`, and read-only. */
final class BlockedMembersPanelTest extends ModuleTestCase
{
    use CreatesBlockedMembers;
    use InteractsWithModulePanel;

    private const array SECRETARY = ['memberships:members.view_any', 'memberships:members.view', 'memberships:members.create', 'memberships:members.update', 'memberships:members.delete', 'memberships:fees.view_any', 'memberships:fees.manage'];

    private const array GUARDIAN = [...self::SECRETARY, 'memberships:members.view_blocked'];

    private const array NEW_MEMBER = ['first_name' => 'Lucía', 'last_name' => 'Prado', 'member_type' => 'regular', 'status' => 'active', 'joined_at' => '2026-01-10 10:00:00'];

    protected ?string $moduleName = 'memberships';

    protected bool $autoEnableModule = true;

    protected function setUp(): void
    {
        parent::setUp();

        $this->registerOnAdminPanel([MemberResource::class, FeeStructureResource::class]);
    }

    public function test_without_the_permission_a_blocked_record_does_not_exist(): void
    {
        [$stays, $left] = $this->oneStaysAndOneLeft();
        $this->actingAs($this->viewerWith(self::SECRETARY));

        $list = Livewire::test(ListMembers::class)
            ->assertCanSeeTableRecords([$stays])
            ->assertCanNotSeeTableRecords([$left])
            ->searchTable('Prado')
            ->assertCanNotSeeTableRecords([$left]);
        $this->assertFalse($this->tableOf($list)->getFilter('blocked')?->isVisible() ?? false);

        // A forged filter finds nothing either
        Livewire::test(ListMembers::class)
            ->set('tableFilters.blocked.value', '1')
            ->assertCanNotSeeTableRecords([$left]);

        Livewire::test(EditMember::class, ['record' => $left->getRouteKey()])->assertNotFound();
    }

    public function test_the_policy_refuses_a_blocked_record_without_the_permission(): void
    {
        [$stays, $left] = $this->oneStaysAndOneLeft();
        $secretary = $this->viewerWith(self::SECRETARY);
        $guardian = $this->viewerWith(self::GUARDIAN);

        foreach (['view', 'update', 'delete', 'restore', 'forceDelete'] as $ability) {
            $this->assertTrue($secretary->can($ability, $stays), $ability);
            $this->assertFalse($secretary->can($ability, $left), $ability);
            $this->assertTrue($guardian->can($ability, $left), $ability);
        }

        $this->assertFalse($secretary->can('reactivate', $left));
        $this->assertTrue($guardian->can('reactivate', $left));
        $this->assertFalse($guardian->can('reactivate', $stays));
        // The permission alone opens nothing
        $this->assertFalse($this->viewerWith(['memberships:members.view_blocked'])->can('viewBlocked', MemberModel::class));
    }

    public function test_whoever_may_see_them_asks_with_the_filter(): void
    {
        [$stays, $left] = $this->oneStaysAndOneLeft();
        $this->actingAs($this->viewerWith(self::GUARDIAN));

        Livewire::test(ListMembers::class)
            ->assertCanSeeTableRecords([$stays])
            ->assertCanNotSeeTableRecords([$left])
            ->filterTable('blocked', '1')
            ->assertCanSeeTableRecords([$left])
            ->assertCanNotSeeTableRecords([$stays])
            ->filterTable('blocked', '0')
            ->assertCanSeeTableRecords([$stays, $left]);
    }

    public function test_a_deleted_or_anonymized_record_never_reads_as_an_active_one(): void
    {
        [$stays, $left] = $this->oneStaysAndOneLeft();
        $stays->delete();
        $this->stored($left)->forceFill(['anonymized_at' => now()])->saveQuietly();
        $this->actingAsPanelAdmin();

        Livewire::test(ListMembers::class)
            ->filterTable('blocked', '1')
            ->assertTableColumnFormattedStateSet('status', 'Borrado', $this->stored($stays))
            ->assertTableColumnFormattedStateSet('status', 'Anonimizado', $this->stored($left));
    }

    public function test_the_panel_search_never_finds_them(): void
    {
        $this->oneStaysAndOneLeft();

        foreach ([self::SECRETARY, self::GUARDIAN] as $permissions) {
            $this->actingAs($this->viewerWith($permissions));
            $this->assertCount(0, MemberResource::getGlobalSearchResults('Prado'));
            $this->assertCount(1, MemberResource::getGlobalSearchResults('Quiroga'));
        }
    }

    public function test_the_widgets_leave_them_out(): void
    {
        [$stays, $left] = $this->oneStaysAndOneLeft();
        $this->actingAsPanelAdmin();
        $fee = static fn (MemberModel $member): MembershipFeeModel => MembershipFeeModel::query()->withBlocked()->whereIn('membership_id', $member->memberships()->pluck('id'))->sole();

        Livewire::test(OverdueFeesWidget::class)
            ->assertCanSeeTableRecords([$fee($stays)])
            ->assertCanNotSeeTableRecords([$fee($left)]);
        Livewire::test(ExpiringMembershipsWidget::class)
            ->assertCanSeeTableRecords($stays->memberships()->get())
            ->assertCanNotSeeTableRecords($left->memberships()->get());
    }

    public function test_a_blocked_record_opens_read_only_with_its_history(): void
    {
        [, $left] = $this->oneStaysAndOneLeft();
        $this->actingAs($this->viewerWith(self::GUARDIAN));

        Livewire::test(EditMember::class, ['record' => $left->getRouteKey()])
            ->assertOk()
            ->assertSee('Ficha bloqueada')
            ->assertActionVisible('reactivate')
            ->assertActionHidden('delete')
            ->assertActionHidden('restore')
            ->fillForm(['first_name' => 'Otra'])
            ->call('save');
        $this->assertSame('Lucía', $this->stored($left)->first_name);

        foreach ([MembershipsRelationManager::class, FeesRelationManager::class] as $manager) {
            $tab = Livewire::test($manager, ['ownerRecord' => $left, 'pageClass' => EditMember::class]);
            $instance = $tab->instance();
            $this->assertInstanceOf(RelationManager::class, $instance);
            $this->assertTrue($instance->isReadOnly());
            $this->assertSame(1, $instance->getAllTableRecordsCount());
        }
    }

    public function test_reactivating_brings_the_member_back_with_everything(): void
    {
        [, $left] = $this->oneStaysAndOneLeft();
        $this->actingAs($this->viewerWith(self::GUARDIAN));

        Livewire::test(ListMembers::class)
            ->filterTable('blocked', '1')
            ->callAction(TestAction::make('reactivate')->table($left))
            ->assertNotified();

        $member = MemberModel::query()->findOrFail($left->id);
        $this->assertSame([MemberStatus::Active, null, $left->member_number], [$member->status, $member->left_on, $member->member_number]);
        $this->assertCount(1, $member->fees);
    }

    public function test_an_anonymized_record_can_neither_be_reactivated_nor_restored(): void
    {
        [, $left] = $this->oneStaysAndOneLeft();
        $left->delete();
        $this->stored($left)->forceFill(['anonymized_at' => now()])->saveQuietly();
        $this->actingAsPanelAdmin();

        Livewire::test(EditMember::class, ['record' => $left->getRouteKey()])
            ->assertOk()
            ->assertActionHidden('reactivate')
            ->assertActionHidden('restore');
        $this->assertFalse($this->tableOf(Livewire::test(ListMembers::class)->filterTable('blocked', '1'))->isRecordSelectable($this->stored($left)));
    }

    public function test_marking_a_member_as_left_blocks_the_record_with_the_day_given(): void
    {
        [$stays] = $this->oneStaysAndOneLeft();
        $this->actingAs($this->viewerWith(self::SECRETARY));

        Livewire::test(EditMember::class, ['record' => $stays->getRouteKey()])
            ->fillForm(['status' => 'inactive', 'left_on' => now()->subDays(10)->toDateString()])
            ->assertFormFieldHidden('retention_over')
            ->call('save')
            ->assertActionMounted('confirmLeaving')
            ->tap(fn () => $this->assertFalse($this->stored($stays)->isBlocked(), 'Nothing is saved before confirming'))
            ->callMountedAction()
            ->assertHasNoFormErrors();

        $this->assertSame(now()->subDays(10)->toDateString(), $this->stored($stays)->left_on?->toDateString());
        $this->assertNull(MemberModel::query()->find($stays->id));
    }

    public function test_a_day_to_come_is_refused(): void
    {
        [$stays] = $this->oneStaysAndOneLeft();
        $this->actingAsPanelAdmin();

        Livewire::test(EditMember::class, ['record' => $stays->getRouteKey()])
            ->fillForm(['status' => 'inactive', 'left_on' => now()->addDays(3)->toDateString()])
            ->call('save')
            ->assertHasFormErrors(['left_on']);
    }

    /** The next nightly run would anonymize it, which is not undone */
    public function test_a_day_past_the_retention_period_needs_the_box(): void
    {
        [$stays] = $this->oneStaysAndOneLeft();
        $this->actingAsPanelAdmin();
        $page = Livewire::test(EditMember::class, ['record' => $stays->getRouteKey()])
            ->fillForm(['joined_at' => '1999-01-01 10:00:00', 'status' => 'expelled', 'left_on' => '2001-01-01'])
            ->assertFormFieldVisible('retention_over')
            ->call('save')
            ->assertHasFormErrors(['retention_over'])
            ->assertSee('Marca la casilla para continuar');
        $this->assertFalse($this->stored($stays)->isBlocked());

        $page->fillForm(['retention_over' => true])->call('save')->callMountedAction()->assertHasNoFormErrors();
        $this->assertTrue($this->stored($stays)->isBlocked());
    }

    /** The run at midnight already finds it over, before anybody can take it back */
    public function test_a_period_that_ends_tonight_needs_the_box_too(): void
    {
        $this->travelTo('2026-12-23 12:00:00');
        [$stays] = $this->oneStaysAndOneLeft();
        $this->actingAsPanelAdmin();

        Livewire::test(EditMember::class, ['record' => $stays->getRouteKey()])
            ->fillForm(['joined_at' => '1999-01-01 10:00:00', 'status' => 'expelled', 'left_on' => '2020-12-25'])
            ->assertFormFieldHidden('retention_over')
            ->fillForm(['left_on' => '2020-12-24'])
            ->assertFormFieldVisible('retention_over')
            ->call('save')
            ->assertHasFormErrors(['retention_over']);
        $this->assertFalse($this->stored($stays)->isBlocked());
    }

    /** Only a forged request sends one */
    public function test_what_is_not_a_day_is_an_error_of_the_field(): void
    {
        [$stays] = $this->oneStaysAndOneLeft();
        $this->actingAsPanelAdmin();

        foreach (['abc', '31/12/2025', ['2025-03-01'], '0000-00-00'] as $value) {
            Livewire::test(EditMember::class, ['record' => $stays->getRouteKey()])
                ->fillForm(['status' => 'inactive'])
                ->set('data.left_on', $value)
                ->call('save')
                ->assertHasFormErrors(['left_on']);
        }

        Livewire::test(EditMember::class, ['record' => $stays->getRouteKey()])
            ->fillForm(['status' => 'inactive', 'left_on' => now()->toDateString()])
            ->set('data.joined_at', 'abc')
            ->call('save')
            ->assertHasFormErrors(['joined_at']);
        $this->assertFalse($this->stored($stays)->isBlocked());
    }

    public function test_the_box_is_asked_too_when_the_period_cannot_be_read(): void
    {
        [$stays] = $this->oneStaysAndOneLeft();
        $this->app->instance(RetentionPolicyInterface::class, FakeRetentionPolicy::failing());
        $this->actingAsPanelAdmin();

        Livewire::test(EditMember::class, ['record' => $stays->getRouteKey()])
            ->fillForm(['status' => 'expelled', 'left_on' => now()->subDay()->toDateString()])
            ->assertFormFieldVisible('retention_over')
            // There may be no period at all: nothing says that there is one
            ->assertSee('si lo hay y ha terminado o termina esta noche')
            ->assertDontSee('termina esta noche: la ficha')
            ->fillForm(['retention_over' => true])
            ->call('save')
            ->assertActionMounted('confirmLeaving')
            ->assertMountedActionModalSee('Si lo tiene, al terminar se anonimiza')
            ->assertMountedActionModalDontSee('empezará a contar');
    }

    /** memberships#145: no night will empty it, so there is nothing to accept */
    public function test_the_box_is_not_asked_while_the_period_is_off_and_the_dialog_promises_no_end(): void
    {
        [$stays] = $this->oneStaysAndOneLeft();
        $this->app->instance(RetentionPolicyInterface::class, FakeRetentionPolicy::defaults()->disabled(RetentionPeriodKey::FormerMembers));
        $this->actingAsPanelAdmin();

        Livewire::test(EditMember::class, ['record' => $stays->getRouteKey()])
            ->fillForm(['joined_at' => '1999-01-01 10:00:00', 'status' => 'expelled', 'left_on' => '2001-01-01'])
            ->assertFormFieldHidden('retention_over')
            ->call('save')
            ->assertActionMounted('confirmLeaving')
            ->assertMountedActionModalSee('sin fecha de fin')
            ->assertMountedActionModalDontSee('se anonimiza')
            ->callMountedAction()
            ->assertHasNoFormErrors();
        $this->assertSame('2001-01-01', $this->stored($stays)->left_on?->toDateString());

        Livewire::test(ListMembers::class)
            ->mountAction(TestAction::make('delete')->table($this->memberWith(['email' => 'otra@example.test'])))
            ->assertMountedActionModalSee('sin fecha de fin');
    }

    public function test_nobody_gets_a_second_record_when_theirs_is_blocked(): void
    {
        $account = UserModel::factory()->create();
        [, $left] = $this->oneStaysAndOneLeft();
        $left->update(['user_id' => $account->id]);
        $this->actingAs($this->viewerWith(self::SECRETARY));
        $form = [...self::NEW_MEMBER, 'joined_at' => now()];

        foreach ([['email' => 'LUCIA@example.test'], ['user_id' => $account->id]] as $same) {
            Livewire::test(CreateMember::class)
                ->fillForm([...$form, ...$same])
                ->call('create')
                ->assertNotified(__('memberships::memberships.blocked_exists.title'));
        }

        $this->assertSame(2, MemberModel::everyRecord()->count());

        Livewire::test(CreateMember::class)->fillForm([...$form, 'email' => 'otra@example.test'])->call('create')->assertHasNoFormErrors();
        $this->assertSame(3, MemberModel::everyRecord()->count());
    }

    public function test_whoever_sees_blocked_records_may_say_it_is_somebody_else(): void
    {
        $this->oneStaysAndOneLeft();
        $this->actingAs($this->viewerWith(self::GUARDIAN));

        $page = Livewire::test(CreateMember::class)
            ->fillForm([...self::NEW_MEMBER, 'email' => 'LUCIA@example.test'])
            ->call('create')
            ->assertActionMounted('confirmSomebodyElse');
        $this->assertSame(2, MemberModel::everyRecord()->count());

        $page->callMountedAction()->assertHasNoFormErrors();
        $this->assertSame(3, MemberModel::everyRecord()->count());
    }

    public function test_saying_it_is_somebody_else_and_that_they_left_asks_both(): void
    {
        $this->oneStaysAndOneLeft();
        $this->actingAs($this->viewerWith(self::GUARDIAN));

        Livewire::test(CreateMember::class)
            ->fillForm([...self::NEW_MEMBER, 'email' => 'lucia@example.test', 'status' => 'inactive', 'left_on' => now()->toDateString()])
            ->call('create')
            ->assertActionMounted('confirmSomebodyElse')
            ->callMountedAction()
            ->assertActionMounted('confirmLeaving')
            ->callMountedAction();

        $this->assertSame(3, MemberModel::everyRecord()->count());
    }

    public function test_editing_a_member_brings_no_second_record_either(): void
    {
        $account = UserModel::factory()->create();
        [$stays, $left] = $this->oneStaysAndOneLeft();
        $left->update(['user_id' => $account->id]);

        $this->actingAs($this->viewerWith(self::SECRETARY));

        foreach ([['email' => 'lucia@example.test'], ['user_id' => $account->id]] as $same) {
            Livewire::test(EditMember::class, ['record' => $stays->getRouteKey()])
                ->fillForm($same)
                ->call('save')
                ->assertNotified(__('memberships::memberships.blocked_exists.title'));
        }

        $this->assertSame(['ines@example.test', null], [$this->stored($stays)->email, $this->stored($stays)->user_id]);

        $this->actingAs($this->viewerWith(self::GUARDIAN));
        Livewire::test(EditMember::class, ['record' => $stays->getRouteKey()])
            ->fillForm(['email' => 'lucia@example.test'])
            ->call('save')
            ->assertActionMounted('confirmSomebodyElse')
            ->callMountedAction()
            ->assertHasNoFormErrors();
        $this->assertSame('lucia@example.test', $this->stored($stays)->email);

        // Saved once, it is not asked about again
        $this->actingAs($this->viewerWith(self::SECRETARY));
        Livewire::test(EditMember::class, ['record' => $stays->getRouteKey()])
            ->fillForm(['phone' => '600999999'])
            ->call('save')
            ->assertHasNoFormErrors();
        $this->assertSame('600999999', $this->stored($stays)->phone);
    }

    public function test_the_notice_never_says_the_other_one_left(): void
    {
        $said = mb_strtolower(__('memberships::memberships.blocked_exists.title').' '.__('memberships::memberships.blocked_exists.body'));

        foreach (['baja', 'bloquead', 'inactiv', 'reactiv', 'exsoci'] as $hint) {
            $this->assertStringNotContainsString($hint, $said);
        }
    }

    public function test_nobody_leaves_before_joining(): void
    {
        [$stays] = $this->oneStaysAndOneLeft();
        $this->actingAsPanelAdmin();
        $page = Livewire::test(EditMember::class, ['record' => $stays->getRouteKey()]);
        $page->fillForm(['joined_at' => '2026-03-10 10:00:00', 'status' => 'inactive', 'left_on' => '2026-03-09'])
            ->call('save')
            ->assertHasFormErrors(['left_on']);
        $this->assertFalse($this->stored($stays)->isBlocked());

        $page->fillForm(['left_on' => '2026-03-10'])->call('save')->assertActionMounted('confirmLeaving');
    }

    public function test_creating_another_after_confirming_still_creates_another(): void
    {
        $this->actingAsPanelAdmin();

        Livewire::test(CreateMember::class)
            ->fillForm([...self::NEW_MEMBER, 'status' => 'inactive'])
            ->call('createAnother')
            ->assertActionMounted('confirmLeaving')
            ->callMountedAction()
            ->assertNoRedirect()
            ->assertSchemaStateSet(['first_name' => null, 'status' => 'active']);
        $this->assertSame(1, MemberModel::everyRecord()->count());

        Livewire::test(CreateMember::class)
            ->fillForm([...self::NEW_MEMBER, 'status' => 'inactive'])
            ->call('create')
            ->callMountedAction()
            ->assertRedirect(MemberResource::getUrl('index'));
    }

    public function test_a_record_without_the_day_shows_the_one_that_counts(): void
    {
        [, $left] = $this->oneStaysAndOneLeft();
        $left->memberships()->update(['end_date' => '2024-05-20', 'status' => 'expired']);
        $this->forgetLeavingDay($left, '2020-01-01 10:00:00');
        $this->actingAsPanelAdmin();

        Livewire::test(EditMember::class, ['record' => $left->getRouteKey()])->assertSchemaStateSet(['left_on' => '2024-05-20']);
        Livewire::test(ListMembers::class)
            ->filterTable('blocked', '1')
            ->assertTableColumnFormattedStateSet('left_on', '20/05/2024', $this->stored($left));
    }

    public function test_a_page_left_open_stops_working_once_the_record_is_blocked(): void
    {
        [$stays] = $this->oneStaysAndOneLeft();
        $this->actingAs($this->viewerWith(self::SECRETARY));
        $page = Livewire::test(EditMember::class, ['record' => $stays->getRouteKey()]);
        $tab = Livewire::test(FeesRelationManager::class, ['ownerRecord' => $stays, 'pageClass' => EditMember::class]);

        MemberModel::query()->findOrFail($stays->id)->update(['status' => 'inactive']);

        $page->call('save')->assertNotFound();
        $tab->call('$refresh')->assertNotFound();
    }

    public function test_the_status_filter_offers_only_who_belongs(): void
    {
        $this->actingAsPanelAdmin();
        $filter = $this->tableOf(Livewire::test(ListMembers::class))->getFilter('status');

        $this->assertInstanceOf(SelectFilter::class, $filter);
        $this->assertSame(['active', 'suspended'], array_keys($filter->getOptions()));
    }

    /**
     * @param  Testable<covariant Component>  $list
     */
    private function tableOf(Testable $list): Table
    {
        $page = $list->instance();
        $this->assertInstanceOf(ListMembers::class, $page);

        return $page->getTable();
    }

    /**
     * @return array{MemberModel, MemberModel}
     */
    private function oneStaysAndOneLeft(): array
    {
        $dates = [now()->startOfYear()->toDateString(), now()->addDays(5)->toDateString()];
        $fee = ['due_date' => now()->subDays(5)->toDateString()];
        $stays = $this->memberWith(['first_name' => 'Inés', 'last_name' => 'Quiroga', 'email' => 'ines@example.test']);
        $this->periodOf($stays, $dates[0], $dates[1], fee: $fee);
        $left = $this->memberWith();
        $this->periodOf($left, $dates[0], $dates[1], fee: $fee);
        $left->update(['status' => 'inactive']);

        return [$stays, $left];
    }
}
