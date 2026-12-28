<?php

declare(strict_types=1);

namespace Modules\Memberships\Tests\Feature\Filament;

use App\Application\Authorization\Services\AuthorizationServiceInterface;
use App\Application\Privacy\Services\RetentionPolicyInterface;
use App\Domain\Impersonation\Enums\ImpersonationMode;
use App\Domain\Privacy\Enums\RetentionPeriodKey;
use App\Infrastructure\Impersonation\ImpersonationContext;
use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use Carbon\CarbonImmutable;
use Closure;
use DateTimeImmutable;
use Filament\Actions\Testing\TestAction;
use Filament\Forms\Components\DatePicker;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Modules\Memberships\Console\Commands\AnonymizeFormerMembers;
use Modules\Memberships\Domain\Enums\LeavingDayCorrectionOutcome;
use Modules\Memberships\Filament\Actions\CorrectLeavingDayAction;
use Modules\Memberships\Filament\Resources\FeeStructureResource;
use Modules\Memberships\Filament\Resources\MemberResource;
use Modules\Memberships\Filament\Resources\MemberResource\Pages\CreateMember;
use Modules\Memberships\Filament\Resources\MemberResource\Pages\EditMember;
use Modules\Memberships\Filament\Resources\MemberResource\Pages\ListMembers;
use Modules\Memberships\Infrastructure\Persistence\Eloquent\Models\MemberModel;
use Modules\Memberships\Infrastructure\Privacy\FormerMemberAnonymizer;
use Modules\Memberships\Infrastructure\Privacy\LeavingDayCorrector;
use Modules\Memberships\Tests\Support\CreatesBlockedMembers;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\Modules\InteractsWithModulePanel;
use Tests\Support\Modules\ModuleTestCase;
use Tests\Support\Privacy\FakeRetentionPolicy;

require_once __DIR__.'/../../Support/CreatesBlockedMembers.php';

/** Giving the real day somebody left without bringing them back (memberships#154). */
final class CorrectLeavingDayTest extends ModuleTestCase
{
    use CreatesBlockedMembers;
    use InteractsWithModulePanel;

    private const array GUARDIAN = ['memberships:members.view_any', 'memberships:members.view', 'memberships:members.update', 'memberships:members.view_blocked'];

    private const string ACTION = CorrectLeavingDayAction::NAME;

    /** What the panel shows of undated() */
    private const string ESTIMATE = '2025-12-31';

    protected ?string $moduleName = 'memberships';

    protected bool $autoEnableModule = true;

    protected function setUp(): void
    {
        parent::setUp();

        $this->registerOnAdminPanel([MemberResource::class, FeeStructureResource::class]);
        $this->travelTo('2026-12-23 12:00:00');
    }

    public function test_it_changes_the_day_alone_and_the_person_never_comes_back(): void
    {
        config()->set('modules.settings.memberships.enable_role_assignment', true);
        $account = UserModel::factory()->create();
        $member = $this->undated(['user_id' => $account->id]);
        // In force today: any moment as an active member would give the role back
        $this->periodOf($member, '2026-01-01', '2026-12-31');
        $before = $this->row($member);
        $roles = $account->roles()->pluck('name')->all();
        $actor = $this->actingAsGuardian();
        $logged = $this->logged();
        Notification::fake();
        $statuses = collect();
        MemberModel::saved(static fn (MemberModel $saved) => $statuses->push($saved->status->value));

        Livewire::test(EditMember::class, ['record' => $member->getRouteKey()])
            ->callAction(self::ACTION, ['left_on' => '2026-03-15'])
            ->assertHasNoActionErrors()
            ->assertNotified('Fecha de baja guardada')
            ->assertRedirect(MemberResource::getUrl('edit', ['record' => $member]));

        $after = $this->row($member);
        $this->assertSame(['2026-03-15', null], $this->days($member));
        unset($before['left_on'], $before['updated_at'], $after['left_on'], $after['updated_at']);
        $this->assertSame($before, $after, 'Nothing else changes');
        $this->assertSame(['inactive'], $statuses->unique()->values()->all());
        $this->assertSame($roles, $account->roles()->pluck('name')->all());
        Notification::assertNothingSent();
        $this->assertSame([['info', ['actor_id' => $actor->id, 'member_id' => $member->id]]], $logged->all());
    }

    /** Saving the form with the day it shows does not make it real, and here somebody says that it is */
    public function test_the_estimate_itself_can_be_confirmed_as_the_real_day(): void
    {
        $this->actingAsGuardian();
        $never = $this->undated();
        $written = $this->undated();
        $this->stored($written)->update(['phone' => '600999999']);
        $this->assertSame([self::ESTIMATE, '2025-02-01'], $this->days($written));

        foreach ([$never, $written] as $member) {
            Livewire::test(ListMembers::class)
                ->filterTable('blocked', 'estimated_day')
                ->callAction(TestAction::make(self::ACTION)->table($member), ['left_on' => self::ESTIMATE])
                ->assertNotified('Fecha de baja guardada');

            $this->assertSame([self::ESTIMATE, null], $this->days($member));
            $this->assertFalse($this->stored($member)->isLeavingDayEstimated());
            $this->assertTrue($this->stored($member)->knowsWhenTheyLeft());
        }
    }

    public function test_the_dialog_says_whether_the_day_is_real_and_only_brings_a_real_one(): void
    {
        $this->actingAsGuardian();

        Livewire::test(EditMember::class, ['record' => $this->undated()->getRouteKey()])
            ->mountAction(self::ACTION)
            ->assertMountedActionModalSee(['31/12/2025 es una fecha estimada', 'Si es ese mismo, escríbelo igual', 'sigue de baja'])
            ->assertActionDataSet(['left_on' => null])
            ->callMountedAction()
            ->assertHasActionErrors(['left_on' => 'required']);

        Livewire::test(EditMember::class, ['record' => $this->dated()->getRouteKey()])
            ->mountAction(self::ACTION)
            ->assertMountedActionModalSee('30/06/2025 consta como la fecha real')
            ->assertMountedActionModalDontSee('fecha estimada')
            ->assertActionDataSet(['left_on' => '2025-06-30']);
    }

    /** The same limits as the form, asked again by whoever writes it */
    #[DataProvider('refusedDays')]
    public function test_the_day_has_the_limits_of_the_form(string $day, LeavingDayCorrectionOutcome $outcome): void
    {
        $this->actingAsGuardian();
        $member = $this->undated();

        Livewire::test(EditMember::class, ['record' => $member->getRouteKey()])
            ->callAction(self::ACTION, ['left_on' => $day])
            ->assertHasActionErrors(['left_on']);
        $this->assertSame($outcome, $this->correct($member, $day, retentionAccepted: true));

        $this->assertSame([null, null], $this->days($member));
    }

    /** @return iterable<string, array{string, LeavingDayCorrectionOutcome}> */
    public static function refusedDays(): iterable
    {
        yield 'to come' => ['2026-12-24', LeavingDayCorrectionOutcome::ToCome];
        yield 'before joining' => ['2020-01-09', LeavingDayCorrectionOutcome::BeforeJoining];
    }

    #[DataProvider('edges')]
    public function test_today_and_the_day_they_joined_are_allowed(string $day): void
    {
        $this->actingAsGuardian();
        $member = $this->undated();

        // The day they joined is long past the retention period
        $this->assertSame(LeavingDayCorrectionOutcome::Corrected, $this->correct($member, $day, retentionAccepted: true));
        $this->assertSame([$day, null], $this->days($member));
    }

    /** @return iterable<string, array{string}> */
    public static function edges(): iterable
    {
        yield 'today' => ['2026-12-23'];
        yield 'the day they joined' => ['2020-01-10'];
    }

    /** The next nightly run empties it, which is not undone */
    #[DataProvider('periodsThatMayBeOver')]
    public function test_a_day_that_may_be_past_the_retention_period_needs_the_box(FakeRetentionPolicy $policy, string $said): void
    {
        $this->app->instance(RetentionPolicyInterface::class, $policy);
        $this->actingAsGuardian();
        $member = $this->undated(['joined_at' => '1999-01-01 10:00:00']);

        $page = Livewire::test(EditMember::class, ['record' => $member->getRouteKey()])
            ->mountAction(self::ACTION)
            ->setActionData(['left_on' => '2001-01-01'])
            ->assertMountedActionModalSee($said)
            ->callMountedAction()
            ->assertHasActionErrors(['retention_over']);
        $this->assertSame(LeavingDayCorrectionOutcome::RetentionOver, $this->correct($member, '2001-01-01'));
        $this->assertSame([null, null], $this->days($member));

        $page->setActionData(['left_on' => '2001-01-01', 'retention_over' => true])
            ->callMountedAction()
            ->assertHasNoActionErrors()
            ->assertNotified('Fecha de baja guardada');
        $this->assertSame(['2001-01-01', null], $this->days($member));
    }

    /** @return iterable<string, array{FakeRetentionPolicy, string}> */
    public static function periodsThatMayBeOver(): iterable
    {
        yield 'over' => [FakeRetentionPolicy::defaults(), 'ha terminado o termina esta noche: la ficha se anonimizará'];
        yield 'unreadable' => [FakeRetentionPolicy::failing(), 'si lo hay y ha terminado o termina esta noche'];
    }

    /** The nightly run is at midnight of the display zone: a period that ends tomorrow is over by then */
    #[DataProvider('lastNights')]
    public function test_a_period_that_ends_tonight_needs_the_box_too(string $now, string $over, string $inside): void
    {
        $this->travelTo(CarbonImmutable::parse($now));
        $this->app->instance(RetentionPolicyInterface::class, FakeRetentionPolicy::defaults());
        $this->actingAsGuardian();
        $tonight = $this->undated(['joined_at' => '1999-01-01 10:00:00']);
        $later = $this->undated(['joined_at' => '1999-01-01 10:00:00']);

        Livewire::test(EditMember::class, ['record' => $tonight->getRouteKey()])
            ->callAction(self::ACTION, ['left_on' => $over])
            ->assertHasActionErrors(['retention_over']);
        $this->assertSame(LeavingDayCorrectionOutcome::RetentionOver, $this->correct($tonight, $over));
        $this->assertSame(LeavingDayCorrectionOutcome::Corrected, $this->correct($tonight, $over, retentionAccepted: true));
        $this->assertSame(LeavingDayCorrectionOutcome::Corrected, $this->correct($later, $inside));

        // What the box said is what the next run does, and not before
        $nightly = $this->nightlyRun();
        $nightly();
        $this->assertNull($this->stored($tonight)->anonymized_at);
        $this->travelTo(CarbonImmutable::parse($now)->setTimezone('Europe/Madrid')->addDay()->startOfDay());
        $nightly();
        $this->assertNotNull($this->stored($tonight)->anonymized_at);
        $this->assertNull($this->stored($later)->anonymized_at);
    }

    /** @return iterable<string, array{string, string, string}> */
    public static function lastNights(): iterable
    {
        yield 'at noon' => ['2026-12-23T12:00:00+01:00', '2020-12-24', '2020-12-25'];
        yield 'already the next day there, not yet in UTC' => ['2026-12-23T23:30:00Z', '2020-12-25', '2020-12-26'];
        yield 'left on the leap day, which ends on the 28th' => ['2026-02-27T12:00:00+01:00', '2020-02-29', '2020-03-01'];
    }

    public function test_a_real_day_can_be_changed_for_another_from_the_list_and_from_the_record(): void
    {
        $this->actingAsGuardian();
        $inList = $this->dated();
        $inPage = $this->dated();

        Livewire::test(ListMembers::class)
            ->filterTable('blocked', '1')
            ->callAction(TestAction::make(self::ACTION)->table($inList), ['left_on' => '2025-03-01'])
            ->assertNotified('Fecha de baja guardada');
        Livewire::test(EditMember::class, ['record' => $inPage->getRouteKey()])
            ->callAction(self::ACTION, ['left_on' => '2025-03-01'])
            ->assertNotified('Fecha de baja guardada');

        $this->assertSame(['2025-03-01', null], $this->days($inList));
        $this->assertSame(['2025-03-01', null], $this->days($inPage));
    }

    /** Open, it would cover the box that the day may bring */
    public function test_the_calendar_closes_once_a_day_is_chosen(): void
    {
        $this->actingAsPanelAdmin();
        $closes = static fn (DatePicker $day): bool => $day->shouldCloseOnDateSelection();

        Livewire::test(EditMember::class, ['record' => $this->undated()->getRouteKey()])
            ->mountAction(self::ACTION)
            ->assertFormFieldExists('left_on', $closes);
        Livewire::test(CreateMember::class)
            ->fillForm(['status' => 'inactive'])
            ->assertFormFieldExists('left_on', $closes);
    }

    /** Only a forged request sends one: the calendar writes the day itself */
    #[DataProvider('notDays')]
    public function test_what_is_not_a_day_is_an_error_of_the_field(mixed $value): void
    {
        $this->actingAsGuardian();
        $member = $this->undated();

        Livewire::test(EditMember::class, ['record' => $member->getRouteKey()])
            ->mountAction(self::ACTION)
            ->set('mountedActions.0.data.left_on', $value)
            ->call('callMountedAction')
            ->assertHasActionErrors(['left_on']);

        $this->assertSame([null, null], $this->days($member));
    }

    /** @return iterable<string, array{mixed}> */
    public static function notDays(): iterable
    {
        yield 'a word' => ['abc'];
        yield 'another order' => ['31/12/2025'];
        yield 'a list' => [['2025-03-01']];
        // Filament reads it as a day of the year before the first one
        yield 'a day of noughts' => ['0000-00-00'];
    }

    /** Deleting works on the copy it read before, as several do at once */
    public function test_deleting_a_record_corrected_meanwhile_keeps_the_real_day(): void
    {
        $this->actingAsGuardian();
        $member = $this->undated();
        $read = $this->stored($member);
        $this->correct($member, '2025-03-01');

        $read->delete();

        $this->assertSame(['2025-03-01', null], $this->days($member));
        $this->assertSame('2025-03-01', $read->left_on?->toDateString());
        $this->assertNull($read->left_by);
        $this->assertTrue($this->stored($member)->trashed());
    }

    public function test_the_box_is_not_asked_while_the_period_is_off_nor_inside_it(): void
    {
        $this->actingAsGuardian();
        $recent = $this->undated();
        $this->assertSame(LeavingDayCorrectionOutcome::Corrected, $this->correct($recent, '2025-01-01'));

        $this->app->instance(RetentionPolicyInterface::class, FakeRetentionPolicy::defaults()->disabled(RetentionPeriodKey::FormerMembers));
        $old = $this->undated(['joined_at' => '1999-01-01 10:00:00']);
        Livewire::test(EditMember::class, ['record' => $old->getRouteKey()])
            ->callAction(self::ACTION, ['left_on' => '2001-01-01'])
            ->assertHasNoActionErrors()
            ->assertNotified('Fecha de baja guardada');
        $this->assertSame(['2001-01-01', null], $this->days($old));
    }

    public function test_the_retention_period_counts_from_the_new_day(): void
    {
        $nightly = $this->nightlyRun();
        $this->actingAsGuardian();
        $member = $this->undated(['joined_at' => '1999-01-01 10:00:00']);

        Livewire::test(EditMember::class, ['record' => $member->getRouteKey()])->assertSee('Perderá sus datos personales el 31/12/2031.');
        $this->correct($member, '2025-03-01');
        Livewire::test(EditMember::class, ['record' => $member->getRouteKey()])->assertSee('Perderá sus datos personales el 01/03/2031.');

        $this->assertSame(0, $nightly());
        $this->assertNull($this->stored($member)->anonymized_at);
        $this->correct($member, '2001-01-01', retentionAccepted: true);
        $this->assertSame(0, $nightly());
        $this->assertNotNull($this->stored($member)->anonymized_at);
        $this->assertSame(['2001-01-01', null], $this->days($member));
    }

    /** What it takes to bring them back, which could already give another day: nothing new to grant */
    public function test_the_policy_says_who_and_which(): void
    {
        $guardian = $this->viewerWith(self::GUARDIAN);
        $may = fn (UserModel $user, MemberModel $member): bool => $user->can(self::ACTION, $this->stored($member));
        $this->assertTrue($may($guardian, $this->undated()));
        $this->assertTrue($may($guardian, $this->dated(['status' => 'expelled'])));

        foreach ($this->recordsWithoutADayToCorrect() as $which => [$member]) {
            $this->assertFalse($may($guardian, $member), $which);
        }

        foreach (['memberships:members.update', 'memberships:members.view_blocked'] as $missing) {
            $this->assertFalse($may($this->viewerWith(array_values(array_diff(self::GUARDIAN, [$missing]))), $this->undated()), $missing);
        }
    }

    public function test_other_records_do_not_offer_it_and_the_server_refuses_them(): void
    {
        $this->actingAsGuardian();

        foreach ($this->recordsWithoutADayToCorrect() as $which => [$member, $outcome]) {
            $before = $this->row($member);

            Livewire::test(EditMember::class, ['record' => $member->getRouteKey()])
                ->assertActionHidden(self::ACTION)
                ->call('mountAction', self::ACTION)
                ->set('mountedActions.0.data.left_on', '2025-03-01')
                ->call('callMountedAction');
            $this->assertSame($outcome, $this->correct($member, '2025-03-01'), $which);

            $this->assertSame($before, $this->row($member), $which);
        }
    }

    /** Whoever may not see a blocked record is not even told that it is one */
    public function test_without_the_permission_it_neither_shows_nor_runs_nor_says_a_word(): void
    {
        $secretary = $this->viewerWith(array_values(array_diff(self::GUARDIAN, ['memberships:members.view_blocked'])));
        $member = $this->undated();
        $this->actingAs($secretary);

        Livewire::test(EditMember::class, ['record' => $member->getRouteKey()])->assertNotFound();

        foreach ([$member->id, $this->recordsWithoutADayToCorrect()['anonymized'][0]->id, '0193f0a0-0000-7000-8000-000000000000'] as $id) {
            $this->assertSame(LeavingDayCorrectionOutcome::NotAllowed, $this->corrector()->correct($id, new DateTimeImmutable('2025-03-01'), true, null, $secretary));
        }

        $this->assertSame([null, null], $this->days($member));
    }

    /** Filament closes the dialog without a word: it would look as if the day had been saved */
    #[DataProvider('changesMeanwhile')]
    public function test_what_changed_while_the_dialog_was_open_stops_it_and_it_is_said(Closure $change, string $said): void
    {
        $this->actingAsGuardian();

        foreach (['1', '0', 'page'] as $where) {
            $member = $this->undated();
            $component = $where === 'page'
                ? Livewire::test(EditMember::class, ['record' => $member->getRouteKey()])->mountAction(self::ACTION)
                : Livewire::test(ListMembers::class)->filterTable('blocked', $where)->mountAction(TestAction::make(self::ACTION)->table($member));
            // A first try without the day keeps the dialog open, and what happens next is still told
            $component->call('callMountedAction')->assertHasActionErrors(['left_on']);
            $component->setActionData(['left_on' => '2025-03-01']);
            $change($this->stored($member));

            if ($where === 'page' && $said === 'La ficha ya no existe') {
                continue;
            }

            $before = DB::table('memberships_members')->where('id', $member->id)->first();
            $component->call('callMountedAction')
                ->assertNotified($said)
                ->assertNotNotified('Fecha de baja guardada')
                ->assertActionNotMounted();
            $this->assertEquals($before, DB::table('memberships_members')->where('id', $member->id)->first(), $where);
        }
    }

    /** @return iterable<string, array{Closure(MemberModel): mixed, string}> */
    public static function changesMeanwhile(): iterable
    {
        yield 'they came back' => [static fn (MemberModel $member) => $member->update(['status' => 'active']), 'Esta persona es socia'];
        yield 'emptied' => [static fn (MemberModel $member) => $member->forceFill(['anonymized_at' => now()])->saveQuietly(), 'La ficha ya no tiene los datos de la persona'];
        yield 'deleted' => [static fn (MemberModel $member) => $member->delete(), 'La ficha está borrada'];
        yield 'gone' => [static fn (MemberModel $member) => $member->forceDelete(), 'La ficha ya no existe'];
        yield 'somebody else gave a day' => [static fn (MemberModel $member) => $member->correctLeavingDay(new DateTimeImmutable('2025-05-05')), 'La fecha de baja ha cambiado'];
    }

    public function test_whoever_lost_the_permission_is_told_nothing_of_the_record(): void
    {
        $user = $this->actingAsGuardian();
        $member = $this->undated();
        $list = Livewire::test(ListMembers::class)
            ->filterTable('blocked', '1')
            ->mountAction(TestAction::make(self::ACTION)->table($member))
            ->setActionData(['left_on' => '2025-03-01']);
        $user->roles()->detach();
        $user->roles()->attach($this->viewerWith(['memberships:members.view_any'])->roles()->pluck('roles.id'));
        app(AuthorizationServiceInterface::class)->invalidateCacheFor($user);
        $this->stored($member)->update(['status' => 'active']);

        $list->call('callMountedAction')->assertNotNotified('Esta persona es socia')->assertNotNotified('Fecha de baja guardada');
    }

    public function test_only_looking_as_somebody_else_changes_nothing(): void
    {
        $member = $this->undated();
        $target = $this->actingAsPanelAdmin();
        app(ImpersonationContext::class)->activate(UserModel::factory()->admin()->create(), $target, ImpersonationMode::ReadOnly, 'log-id');

        Livewire::test(EditMember::class, ['record' => $member->getRouteKey()])
            ->callAction(self::ACTION, ['left_on' => '2025-03-01'])
            ->assertNotNotified('Fecha de baja guardada');

        $this->assertSame(LeavingDayCorrectionOutcome::Impersonating, $this->correct($member, '2025-03-01'));
        $this->assertSame([null, null], $this->days($member));
    }

    /** The core undoes everything a simulated request does: no line may say that it happened */
    public function test_what_is_undone_leaves_no_trace(): void
    {
        $this->actingAsGuardian();
        $member = $this->undated();
        $logged = $this->logged();

        DB::beginTransaction();
        $this->assertSame(LeavingDayCorrectionOutcome::Corrected, $this->correct($member, '2025-03-01'));
        DB::rollBack();

        $this->assertSame([null, null], $this->days($member));
        $this->assertCount(0, $logged);
    }

    public function test_the_list_and_the_record_say_which_days_are_estimated(): void
    {
        $this->actingAsGuardian();
        $undated = $this->undated();
        $written = $this->undated();
        $this->stored($written)->update(['phone' => '600999999']);
        $dated = $this->dated();

        $list = Livewire::test(ListMembers::class)->filterTable('blocked', '1');

        foreach ([[$undated, 'Estimada'], [$written, 'Estimada'], [$dated, null]] as [$member, $said]) {
            $list->assertTableColumnHasDescription('left_on', $said ?? '', $this->stored($member));
            $page = Livewire::test(EditMember::class, ['record' => $member->getRouteKey()]);
            $said === null ? $page->assertDontSee('Es una fecha estimada') : $page->assertSee('Es una fecha estimada');
        }
    }

    /** The same rule as the label, but for the anonymized ones, which nobody can correct any more */
    public function test_the_filter_finds_every_estimated_day_that_can_still_be_corrected(): void
    {
        $this->actingAsPanelAdmin();
        $written = $this->undated();
        $this->stored($written)->update(['phone' => '600999999']);
        $deletedLater = $this->undated();
        $this->stored($deletedLater)->delete();
        $deletedWhileMember = $this->memberWith(['email' => 'antigua@example.test']);
        $deletedWhileMember->delete();
        $this->forgetLeavingDay($deletedWhileMember, '2025-02-01 10:00:00');
        $this->undated();
        $this->dated();

        $this->recordsWithoutADayToCorrect();
        $emptied = $this->undated();
        DB::transaction(fn () => $this->app->make(FormerMemberAnonymizer::class)->anonymize($this->stored($emptied)));
        $this->assertTrue($this->stored($emptied)->isLeavingDayEstimated());

        $all = MemberModel::everyRecord()->get();
        $estimated = $all->filter(static fn (MemberModel $member): bool => $member->isLeavingDayEstimated() && $member->anonymized_at === null);
        $others = $all->diff($estimated);
        $this->assertCount(4, $estimated);

        Livewire::test(ListMembers::class)
            ->filterTable('blocked', 'estimated_day')
            ->assertCanSeeTableRecords($estimated)
            ->assertCanNotSeeTableRecords($others)
            ->assertCountTableRecords($estimated->count())
            ->assertSee('Solo con la fecha de baja estimada');
    }

    public function test_a_forged_filter_finds_nothing_for_whoever_may_not_see_them(): void
    {
        $member = $this->undated();
        $this->actingAs($this->viewerWith(['memberships:members.view_any', 'memberships:members.update']));

        Livewire::test(ListMembers::class)
            ->set('tableFilters.blocked.value', 'estimated_day')
            ->assertCanNotSeeTableRecords([$member]);
    }

    public function test_a_filter_nobody_offers_shows_no_blocked_record(): void
    {
        $member = $this->undated();
        $this->actingAsGuardian();

        Livewire::test(ListMembers::class)
            ->set('tableFilters.blocked.value', 'whatever')
            ->assertCanNotSeeTableRecords([$member]);
    }

    /** Reactivating with the copy read before would leave the new day on the record of a member */
    public function test_reactivating_a_record_corrected_meanwhile_leaves_no_day(): void
    {
        $this->actingAsGuardian();
        $member = $this->undated();
        $list = Livewire::test(ListMembers::class)->filterTable('blocked', '1')->mountAction(TestAction::make('reactivate')->table($member));
        $this->onceRead($member, fn () => $this->stored($member)->correctLeavingDay(new DateTimeImmutable('2025-03-01')));

        $list->callMountedAction()->assertNotified('Socio reactivado');

        $this->assertSame([null, null], $this->days($member));
        $this->assertSame('active', $this->stored($member)->status->value);
    }

    public function test_a_record_emptied_meanwhile_is_not_reactivated(): void
    {
        $this->actingAsGuardian();
        $member = $this->undated();
        $list = Livewire::test(ListMembers::class)->filterTable('blocked', '1')->mountAction(TestAction::make('reactivate')->table($member));
        $this->onceRead($member, fn () => DB::table('memberships_members')->where('id', $member->id)->update(['anonymized_at' => now()]));

        $list->callMountedAction()->assertNotified('La ficha no se ha reactivado')->assertNotNotified('Socio reactivado');

        $this->assertSame('inactive', $this->stored($member)->status->value);
    }

    /** Right before the row is locked, once the page has read its own copy */
    private function onceRead(MemberModel $member, Closure $change): void
    {
        $done = false;
        DB::beforeExecuting(static function (string $sql, array $bindings) use ($member, $change, &$done): void {
            // Only the read that decides asks for the record by its id alone
            if (! $done && str_starts_with($sql, 'select * from "memberships_members" where "memberships_members"."id" = ? limit 1') && in_array($member->id, $bindings, true)) {
                $done = true;
                $change();
            }
        });
        $this->beforeApplicationDestroyed(function () use (&$done): void {
            $this->assertTrue($done, 'Nothing changed meanwhile');
        });
    }

    /**
     * @return array<string, array{MemberModel, LeavingDayCorrectionOutcome}>
     */
    private function recordsWithoutADayToCorrect(): array
    {
        $deleted = $this->memberWith(['email' => 'borrada@example.test']);
        $deleted->delete();
        $expelled = $this->dated(['status' => 'expelled']);
        $expelled->delete();
        $anonymized = $this->dated();
        $anonymized->forceFill(['anonymized_at' => now()])->saveQuietly();

        return [
            'active' => [$this->memberWith(['email' => 'activa@example.test']), LeavingDayCorrectionOutcome::StillMember],
            'suspended' => [$this->memberWith(['email' => 'suspendida@example.test', 'status' => 'suspended']), LeavingDayCorrectionOutcome::StillMember],
            'deleted' => [$deleted, LeavingDayCorrectionOutcome::Deleted],
            'deleted after leaving' => [$expelled, LeavingDayCorrectionOutcome::Deleted],
            'anonymized' => [$anonymized, LeavingDayCorrectionOutcome::Anonymized],
        ];
    }

    private function correct(MemberModel $member, string $day, bool $retentionAccepted = false): LeavingDayCorrectionOutcome
    {
        $actor = auth()->user();
        $this->assertInstanceOf(UserModel::class, $actor);

        return $this->corrector()->correct($member->id, new DateTimeImmutable($day), $retentionAccepted, $this->stored($member)->realLeavingDay(), $actor);
    }

    /** @return Closure(): int */
    private function nightlyRun(): Closure
    {
        $kernel = $this->app->make(Kernel::class);
        $kernel->registerCommand($this->app->make(AnonymizeFormerMembers::class));

        return static fn (): int => $kernel->call('memberships:anonymize-former-members');
    }

    private function corrector(): LeavingDayCorrector
    {
        return $this->app->make(LeavingDayCorrector::class);
    }

    /**
     * Left before the day was kept: the record says so since February and its membership ended in December.
     *
     * @param  array<string, mixed>  $attributes
     */
    private function undated(array $attributes = []): MemberModel
    {
        $member = $this->dated($attributes);
        $this->forgetLeavingDay($member, '2025-02-01 10:00:00');

        return $this->stored($member);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function dated(array $attributes = []): MemberModel
    {
        $member = $this->memberWith(['status' => 'inactive', 'left_on' => '2025-06-30', ...$attributes]);
        $this->periodOf($member, '2025-01-01', '2025-12-31', 'expired');

        return $member;
    }

    /** @return array{string|null, string|null} */
    private function days(MemberModel $member): array
    {
        $stored = $this->stored($member);

        return [$stored->left_on?->toDateString(), $stored->left_by?->toDateString()];
    }

    /** @return array<string, mixed> as the database has it */
    private function row(MemberModel $member): array
    {
        return (array) DB::table('memberships_members')->where('id', $member->id)->sole();
    }

    private function actingAsGuardian(): UserModel
    {
        $this->actingAs($user = $this->viewerWith(self::GUARDIAN));

        return $user;
    }

    /** @return Collection<int, array{string, array<string, mixed>}> what this action writes in the log */
    private function logged(): Collection
    {
        $logged = collect();
        Log::listen(static function (MessageLogged $message) use ($logged): void {
            if (str_contains($message->message, 'corrected')) {
                $logged->push([$message->level, $message->context]);
            }
        });

        return $logged;
    }
}
