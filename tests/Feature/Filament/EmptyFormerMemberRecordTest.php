<?php

declare(strict_types=1);

namespace Modules\Memberships\Tests\Feature\Filament;

use App\Application\Authorization\Services\AuthorizationServiceInterface;
use App\Application\Privacy\Services\RetentionPolicyInterface;
use App\Domain\Impersonation\Enums\ImpersonationMode;
use App\Domain\Privacy\Enums\RetentionPeriodKey;
use App\Infrastructure\Impersonation\ImpersonationContext;
use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use Filament\Actions\Testing\TestAction;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Livewire\Livewire;
use Modules\Memberships\Domain\Enums\RecordEmptyingOutcome;
use Modules\Memberships\Filament\Resources\FeeStructureResource;
use Modules\Memberships\Filament\Resources\MemberResource;
use Modules\Memberships\Filament\Resources\MemberResource\Pages\EditMember;
use Modules\Memberships\Filament\Resources\MemberResource\Pages\ListMembers;
use Modules\Memberships\Infrastructure\Persistence\Eloquent\Models\MemberModel;
use Modules\Memberships\Infrastructure\Persistence\Eloquent\Models\MembershipFeeModel;
use Modules\Memberships\Infrastructure\Persistence\Eloquent\Models\MembershipModel;
use Modules\Memberships\Infrastructure\Privacy\FormerMemberRecordEmptier;
use Modules\Memberships\Tests\Support\CreatesBlockedMembers;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\Modules\InteractsWithModulePanel;
use Tests\Support\Modules\ModuleTestCase;
use Tests\Support\Privacy\FakeRetentionPolicy;

require_once __DIR__.'/../../Support/CreatesBlockedMembers.php';

/** Emptying one record of a former member because they asked for it (memberships#145): not undone, so guarded twice. */
final class EmptyFormerMemberRecordTest extends ModuleTestCase
{
    use CreatesBlockedMembers;
    use InteractsWithModulePanel;

    private const array GUARDIAN = ['memberships:members.view_any', 'memberships:members.view', 'memberships:members.update', 'memberships:members.view_blocked'];

    private const array EMPTIER = [...self::GUARDIAN, 'memberships:members.anonymize'];

    private const array CONFIRMED = ['confirmation' => true];

    protected ?string $moduleName = 'memberships';

    protected bool $autoEnableModule = true;

    protected function setUp(): void
    {
        parent::setUp();

        $this->registerOnAdminPanel([MemberResource::class, FeeStructureResource::class]);
    }

    public function test_it_takes_away_what_names_them_and_keeps_the_rest(): void
    {
        $account = UserModel::factory()->create(['name' => 'Lucía Cuenta']);
        $member = $this->formerMember(['user_id' => $account->id]);
        $actor = $this->actingAsEmptier();
        $logged = $this->logged();

        Livewire::test(EditMember::class, ['record' => $member->getRouteKey()])
            ->mountAction('emptyRecord')
            ->assertMountedActionModalSee(['No se puede deshacer', 'una deuda', 'reclamación', 'El vínculo se perderá'])
            ->setActionData(self::CONFIRMED)
            ->callMountedAction()
            ->assertHasNoActionErrors()
            ->assertNotified('Ficha vaciada')
            ->assertRedirect(MemberResource::getUrl('edit', ['record' => $member]));

        $record = $this->stored($member);
        $this->assertSame('Socio/a nº '.$member->member_number, $record->full_name);
        $this->assertSame([null, null, null, null, null, null], [$record->email, $record->phone, $record->birth_date, $record->address, $record->notes, $record->user_id]);
        $this->assertNotNull($record->anonymized_at);
        $this->assertSame([$member->member_number, 'inactive', '2025-06-30'], [$record->member_number, $record->status->value, $record->left_on?->toDateString()]);
        $period = MembershipModel::query()->withBlocked()->where('member_id', $member->id)->sole();
        $fee = MembershipFeeModel::query()->withBlocked()->where('membership_id', $period->id)->sole();
        $this->assertSame(['2025-12-31', null, '30.00', null], [$period->end_date->toDateString(), $period->notes, $fee->amount, $fee->notes]);

        $account->refresh();
        $this->assertSame(['Lucía Cuenta', null], [$account->name, $account->deleted_at], 'The account stays as it was');
        $this->assertSame([['info', ['actor_id' => $actor->id, 'member_id' => $member->id]]], $logged->all());
    }

    public function test_the_list_offers_it_too_and_the_box_is_checked_on_the_server(): void
    {
        $member = $this->formerMember();
        $this->actingAsEmptier();
        $action = TestAction::make('emptyRecord')->table($member);

        foreach ([[], ['confirmation' => false]] as $unticked) {
            Livewire::test(ListMembers::class)
                ->filterTable('blocked', true)
                ->callAction($action, $unticked)
                ->assertHasActionErrors(['confirmation']);
        }
        $this->assertSame('Lucía', $this->stored($member)->first_name);

        Livewire::test(ListMembers::class)
            ->filterTable('blocked', true)
            ->mountAction($action)
            ->assertMountedActionModalDontSee('El vínculo se perderá')
            ->setActionData(self::CONFIRMED)
            ->callMountedAction()
            ->assertNotified('Ficha vaciada');
        $this->assertNotNull($this->stored($member)->anonymized_at);
    }

    /** Neither permission is enough alone, and never a member's record nor one already empty */
    public function test_the_policy_says_who_and_which(): void
    {
        $former = $this->formerMember();
        $deleted = $this->memberWith(['email' => 'borrada@example.test']);
        $deleted->delete();
        $active = $this->memberWith(['email' => 'activa@example.test']);
        $suspended = $this->memberWith(['email' => 'suspendida@example.test', 'status' => 'suspended']);
        $empty = $this->formerMember();
        $empty->forceFill(['anonymized_at' => now()])->saveQuietly();
        $may = fn (UserModel $user, MemberModel $member): bool => $user->can('emptyRecord', $this->stored($member));
        $emptier = $this->viewerWith(self::EMPTIER);

        $this->assertTrue($may($emptier, $former));
        $this->assertTrue($may($emptier, $deleted));

        foreach ([$active, $suspended, $empty] as $member) {
            $this->assertFalse($may($emptier, $member));
        }

        $this->assertFalse($may($this->viewerWith(self::GUARDIAN), $former));

        foreach (['memberships:members.view_any', 'memberships:members.view_blocked'] as $missing) {
            $this->assertFalse($may($this->viewerWith(array_values(array_diff(self::EMPTIER, [$missing]))), $former), $missing);
        }
    }

    public function test_without_the_permission_it_neither_shows_nor_runs(): void
    {
        $member = $this->formerMember();
        $this->actingAs($this->viewerWith(self::GUARDIAN));

        Livewire::test(EditMember::class, ['record' => $member->getRouteKey()])
            ->assertActionHidden('emptyRecord')
            ->call('mountAction', 'emptyRecord')
            ->set('mountedActions.0.data.confirmation', true)
            ->call('callMountedAction');

        $this->assertNull($this->stored($member)->anonymized_at);
    }

    #[DataProvider('unfinished')]
    public function test_a_membership_that_has_not_ended_stops_it_and_the_dialog_says_why(string $status, string $end): void
    {
        $member = $this->memberWith(['status' => 'inactive', 'left_on' => now()->toDateString()]);
        $this->periodOf($member, now()->startOfYear()->toDateString(), now()->modify($end)->toDateString(), $status);
        $this->actingAsEmptier();

        Livewire::test(EditMember::class, ['record' => $member->getRouteKey()])
            ->mountAction('emptyRecord')
            ->assertMountedActionModalSee('Esta ficha todavía no se puede vaciar')
            ->assertMountedActionModalDontSee('Entiendo que estos datos')
            ->callMountedAction()
            ->assertNotified('Esta ficha todavía no se puede vaciar');
        $this->assertNull($this->stored($member)->anonymized_at);

        $this->assertSame(RecordEmptyingOutcome::UnfinishedMembership, $this->ask($member));
    }

    /** @return iterable<string, array{string, string}> */
    public static function unfinished(): iterable
    {
        yield 'in force' => ['active', '+1 month'];
        yield 'ends today' => ['active', 'today'];
        yield 'waiting' => ['pending', '+1 year'];
    }

    /** Everything is asked again on the locked row: the dialog may have been open for a while */
    public function test_what_changed_while_the_dialog_was_open_stops_it(): void
    {
        $this->actingAsEmptier();

        $back = $this->formerMember();
        $page = Livewire::test(ListMembers::class)->filterTable('blocked', false)->mountAction(TestAction::make('emptyRecord')->table($back))->setActionData(self::CONFIRMED);
        $this->stored($back)->update(['status' => 'active']);
        $page->callMountedAction();
        $this->assertSame('Lucía', $this->stored($back)->first_name);
        $this->assertSame(RecordEmptyingOutcome::StillMember, $this->ask($back));

        $restored = $this->memberWith(['email' => 'borrada@example.test']);
        $restored->delete();
        $this->stored($restored)->restore();
        $this->assertSame(RecordEmptyingOutcome::StillMember, $this->ask($restored));

        $empty = $this->formerMember();
        $this->assertSame(RecordEmptyingOutcome::Emptied, $this->ask($empty));
        $at = $this->stored($empty)->anonymized_at;
        $this->travel(1)->days();
        $this->assertSame(RecordEmptyingOutcome::AlreadyEmpty, $this->ask($empty));
        $this->assertEquals($at, $this->stored($empty)->anonymized_at);

        $gone = $this->formerMember();
        $gone->forceDelete();
        $this->assertSame(RecordEmptyingOutcome::Gone, $this->ask($gone));
    }

    /** The row goes away from the list of former members, as if it had been emptied: say that it was not */
    #[DataProvider('changesMeanwhile')]
    public function test_confirming_always_says_why_the_record_stays(string $change, string $said): void
    {
        $this->actingAsEmptier();
        $change = static fn (MemberModel $member) => match ($change) {
            'reactivated' => $member->update(['status' => 'active']),
            'emptied' => $member->forceFill(['anonymized_at' => now()])->saveQuietly(),
            default => $member->forceDelete(),
        };

        foreach (['1', '0'] as $filter) {
            $member = $this->formerMember();
            $list = Livewire::test(ListMembers::class)
                ->filterTable('blocked', (bool) $filter)
                ->mountAction(TestAction::make('emptyRecord')->table($member))
                ->setActionData(self::CONFIRMED);
            $change($this->stored($member));
            $list->call('callMountedAction')->assertNotified($said)->assertNotNotified('Ficha vaciada')->assertActionNotMounted();
        }

        if ($said !== 'La ficha ya no existe') {
            $member = $this->formerMember();
            $page = Livewire::test(EditMember::class, ['record' => $member->getRouteKey()])->mountAction('emptyRecord')->setActionData(self::CONFIRMED);
            $change($this->stored($member));
            $page->call('callMountedAction')
                ->assertNotified($said)
                ->assertNotNotified('Ficha vaciada')
                ->assertRedirect(MemberResource::getUrl('edit', ['record' => $member]));
            $this->assertSame('Lucía', $this->stored($member)->first_name);
        }
    }

    /** @return iterable<string, array{string, string}> */
    public static function changesMeanwhile(): iterable
    {
        yield 'they came back' => ['reactivated', 'Esta persona es socia'];
        yield 'somebody emptied it first' => ['emptied', 'La ficha ya estaba vacía'];
        yield 'it was deleted for good' => ['deleted', 'La ficha ya no existe'];
    }

    /** Pressed twice: the second one has no dialog left to tell anything of */
    public function test_confirming_again_once_it_is_emptied_says_nothing_more(): void
    {
        $this->actingAsEmptier();
        $inList = $this->formerMember();
        $inPage = $this->formerMember();
        $pages = [
            Livewire::test(ListMembers::class)->filterTable('blocked', true)->mountAction(TestAction::make('emptyRecord')->table($inList)),
            Livewire::test(EditMember::class, ['record' => $inPage->getRouteKey()])->mountAction('emptyRecord'),
        ];

        foreach ($pages as $page) {
            $page->setActionData(self::CONFIRMED)->call('callMountedAction')->assertNotified('Ficha vaciada')->assertSet('emptying', null);
            $page->call('callMountedAction')->assertNotNotified('La ficha ya estaba vacía');
        }
    }

    /** The box left unticked keeps the dialog open, and what happens until it is ticked is still told */
    public function test_a_box_left_unticked_first_does_not_lose_the_reason(): void
    {
        $this->actingAsEmptier();

        foreach (['list', 'page'] as $where) {
            $member = $this->formerMember();
            $page = $where === 'list'
                ? Livewire::test(ListMembers::class)->filterTable('blocked', true)->mountAction(TestAction::make('emptyRecord')->table($member))
                : Livewire::test(EditMember::class, ['record' => $member->getRouteKey()])->mountAction('emptyRecord');
            $page->call('callMountedAction')->assertHasActionErrors(['confirmation'])->assertSet('emptying', $member->id);
            $this->stored($member)->update(['status' => 'active']);

            $page->call('callMountedAction')->assertNotified('Esta persona es socia');
            $this->assertNull($this->stored($member)->anonymized_at);
        }
    }

    /** Losing the permission meanwhile stops it, and says nothing of what became of the record */
    public function test_whoever_lost_the_permission_is_told_nothing_of_the_record(): void
    {
        $user = $this->actingAsEmptier();
        $member = $this->formerMember();
        $list = Livewire::test(ListMembers::class)
            ->filterTable('blocked', false)
            ->mountAction(TestAction::make('emptyRecord')->table($member))
            ->setActionData(self::CONFIRMED);
        $user->roles()->detach();
        $user->roles()->attach($this->viewerWith(self::GUARDIAN)->roles()->pluck('roles.id'));
        app(AuthorizationServiceInterface::class)->invalidateCacheFor($user);
        $this->stored($member)->update(['status' => 'active']);

        $list->call('callMountedAction');

        foreach (['Esta persona es socia', 'La ficha ya estaba vacía', 'La ficha ya no existe', 'Ficha vaciada'] as $said) {
            $list->assertNotNotified($said);
        }
        $this->assertNull($this->stored($member)->anonymized_at);
    }

    #[DataProvider('modes')]
    public function test_nobody_empties_a_record_while_impersonating(ImpersonationMode $mode): void
    {
        $member = $this->formerMember();
        $target = $this->actingAsPanelAdmin();
        app(ImpersonationContext::class)->activate(UserModel::factory()->admin()->create(), $target, $mode, 'log-id');
        $logged = $this->logged();

        Livewire::test(EditMember::class, ['record' => $member->getRouteKey()])
            ->callAction('emptyRecord', self::CONFIRMED)
            ->assertNotNotified('Ficha vaciada');

        $this->assertSame(RecordEmptyingOutcome::Impersonating, $this->ask($member));
        $this->assertSame('Lucía', $this->stored($member)->first_name);
        $this->assertCount(0, $logged);
    }

    /** @return iterable<string, array{ImpersonationMode}> */
    public static function modes(): iterable
    {
        yield 'only looking' => [ImpersonationMode::ReadOnly];
        yield 'simulating' => [ImpersonationMode::Simulate];
    }

    #[DataProvider('policies')]
    public function test_it_works_whatever_the_retention_period_says(FakeRetentionPolicy $policy): void
    {
        $this->app->instance(RetentionPolicyInterface::class, $policy);
        $member = $this->formerMember();
        $this->actingAsEmptier();

        Livewire::test(EditMember::class, ['record' => $member->getRouteKey()])
            ->callAction('emptyRecord', self::CONFIRMED)
            ->assertNotified('Ficha vaciada');

        $this->assertNotNull($this->stored($member)->anonymized_at);
    }

    /** @return iterable<string, array{FakeRetentionPolicy}> */
    public static function policies(): iterable
    {
        yield 'on' => [FakeRetentionPolicy::defaults()];
        yield 'off' => [FakeRetentionPolicy::defaults()->disabled(RetentionPeriodKey::FormerMembers)];
        yield 'unreadable' => [FakeRetentionPolicy::failing()];
    }

    /** As when the nightly run does it: whoever stays with the address is not taken for them */
    public function test_a_record_that_stays_with_the_address_is_marked_as_shared(): void
    {
        $member = $this->formerMember();
        $child = $this->memberWith(['first_name' => 'Marta', 'email' => 'LUCIA@example.test']);

        $this->ask($member);

        $this->assertTrue($this->stored($child)->email_is_shared);
        $this->assertSame('LUCIA@example.test', $this->stored($child)->email);
    }

    private function ask(MemberModel $member): RecordEmptyingOutcome
    {
        return $this->app->make(FormerMemberRecordEmptier::class)->empty($member->id, 'actor');
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function formerMember(array $attributes = []): MemberModel
    {
        $member = $this->memberWith(['status' => 'inactive', 'left_on' => '2025-06-30', ...$attributes]);
        $this->periodOf($member, '2025-01-01', '2025-12-31', 'expired');

        return $member;
    }

    private function actingAsEmptier(): UserModel
    {
        $this->travelTo('2026-12-23 12:00:00');
        $this->actingAs($user = $this->viewerWith(self::EMPTIER));

        return $user;
    }

    /** @return Collection<int, array{string, array<string, mixed>}> what this action writes in the log */
    private function logged(): Collection
    {
        $logged = collect();
        Log::listen(static function (MessageLogged $message) use ($logged): void {
            if (str_contains($message->message, 'emptied')) {
                $logged->push([$message->level, $message->context]);
            }
        });

        return $logged;
    }
}
