<?php

declare(strict_types=1);

namespace Modules\Memberships\Tests\Feature\Filament;

use App\Application\Authorization\Services\AuthorizationServiceInterface;
use App\Domain\Impersonation\Enums\ImpersonationMode;
use App\Infrastructure\Impersonation\ImpersonationContext;
use App\Infrastructure\Persistence\Eloquent\Models\PermissionModel;
use App\Infrastructure\Persistence\Eloquent\Models\RoleModel;
use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use Closure;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\Testing\TestAction;
use Filament\Notifications\Livewire\Notifications;
use Filament\Notifications\Notification;
use Filament\Notifications\NotificationMailbox;
use Filament\Tables\Table;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Modules\Memberships\Domain\Enums\MemberRestorationOutcome;
use Modules\Memberships\Filament\RelationManagers\FeesRelationManager;
use Modules\Memberships\Filament\RelationManagers\MembershipsRelationManager;
use Modules\Memberships\Filament\Resources\FeeStructureResource;
use Modules\Memberships\Filament\Resources\MemberResource;
use Modules\Memberships\Filament\Resources\MemberResource\Pages\EditMember;
use Modules\Memberships\Filament\Resources\MemberResource\Pages\ListMembers;
use Modules\Memberships\Infrastructure\Persistence\Eloquent\Models\MemberModel;
use Modules\Memberships\Infrastructure\Persistence\Eloquent\Models\MembershipFeeModel;
use Modules\Memberships\Infrastructure\Persistence\Eloquent\Models\MembershipModel;
use Modules\Memberships\Infrastructure\Privacy\FormerMemberAnonymizer;
use Modules\Memberships\Infrastructure\Privacy\MemberRestorer;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\Modules\InteractsWithModulePanel;
use Tests\Support\Modules\ModuleTestCase;

/**
 * Deleted members can be listed and restored from the panel with the permission that
 * deletes them, and what hangs from them (memberships, fees, payments) is left alone.
 */
final class RestoreMembersTest extends ModuleTestCase
{
    use InteractsWithModulePanel;

    private const string VIEW_BLOCKED = 'memberships:members.view_blocked';

    private const string DELETE_PERMISSION = 'memberships:members.delete';

    protected ?string $moduleName = 'memberships';

    protected bool $autoEnableModule = true;

    protected function setUp(): void
    {
        parent::setUp();

        $this->registerOnAdminPanel([MemberResource::class, FeeStructureResource::class]);
    }

    public function test_deleted_members_are_hidden_until_the_deleted_filter_is_chosen(): void
    {
        $this->actingAsPanelAdmin();
        $active = $this->member('0001');
        $deleted = $this->member('0002');
        $deleted->delete();

        Livewire::test(ListMembers::class)
            ->assertCanSeeTableRecords([$active])
            ->assertCanNotSeeTableRecords([$deleted])
            ->filterTable('blocked', false)
            ->assertCanSeeTableRecords([$active, $deleted])
            ->filterTable('blocked', true)
            ->assertCanSeeTableRecords([$deleted])
            ->assertCanNotSeeTableRecords([$active]);
    }

    public function test_restoring_a_member_from_the_list_brings_it_back(): void
    {
        $this->actingAsPanelAdmin();
        $member = $this->member('0001');
        $member->delete();

        Livewire::test(ListMembers::class)
            ->filterTable('blocked', true)
            ->callAction(TestAction::make('restore')->table($member))
            ->assertNotified();

        $this->assertFalse($this->reload($member)->trashed());
        Livewire::test(ListMembers::class)->assertCanSeeTableRecords([$member]);
    }

    public function test_restoring_a_member_leaves_its_memberships_fees_and_payments_as_they_were(): void
    {
        $this->actingAsPanelAdmin();
        $member = $this->member('0001');
        [$membership, $fee] = $this->membershipWithPaidFee($member);
        $member->delete();

        $this->assertSame(1, MembershipModel::query()->withBlocked()->where('member_id', $member->id)->count());
        $this->assertNotNull($this->reloadFee($fee)->paid_at);

        Livewire::test(ListMembers::class)
            ->filterTable('blocked', true)
            ->callAction(TestAction::make('restore')->table($member));

        $this->assertSame(1, MembershipModel::query()->where('member_id', $member->id)->count());
        $this->assertNotNull($this->reloadFee($fee)->paid_at);
        $this->assertSame(1, MembershipFeeModel::query()->where('membership_id', $membership->id)->count());
    }

    public function test_a_member_can_be_restored_in_bulk(): void
    {
        $this->actingAsPanelAdmin();
        $first = $this->member('0001');
        $second = $this->member('0002');
        $first->delete();
        $second->delete();

        Livewire::test(ListMembers::class)
            ->filterTable('blocked', true)
            ->selectTableRecords([$first->getKey(), $second->getKey()])
            ->callAction(TestAction::make('restore')->table()->bulk())
            ->assertNotified();

        $this->assertFalse($this->reload($first)->trashed());
        $this->assertFalse($this->reload($second)->trashed());
    }

    public function test_row_actions_follow_the_state_of_the_record(): void
    {
        $this->actingAsPanelAdmin();
        $active = $this->member('0001');
        $deleted = $this->member('0002');
        $deleted->delete();

        $table = $this->tableOf(Livewire::test(ListMembers::class)->filterTable('blocked', false));

        // Filament caches a grouped action's visibility by the record's object id, so each
        // action is asked about the test's own record
        $this->assertTrue($this->rowAction($table, 'restore', $active)->isHidden());
        $this->assertFalse($this->rowAction($table, 'restore', $deleted)->isHidden());
        $this->assertFalse($this->rowAction($table, 'delete', $active)->isHidden());
        $this->assertTrue($this->rowAction($table, 'delete', $deleted)->isHidden());
    }

    public function test_restoring_needs_the_delete_permission(): void
    {
        $member = $this->member('0001');
        $member->delete();

        $this->actingAs($this->editorWith([self::DELETE_PERMISSION, 'memberships:members.view_any', self::VIEW_BLOCKED]));
        $table = $this->tableOf(Livewire::test(ListMembers::class)->filterTable('blocked', true));
        $this->assertFalse($this->rowAction($table, 'restore', $member)->isHidden());

        $this->actingAs($this->editorWith(['memberships:members.view_any', self::VIEW_BLOCKED]));
        $table = $this->tableOf(Livewire::test(ListMembers::class)->filterTable('blocked', true));
        $this->assertTrue($this->rowAction($table, 'restore', $member)->isHidden());
    }

    public function test_a_forged_restore_without_the_permission_changes_nothing(): void
    {
        $member = $this->member('0001');
        $member->delete();
        $this->actingAs($this->editorWith(['memberships:members.view_any', self::VIEW_BLOCKED]));

        Livewire::test(ListMembers::class)
            ->filterTable('blocked', true)
            ->mountAction(TestAction::make('restore')->table($member))
            ->callMountedAction();

        $this->assertTrue($this->reload($member)->trashed());
    }

    public function test_the_row_actions_still_sit_in_one_menu_with_restore(): void
    {
        $this->actingAsPanelAdmin();

        $actions = $this->tableOf(Livewire::test(ListMembers::class))->getRecordActions();

        $this->assertCount(1, $actions);
        $this->assertInstanceOf(ActionGroup::class, $actions[0]);
    }

    public function test_a_deleted_member_opens_read_only_with_its_memberships_and_payments(): void
    {
        $this->actingAsPanelAdmin();
        $member = $this->member('0001');
        [$membership, $fee] = $this->membershipWithPaidFee($member);
        $member->delete();

        Livewire::test(EditMember::class, ['record' => $member->getRouteKey()])
            ->assertOk()
            ->assertActionVisible('restore')
            ->assertActionHidden('delete');

        $memberships = Livewire::test(MembershipsRelationManager::class, ['ownerRecord' => $member, 'pageClass' => EditMember::class]);
        $this->assertTrue($this->readOnly($memberships));
        $memberships->assertCanSeeTableRecords([$membership]);

        $fees = Livewire::test(FeesRelationManager::class, ['ownerRecord' => $member, 'pageClass' => EditMember::class]);
        $this->assertTrue($this->readOnly($fees));
        $fees->assertCanSeeTableRecords([$fee]);
    }

    public function test_saving_a_deleted_member_changes_nothing(): void
    {
        $this->actingAsPanelAdmin();
        $member = $this->member('0001');
        $member->delete();

        Livewire::test(EditMember::class, ['record' => $member->getRouteKey()])
            ->fillForm(['first_name' => 'Changed'])
            ->call('save');

        $this->assertSame('Ana', MemberModel::everyRecord()->findOrFail($member->id)->first_name);
    }

    public function test_an_active_member_edit_page_is_not_read_only(): void
    {
        $this->actingAsPanelAdmin();
        $member = $this->member('0001');

        Livewire::test(EditMember::class, ['record' => $member->getRouteKey()])
            ->assertActionVisible('delete')
            ->assertActionHidden('restore');

        $memberships = Livewire::test(MembershipsRelationManager::class, ['ownerRecord' => $member, 'pageClass' => EditMember::class]);
        $this->assertFalse($this->readOnly($memberships));
    }

    public function test_restoring_from_the_edit_page_brings_the_member_back(): void
    {
        $this->actingAsPanelAdmin();
        $member = $this->member('0001');
        $member->delete();

        Livewire::test(EditMember::class, ['record' => $member->getRouteKey()])
            ->callAction('restore')
            ->assertNotified();

        $this->assertFalse($this->reload($member)->trashed());
    }

    public function test_a_deleted_member_row_offers_to_view_the_record_instead_of_editing_it(): void
    {
        $this->actingAsPanelAdmin();
        $active = $this->member('0001');
        $deleted = $this->member('0002');
        $deleted->delete();

        $table = $this->tableOf(Livewire::test(ListMembers::class)->filterTable('blocked', false));

        $this->assertSame('Ver ficha', $this->rowAction($table, 'edit', $deleted)->getLabel());
        $this->assertNotSame('Ver ficha', $this->rowAction($table, 'edit', $active)->getLabel());
    }

    /** The dialog was open while the nightly run, or somebody else, changed the record (memberships#161) */
    #[DataProvider('changesMeanwhile')]
    public function test_a_record_changed_while_the_dialog_was_open_stays_and_it_is_said(string $change, string $said): void
    {
        $this->actingAsPanelAdmin();

        foreach (['list', 'page'] as $where) {
            $member = $this->member("1-{$where}");
            $member->delete();
            $component = $where === 'list'
                ? Livewire::test(ListMembers::class)->filterTable('blocked', true)->mountAction(TestAction::make('restore')->table($member))
                : Livewire::test(EditMember::class, ['record' => $member->getRouteKey()])->mountAction('restore');
            $this->change($member, $change);
            $before = $this->stored($member);

            $component->call('callMountedAction')->assertNotified($said)->assertNotNotified('Registro restaurado');

            $this->assertSame($before, $this->stored($member), $where);
        }
    }

    /** @return iterable<string, array{string, string}> */
    public static function changesMeanwhile(): iterable
    {
        yield 'emptied' => ['empty', 'Esta ficha ya no se puede restaurar'];
        yield 'restored' => ['restore', 'La ficha ya estaba restaurada'];
    }

    /** Between reading the record and saving it, which is when the copy read before would be written */
    #[DataProvider('changesMeanwhile')]
    public function test_a_record_changed_once_the_action_had_read_it_stays_too(string $change, string $said): void
    {
        $this->actingAsPanelAdmin();
        $member = $this->member('0001');
        $member->delete();
        $list = Livewire::test(ListMembers::class)->filterTable('blocked', true)->mountAction(TestAction::make('restore')->table($member));
        $before = null;
        $this->beforeRestoring(function () use ($member, $change, &$before): void {
            $this->change($member, $change);
            $before = $this->stored($member);
        });

        $list->callMountedAction()->assertNotified($said)->assertNotNotified('Registro restaurado');

        $this->assertNotNull($before);
        $this->assertSame($before, $this->stored($member));
    }

    public function test_in_bulk_the_others_are_restored_and_it_says_how_many_are_not(): void
    {
        $this->actingAsPanelAdmin();
        $members = array_map(fn (int $number): MemberModel => $this->member("000{$number}"), [1, 2, 3, 4]);

        foreach ($members as $member) {
            $member->delete();
        }

        $list = Livewire::test(ListMembers::class)
            ->filterTable('blocked', true)
            ->selectTableRecords(array_map(static fn (MemberModel $member): string => $member->id, $members));
        $this->change($members[0], 'empty');
        $this->beforeRestoring(fn () => $this->change($members[2], 'empty'));

        $list->callAction(TestAction::make('restore')->table()->bulk());

        $this->assertSame('Se han restaurado 2 fichas de 4: 2 fichas no se han restaurado: ya no tienen los datos de la persona.', strip_tags($this->notified()));
        $this->assertSame([true, false, true, false], array_map(fn (MemberModel $member): bool => $this->reload($member)->trashed(), $members));
        $this->assertNotNull($this->reload($members[0])->left_on);
    }

    public function test_in_bulk_with_every_record_emptied_meanwhile_it_says_so(): void
    {
        $this->actingAsPanelAdmin();
        $member = $this->member('0001');
        $member->delete();
        $list = Livewire::test(ListMembers::class)->filterTable('blocked', true)->selectTableRecords([$member->id]);
        $this->change($member, 'empty');

        $list->callAction(TestAction::make('restore')->table()->bulk());

        $this->assertSame('No se ha restaurado ninguna ficha: 1 ficha no se ha restaurado: ya no tiene los datos de la persona.', strip_tags($this->notified()));
        $this->assertTrue($this->reload($member)->trashed());
    }

    public function test_in_bulk_the_policy_is_asked_for_each_record(): void
    {
        $member = $this->member('0001');
        $member->delete();
        $this->actingAs($this->editorWith(['memberships:members.view_any', self::VIEW_BLOCKED]));

        Livewire::test(ListMembers::class)
            ->filterTable('blocked', true)
            ->selectTableRecords([$member->id])
            ->callAction(TestAction::make('restore')->table()->bulk());

        $this->assertTrue($this->reload($member)->trashed());
        $this->assertStringContainsString('No tienes permiso para restaurar 1 ficha.', $this->notified());
    }

    public function test_restoring_in_bulk_gives_the_association_role_back(): void
    {
        RoleModel::firstOrCreate(['name' => 'socio'], ['display_name' => 'Socio']);
        config()->set('modules.settings.memberships.enable_role_assignment', true);
        $this->actingAsPanelAdmin();
        $account = UserModel::factory()->create();
        $member = $this->member('0001');
        $member->update(['user_id' => $account->id]);
        $this->membershipInForce($member);
        $holds = static fn (): bool => app(AuthorizationServiceInterface::class)->hasRole($account, 'socio');
        $this->assertTrue($holds());
        $member->delete();
        $this->assertFalse($holds());

        Livewire::test(ListMembers::class)
            ->filterTable('blocked', true)
            ->selectTableRecords([$member->id])
            ->callAction(TestAction::make('restore')->table()->bulk());

        $this->assertTrue($holds());
    }

    /** Filament then only knows those that are not chosen, and leaves out by itself the ones emptied meanwhile */
    #[DataProvider('allSelected')]
    public function test_with_all_selected_it_never_says_that_every_record_is_back(int $deleted, int $emptied, string $said): void
    {
        $this->actingAsPanelAdmin();
        $members = array_map(fn (int $number): MemberModel => $this->member("000{$number}"), range(1, $deleted));

        foreach ($members as $member) {
            $member->delete();
        }

        // Emptied long ago: it could not be chosen
        $old = $this->member('0009');
        $old->delete();
        $this->change($old, 'empty');

        $list = Livewire::test(ListMembers::class)
            ->filterTable('blocked', true)
            ->set('isTrackingDeselectedTableRecords', true)
            ->mountAction(TestAction::make('restore')->table()->bulk());

        foreach (array_slice($members, 0, $emptied) as $member) {
            $this->change($member, 'empty');
        }

        $list->callMountedAction();

        $this->assertSame($said, strip_tags($this->notified()));
        $this->assertCount($emptied, array_filter($members, fn (MemberModel $member): bool => $this->reload($member)->trashed()));
    }

    /** @return iterable<string, array{int, int, string}> */
    public static function allSelected(): iterable
    {
        yield 'every one is back' => [2, 0, 'Registros restaurados: '];
        yield 'one is missing' => [2, 1, 'Se ha restaurado 1 ficha de 2: 1 ficha ha cambiado mientras tanto y no se ha restaurado.'];
        yield 'none is back' => [1, 1, 'No se ha restaurado ninguna ficha: 1 ficha ha cambiado mientras tanto y no se ha restaurado.'];
    }

    /** The list of blocked records has those of whoever left too, which nobody deleted */
    public function test_in_bulk_a_record_that_was_never_deleted_is_not_said_to_be_restored(): void
    {
        $this->actingAsPanelAdmin();
        $inactive = $this->member('0001');
        $inactive->update(['status' => 'inactive']);
        $deleted = $this->member('0002');
        $deleted->delete();

        Livewire::test(ListMembers::class)
            ->filterTable('blocked', true)
            ->selectTableRecords([$inactive->id, $deleted->id])
            ->callAction(TestAction::make('restore')->table()->bulk());

        $this->assertSame('Se ha restaurado 1 ficha de 2: 1 ficha no estaba borrada.', strip_tags($this->notified()));
        $this->assertSame('inactive', $this->reload($inactive)->status->value);
    }

    public function test_nothing_is_restored_as_somebody_else_only_looking(): void
    {
        $member = $this->member('0001');
        $member->delete();
        $target = $this->actingAsPanelAdmin();
        app(ImpersonationContext::class)->activate(UserModel::factory()->admin()->create(), $target, ImpersonationMode::ReadOnly, 'log-id');

        $restorer = app(MemberRestorer::class);
        $this->assertSame(MemberRestorationOutcome::Impersonating, $restorer->restore($member->id, $target));
        $this->assertSame([$member->id => MemberRestorationOutcome::Impersonating], $restorer->restoreAll([$member->id], $target));
        $this->assertTrue($this->reload($member)->trashed());
    }

    public function test_whoever_may_not_restore_is_told_nothing_of_the_record(): void
    {
        $member = $this->member('0001');
        $member->delete();
        $this->change($member, 'empty');
        $viewer = $this->editorWith(['memberships:members.view_any', self::VIEW_BLOCKED]);
        $restorer = app(MemberRestorer::class);

        $this->assertSame(MemberRestorationOutcome::NotAllowed, $restorer->restore($member->id, $viewer));
        $this->assertSame(MemberRestorationOutcome::NotAllowed, $restorer->whyNot($member->id, $viewer));
        $member->forceDelete();
        $this->assertSame(MemberRestorationOutcome::Gone, $restorer->whyNot($member->id, UserModel::factory()->admin()->create()));
    }

    private function membershipInForce(MemberModel $member): void
    {
        MembershipModel::create([
            'id' => (string) Str::uuid(),
            'member_id' => $member->id,
            'period_type' => 'calendar_year',
            'start_date' => now()->startOfYear()->toDateString(),
            'end_date' => now()->endOfYear()->toDateString(),
            'status' => 'active',
        ]);
    }

    /** Runs once, as soon as somebody starts locking the records */
    private function beforeRestoring(Closure $change): void
    {
        $done = false;
        $this->app->extend(MemberRestorer::class, static function (MemberRestorer $restorer) use ($change, &$done): MemberRestorer {
            if (! $done) {
                $done = true;
                $change();
            }

            return $restorer;
        });
    }

    private function change(MemberModel $member, string $change): void
    {
        $record = $this->reload($member);
        $change === 'empty'
            ? DB::transaction(static fn () => app(FormerMemberAnonymizer::class)->anonymize($record))
            : $record->restore();
    }

    /** @return array<string, mixed> as the database has it */
    private function stored(MemberModel $member): array
    {
        return (array) DB::table('memberships_members')->where('id', $member->id)->sole();
    }

    /** Everything said on the screen, once */
    private function notified(): string
    {
        app(NotificationMailbox::class)->flush();
        $notifications = new Notifications;
        $notifications->mount();
        $notifications->pullNotifications();

        return implode("\n", $notifications->notifications->map(static fn (Notification $said): string => "{$said->getTitle()}: {$said->getBody()}")->all());
    }

    /**
     * @param  Testable<ListMembers>  $component
     */
    private function tableOf(Testable $component): Table
    {
        return $component->instance()->getTable();
    }

    /**
     * @param  Testable<MembershipsRelationManager>|Testable<FeesRelationManager>  $component
     */
    private function readOnly(Testable $component): bool
    {
        return $component->instance()->isReadOnly();
    }

    private function rowAction(Table $table, string $name, MemberModel $record): Action
    {
        $action = $table->getAction($name);
        $this->assertInstanceOf(Action::class, $action);

        return $action->record($record);
    }

    private function reloadFee(MembershipFeeModel $fee): MembershipFeeModel
    {
        return MembershipFeeModel::query()->withBlocked()->whereKey($fee->getKey())->firstOrFail();
    }

    private function reload(MemberModel $member): MemberModel
    {
        return MemberModel::everyRecord()->findOrFail($member->id);
    }

    /**
     * @param  list<string>  $permissionKeys
     */
    private function editorWith(array $permissionKeys): UserModel
    {
        $role = RoleModel::create(['name' => 'tester_'.uniqid(), 'display_name' => 'Permissions tester']);

        foreach ($permissionKeys as $key) {
            $permission = PermissionModel::firstOrCreate(
                ['key' => $key],
                ['label' => $key, 'resource' => 'members', 'action' => 'manage', 'module' => 'memberships'],
            );
            $role->permissions()->attach($permission->id);
        }

        $user = UserModel::factory()->editor()->create();
        $user->roles()->attach($role->id);

        return $user;
    }

    /**
     * @return array{MembershipModel, MembershipFeeModel}
     */
    private function membershipWithPaidFee(MemberModel $member): array
    {
        $membership = MembershipModel::create([
            'id' => (string) Str::uuid(),
            'member_id' => $member->id,
            'period_type' => 'calendar_year',
            'start_date' => '2026-01-01',
            'end_date' => '2026-12-31',
            'status' => 'active',
        ]);
        $fee = MembershipFeeModel::create([
            'membership_id' => $membership->id,
            'amount' => 30,
            'currency' => 'EUR',
            'due_date' => '2026-03-10',
            'paid_at' => '2026-03-01 10:00:00',
        ]);

        return [$membership, $fee];
    }

    private function member(string $number): MemberModel
    {
        return MemberModel::create([
            'id' => (string) Str::uuid(),
            'member_number' => $number,
            'first_name' => 'Ana',
            'last_name' => 'Pérez',
            'email' => "ana{$number}@example.test",
            'member_type' => 'regular',
            'status' => 'active',
            'joined_at' => '2025-01-01',
        ]);
    }
}
