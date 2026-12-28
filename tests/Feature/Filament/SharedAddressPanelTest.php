<?php

declare(strict_types=1);

namespace Modules\Memberships\Tests\Feature\Filament;

use App\Application\PersonalData\DTOs\PersonalDataErasedDTO;
use App\Application\PersonalData\DTOs\PersonalDataExportDTO;
use App\Application\PersonalData\DTOs\PersonalDataSourceErasureDTO;
use App\Application\PersonalData\DTOs\PersonalDataTargetDTO;
use App\Application\PersonalData\Services\PersonalDataRequestsInterface;
use App\Domain\Impersonation\Enums\ImpersonationMode;
use App\Domain\PersonalData\ValueObjects\PersonalDataSubject;
use App\Infrastructure\Impersonation\ImpersonationContext;
use App\Infrastructure\Persistence\Eloquent\Models\EmailLogModel;
use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use Filament\Actions\Testing\TestAction;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Livewire\Component;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Modules\Memberships\Filament\Actions\EmptyRecordAction;
use Modules\Memberships\Filament\Actions\SharedAddressActions;
use Modules\Memberships\Filament\RelationManagers\MembershipsRelationManager;
use Modules\Memberships\Filament\Resources\MemberResource;
use Modules\Memberships\Filament\Resources\MemberResource\Pages\CreateMember;
use Modules\Memberships\Filament\Resources\MemberResource\Pages\EditMember;
use Modules\Memberships\Filament\Resources\MemberResource\Pages\ListMembers;
use Modules\Memberships\Infrastructure\Persistence\Eloquent\Models\MemberModel;
use Modules\Memberships\Infrastructure\Privacy\MemberPersonalDataSource;
use Modules\Memberships\Tests\Support\CreatesBlockedMembers;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\Modules\InteractsWithModulePanel;
use Tests\Support\Modules\ModuleTestCase;

require_once __DIR__.'/../../Support/CreatesBlockedMembers.php';

/** The mark of an address that several people use, in the panel (memberships#139). */
final class SharedAddressPanelTest extends ModuleTestCase
{
    use CreatesBlockedMembers;
    use InteractsWithModulePanel;

    private const string EMAIL = 'familia@example.test';

    private const string MARKED = 'Memberships: the address of a member record marked as shared from the panel';

    private const string UNMARKED = 'Memberships: the address of a member record no longer marked as shared from the panel';

    private const array GUARDIAN = ['memberships:members.view_any', 'memberships:members.view', 'memberships:members.update', 'memberships:members.delete', 'memberships:members.view_blocked'];

    protected ?string $moduleName = 'memberships';

    protected bool $autoEnableModule = true;

    private MemberModel $marta;

    private MemberModel $lucia;

    protected function setUp(): void
    {
        parent::setUp();

        $this->registerOnAdminPanel([MemberResource::class]);
        $this->actingAsPanelAdmin();
        $this->marta = $this->memberWith(['first_name' => 'Marta', 'email' => self::EMAIL]);
        $this->lucia = $this->memberWith(['email' => self::EMAIL]);
    }

    public function test_the_box_marks_and_unmarks_a_record(): void
    {
        $this->page($this->lucia)
            ->assertSchemaStateSet(['email_is_shared' => false])
            ->fillForm(['email_is_shared' => true])
            ->call('save')
            ->assertHasNoFormErrors();
        $this->assertTrue($this->stored($this->lucia)->email_is_shared);

        $this->page($this->lucia)->fillForm(['email_is_shared' => false])->call('save')->assertHasNoFormErrors();
        $this->assertFalse($this->stored($this->lucia)->email_is_shared);
    }

    public function test_a_new_record_can_be_marked(): void
    {
        $new = ['first_name' => 'Ana', 'last_name' => 'Ruiz', 'member_type' => 'regular', 'status' => 'active', 'joined_at' => '2026-01-10 10:00:00'];

        Livewire::test(CreateMember::class)->fillForm([...$new, 'email' => 'ana@example.test', 'email_is_shared' => true])->call('create')->assertHasNoFormErrors();
        Livewire::test(CreateMember::class)->fillForm([...$new, 'email' => 'eva@example.test'])->call('create')->assertHasNoFormErrors();

        $this->assertTrue(MemberModel::query()->where('email', 'ana@example.test')->sole()->email_is_shared);
        $this->assertFalse(MemberModel::query()->where('email', 'eva@example.test')->sole()->email_is_shared);
    }

    public function test_changing_the_address_marks_the_other_and_keeps_its_own_box(): void
    {
        $this->marta->update(['email_is_shared' => true]);

        $this->page($this->marta)->fillForm(['email' => 'marta@example.test'])->call('save')->assertHasNoFormErrors();

        $this->assertSame(['marta@example.test', true], [$this->stored($this->marta)->email, $this->stored($this->marta)->email_is_shared]);
        $this->assertTrue($this->stored($this->lucia)->email_is_shared);
    }

    public function test_taking_the_account_off_marks_a_record_with_another_address(): void
    {
        $account = UserModel::factory()->create(['email' => 'lucia@example.test', 'email_verified_at' => now()]);
        $this->lucia->update(['user_id' => $account->id]);

        $this->page($this->lucia)->fillForm(['user_id' => null])->call('save')->assertHasNoFormErrors();
        $this->assertSame([null, true], [$this->stored($this->lucia)->user_id, $this->stored($this->lucia)->email_is_shared]);

        $this->page($this->lucia)->fillForm(['email_is_shared' => false])->call('save')->assertHasNoFormErrors();
        $this->assertFalse($this->stored($this->lucia)->email_is_shared, 'Whoever looked into it may take it off');
    }

    /** The page stays open with what it had, and knows what it has just written */
    public function test_saving_twice_keeps_the_mark_of_the_first_time(): void
    {
        $account = UserModel::factory()->create(['email' => 'lucia@example.test', 'email_verified_at' => now()]);
        $this->lucia->update(['user_id' => $account->id]);

        $this->page($this->lucia)
            ->fillForm(['user_id' => null])
            ->call('save')
            ->assertHasNoFormErrors()
            ->assertSchemaStateSet(['email_is_shared' => true])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertTrue($this->stored($this->lucia)->email_is_shared);
    }

    public function test_marking_and_unmarking_by_hand_is_logged_with_ids_only(): void
    {
        $left = $this->memberWith(['email' => 'ana@example.test', 'status' => 'inactive']);
        $logged = $this->listenToTheLog();

        $this->page($this->lucia)->fillForm(['email_is_shared' => true])->call('save');
        $this->page($this->lucia)->fillForm(['phone' => '600999999'])->call('save');
        $this->page($this->lucia)->fillForm(['email_is_shared' => false])->call('save');
        $this->page($left)->callAction('markSharedAddress');
        $this->page($left)->callAction('unmarkSharedAddress');
        Livewire::test(CreateMember::class)
            ->fillForm(['first_name' => 'Ana', 'last_name' => 'Ruiz', 'member_type' => 'regular', 'status' => 'active', 'joined_at' => '2026-01-10 10:00:00', 'email' => 'eva@example.test', 'email_is_shared' => true])
            ->call('create')
            ->assertHasNoFormErrors();

        $by = static fn (MemberModel $member): array => ['actor_id' => auth()->id(), 'member_id' => $member->id];
        $this->assertSame([
            ['info', self::MARKED, $by($this->lucia)],
            ['info', self::UNMARKED, $by($this->lucia)],
            ['info', self::MARKED, $by($left)],
            ['info', self::UNMARKED, $by($left)],
            ['info', self::MARKED, $by(MemberModel::query()->where('email', 'eva@example.test')->sole())],
        ], $logged->all());
    }

    /** Nobody did it: the module says it by itself */
    public function test_what_is_marked_by_itself_is_not_logged(): void
    {
        $account = UserModel::factory()->create(['email' => 'lucia@example.test', 'email_verified_at' => now()]);
        $this->lucia->update(['user_id' => $account->id]);
        $logged = $this->listenToTheLog();

        $this->page($this->lucia)->fillForm(['user_id' => null])->call('save');
        $this->page($this->marta)->fillForm(['email' => 'marta@example.test'])->call('save');

        $this->assertTrue($this->stored($this->lucia)->email_is_shared);
        $this->assertSame([], $logged->all());
    }

    /** @return Collection<int, array{string, string, array<string, mixed>}> what the log says of the addresses from now on */
    private function listenToTheLog(): Collection
    {
        /** @var Collection<int, array{string, string, array<string, mixed>}> $logged */
        $logged = new Collection;
        Log::listen(static function (MessageLogged $line) use ($logged): void {
            if (str_contains($line->message, 'address')) {
                $logged->push([$line->level, $line->message, $line->context]);
            }
        });

        return $logged;
    }

    public function test_deleting_one_marks_the_other(): void
    {
        Livewire::test(ListMembers::class)->callAction(TestAction::make('delete')->table($this->marta))->assertHasNoActionErrors();

        $this->assertSoftDeleted($this->marta);
        $this->assertTrue($this->stored($this->lucia)->email_is_shared);
    }

    public function test_deleting_several_at_once_marks_the_one_left(): void
    {
        $ana = $this->memberWith(['first_name' => 'Ana', 'email' => self::EMAIL]);

        Livewire::test(ListMembers::class)
            ->selectTableRecords([$this->marta->id, $ana->id])
            ->callAction(TestAction::make('delete')->table()->bulk())
            ->assertHasNoActionErrors();

        $this->assertSoftDeleted($this->marta);
        $this->assertSoftDeleted($ana);
        $this->assertTrue($this->stored($this->lucia)->email_is_shared);
    }

    /** The form knows nothing of the mark that came meanwhile, and would take it off */
    public function test_a_form_open_before_the_mark_never_takes_it_off(): void
    {
        $page = $this->page($this->lucia);
        $this->stored($this->marta)->delete();

        $page->fillForm(['phone' => '600999999'])->call('save')->assertNotified('La ficha ha cambiado');

        $this->assertTrue($this->stored($this->lucia)->email_is_shared);
        $this->assertSame('600123123', $this->stored($this->lucia)->phone);
    }

    public function test_saving_locks_every_record_with_the_address_in_order(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('Row locks need PostgreSQL');
        }

        $page = $this->page($this->marta)->fillForm(['email' => 'marta@example.test']);
        DB::enableQueryLog();
        $page->call('save')->assertHasNoFormErrors();

        $lock = (string) collect(DB::getQueryLog())->pluck('query')->first(static fn (string $query): bool => str_ends_with($query, 'for update'));
        $this->assertStringContainsString('LOWER(TRIM(email)) = ?', $lock);
        $this->assertStringContainsString('order by "id" asc', $lock);
    }

    /** A former member's form cannot be written, and a child who left may have the address of a parent */
    public function test_a_blocked_record_is_marked_and_unmarked_with_an_action(): void
    {
        $this->marta->update(['email' => 'marta@example.test']);
        $this->lucia->refresh()->update(['email_is_shared' => false, 'status' => 'inactive']);
        $this->forgetLeavingDay($this->lucia, '2024-03-02 10:00:00');
        $before = $this->stored($this->lucia)->getAttributes();
        $this->actingAs($this->viewerWith(self::GUARDIAN));

        Livewire::test(ListMembers::class)
            ->filterTable('blocked', true)
            ->assertActionHidden(TestAction::make('unmarkSharedAddress')->table($this->stored($this->lucia)))
            ->callAction(TestAction::make('markSharedAddress')->table($this->stored($this->lucia)))
            ->assertNotified();
        $this->assertEquals([...$before, 'email_is_shared' => true], $this->stored($this->lucia)->getAttributes());

        $this->page($this->lucia)
            ->assertActionHidden('markSharedAddress')
            ->callAction('unmarkSharedAddress')
            ->assertNotified();
        $this->assertEquals([...$before, 'email_is_shared' => false], $this->stored($this->lucia)->getAttributes());
    }

    public function test_only_blocked_records_with_an_address_have_the_action(): void
    {
        $blocked = fn (array $attributes): MemberModel => $this->memberWith([...$attributes, 'status' => 'inactive']);
        $left = $blocked(['email' => 'ana@example.test']);
        $deleted = $this->memberWith(['email' => 'eva@example.test']);
        $deleted->delete();
        $without = $blocked(['email' => null]);
        $anonymized = $blocked(['email' => 'pablo@example.test']);
        $anonymized->forceFill(['anonymized_at' => now()])->saveQuietly();
        $guardian = $this->viewerWith(self::GUARDIAN);
        $may = fn (UserModel $user, MemberModel $member): bool => $user->can('markSharedAddress', $this->stored($member));

        $this->assertTrue($may($guardian, $left));
        $this->assertTrue($may($guardian, $deleted));
        $this->assertFalse($may($guardian, $without));
        $this->assertFalse($may($guardian, $anonymized));
        $this->assertFalse($may($guardian, $this->lucia), 'Its form has the box');
        $this->assertFalse($may($this->viewerWith(array_values(array_diff(self::GUARDIAN, ['memberships:members.update']))), $left));
        $this->assertFalse($may($this->viewerWith(array_values(array_diff(self::GUARDIAN, ['memberships:members.view_blocked']))), $left));
    }

    public function test_the_action_changes_nothing_while_impersonating_in_read_only_mode(): void
    {
        $this->lucia->update(['status' => 'inactive']);
        $target = $this->actingAsPanelAdmin();
        app(ImpersonationContext::class)->activate(UserModel::factory()->admin()->create(), $target, ImpersonationMode::ReadOnly, 'log-id');

        $this->page($this->lucia)->callAction('markSharedAddress');

        $this->assertFalse($this->stored($this->lucia)->email_is_shared);
    }

    /** Whoever edits or deletes one need not know that a blocked one has the address too */
    public function test_a_blocked_record_is_marked_by_whoever_cannot_see_it(): void
    {
        $this->lucia->update(['status' => 'inactive']);
        $ana = $this->memberWith(['first_name' => 'Ana', 'email' => 'otra@example.test']);
        $blocked = $this->memberWith(['email' => 'otra@example.test', 'status' => 'expelled']);
        $this->actingAs($this->viewerWith(array_values(array_diff(self::GUARDIAN, ['memberships:members.view_blocked']))));

        $this->page($this->marta)->fillForm(['email' => 'marta@example.test'])->call('save')->assertHasNoFormErrors();
        Livewire::test(ListMembers::class)->callAction(TestAction::make('delete')->table($ana))->assertHasNoActionErrors();

        $this->assertTrue($this->stored($this->lucia)->email_is_shared);
        $this->assertTrue($this->stored($blocked)->email_is_shared);
    }

    public function test_nothing_is_marked_while_impersonating_in_read_only_mode(): void
    {
        $target = $this->actingAsPanelAdmin();
        app(ImpersonationContext::class)->activate(UserModel::factory()->admin()->create(), $target, ImpersonationMode::ReadOnly, 'log-id');

        $this->page($this->lucia)->fillForm(['email_is_shared' => true])->call('save');

        $this->assertFalse($this->stored($this->lucia)->email_is_shared);
    }

    /**
     * @return Testable<Component>
     */
    private function page(MemberModel $member): Testable
    {
        return Livewire::test(EditMember::class, ['record' => $member->getRouteKey()]);
    }

    /** What the notes for whoever answers a request say to do, each followed to the end (memberships#155) */
    public function test_a_marked_record_only_they_use_is_handed_over_once_unmarked(): void
    {
        $this->marta->forceDelete();
        $this->assertTrue($this->stored($this->lucia)->email_is_shared);
        $this->assertTrue($this->answered()->needsReview);

        $this->page($this->lucia)->fillForm(['email_is_shared' => false])->call('save')->assertHasNoFormErrors();

        $this->assertSame([$this->lucia->member_number], array_column($this->answered()->data['members'], 'member_number'));
    }

    public function test_a_blocked_one_is_handed_over_too_once_unmarked_from_its_menu(): void
    {
        $this->marta->forceDelete();
        $this->lucia->update(['status' => 'inactive']);
        $this->assertTrue($this->answered()->needsReview);

        $this->page($this->lucia)->callAction(SharedAddressActions::UNMARK)->assertHasNoActionErrors();

        $this->assertSame([$this->lucia->member_number], array_column($this->answered()->data['members'], 'member_number'));
    }

    public function test_the_record_of_an_account_is_handed_over_from_that_account(): void
    {
        $this->marta->forceDelete();
        $account = UserModel::factory()->create();
        $this->lucia->update(['user_id' => $account->id]);
        $this->assertTrue($this->answered()->needsReview);

        $this->assertSame([$this->lucia->member_number], array_column($this->answered(PersonalDataSubject::forAccount($account->id))->data['members'], 'member_number'));
    }

    public function test_nothing_is_left_of_who_had_several_records_once_each_is_emptied(): void
    {
        $child = $this->memberWith(['first_name' => 'Nora', 'email' => self::EMAIL]);
        $before = array_diff_key($this->stored($child)->getAttributes(), ['email_is_shared' => true]);

        foreach ([$this->marta, $this->lucia] as $record) {
            $record->update(['last_name' => 'Quiroga', 'phone' => '677889900', 'status' => 'inactive']);
            $this->page($record)->callAction(EmptyRecordAction::NAME, data: ['confirmation' => true])->assertHasNoActionErrors();
        }

        $rows = (string) json_encode([DB::table('memberships_members')->where('id', '!=', $child->id)->get(), DB::table('memberships_memberships')->get(), DB::table('memberships_fees')->get()], JSON_UNESCAPED_UNICODE);
        foreach (['Marta', 'Lucía', 'Quiroga', '677889900', self::EMAIL] as $theirs) {
            $this->assertStringNotContainsString($theirs, $rows);
        }
        // Somebody else's stays as it was, and is still nobody's to take
        $this->assertSame($before, array_diff_key($this->stored($child)->getAttributes(), ['email_is_shared' => true]));
        $this->assertTrue($this->answered()->needsReview);
    }

    /** What is kept under the address with no account is not found from an account that never proved it */
    public function test_the_rest_of_the_address_is_dealt_with_apart_from_the_account_of_the_record(): void
    {
        $this->marta->forceDelete();
        $account = UserModel::factory()->create();
        $this->lucia->update(['user_id' => $account->id, 'status' => 'inactive', 'left_on' => '2001-01-01']);
        EmailLogModel::query()->create(['id' => (string) Str::uuid(), 'recipient' => self::EMAIL, 'subject' => 'Tu inscripción', 'mailer' => 'smtp', 'status' => 'sent']);
        $this->assertDatabaseHas('email_logs', ['recipient' => self::EMAIL]);
        $address = $this->requests()->targetOfAddress($this->actor(), self::EMAIL);
        $ofAccount = $this->requests()->targetOfAccount($this->actor(), $account->id);

        $rest = $this->eraseAsThePanel($address);
        $this->assertTrue($rest->somethingWent);
        $this->assertDatabaseMissing('email_logs', ['recipient' => self::EMAIL]);
        $this->assertContains('memberships.member', $this->toReview($rest));
        $this->assertSame('Lucía', $this->stored($this->lucia)->first_name, 'Nobody touches it from the address');

        $this->assertNotContains('memberships.member', $this->toReview($this->eraseAsThePanel($ofAccount)));
        $this->assertSame([null, null], [$this->stored($this->lucia)->email, $this->stored($this->lucia)->user_id]);
        $this->assertStringNotContainsString('Lucía', $this->stored($this->lucia)->first_name);
    }

    /** Emptied, a record loses its account, and nothing says any more which one it was */
    public function test_one_of_several_linked_to_an_account_is_emptied_after_opening_that_account(): void
    {
        $account = UserModel::factory()->create();
        $this->lucia->update(['user_id' => $account->id, 'status' => 'inactive']);

        $this->assertSame([$this->lucia->member_number], array_column($this->answered(PersonalDataSubject::forAccount($account->id))->data['members'], 'member_number'));
        $this->eraseAsThePanel($this->requests()->targetOfAccount($this->actor(), $account->id));
        // Its period is not over, so the record stays, with the address by which the note finds it
        $this->assertSame([self::EMAIL, null], [$this->stored($this->lucia)->email, $this->stored($this->lucia)->user_id]);

        $this->page($this->lucia)->callAction(EmptyRecordAction::NAME, data: ['confirmation' => true])->assertHasNoActionErrors();
        $this->assertNull($this->stored($this->lucia)->email);
    }

    /** Why the notes say with no active or pending membership, and the guide to cancel it first */
    #[DataProvider('unfinishedMemberships')]
    public function test_a_record_with_an_unfinished_membership_is_only_emptied_once_it_is_cancelled(string $status, string $start): void
    {
        $period = $this->periodOf($this->lucia, today()->modify($start)->toDateString(), today()->addYear()->toDateString(), $status);
        $this->lucia->update(['status' => 'inactive']);

        $this->page($this->lucia)->callAction(EmptyRecordAction::NAME, data: ['confirmation' => true]);
        $this->assertSame(self::EMAIL, $this->stored($this->lucia)->email);
        $memberships = Livewire::test(MembershipsRelationManager::class, ['ownerRecord' => $this->stored($this->lucia), 'pageClass' => EditMember::class])->instance();
        $this->assertInstanceOf(MembershipsRelationManager::class, $memberships);
        $this->assertTrue($memberships->isReadOnly());

        $period->newQueryWithoutScopes()->whereKey($period->id)->update(['status' => 'cancelled']);
        $this->page($this->lucia)->callAction(EmptyRecordAction::NAME, data: ['confirmation' => true])->assertHasNoActionErrors();
        $this->assertNull($this->stored($this->lucia)->email);
    }

    /** @return iterable<string, array{string, string}> */
    public static function unfinishedMemberships(): iterable
    {
        yield 'in force' => ['active', '-1 month'];
        yield 'a renewal that has not begun' => ['pending', '+1 month'];
    }

    private function requests(): PersonalDataRequestsInterface
    {
        return app(PersonalDataRequestsInterface::class);
    }

    private function actor(): string
    {
        return (string) auth()->id();
    }

    private function eraseAsThePanel(PersonalDataTargetDTO $target): PersonalDataErasedDTO
    {
        return $this->requests()->erase($this->actor(), $target, $this->requests()->previewErasure($this->actor(), $target)->acceptance());
    }

    /** @return list<string> */
    private function toReview(PersonalDataErasedDTO $erased): array
    {
        return array_values(array_map(
            static fn (PersonalDataSourceErasureDTO $source): string => $source->key,
            array_filter($erased->kept, static fn (PersonalDataSourceErasureDTO $source): bool => $source->erasure->needsReview),
        ));
    }

    private function answered(?PersonalDataSubject $subject = null): PersonalDataExportDTO
    {
        return app(MemberPersonalDataSource::class)->exportFor($subject ?? PersonalDataSubject::forEmail(self::EMAIL));
    }
}
