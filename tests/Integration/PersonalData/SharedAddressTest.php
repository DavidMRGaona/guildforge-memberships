<?php

declare(strict_types=1);

namespace Modules\Memberships\Tests\Integration\PersonalData;

use App\Application\PersonalData\DTOs\PersonalDataErasureDTO;
use App\Application\PersonalData\DTOs\PersonalDataExportDTO;
use App\Application\PersonalData\Services\PersonalDataReaderInterface;
use App\Application\Privacy\Services\RetentionPolicyInterface;
use App\Application\Services\UserServiceInterface;
use App\Domain\PersonalData\PersonalDataErasureOutcome;
use App\Domain\PersonalData\ValueObjects\PersonalDataSubject;
use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Modules\Memberships\Application\DTOs\Import\MemberImportOptionsDTO;
use Modules\Memberships\Application\DTOs\Import\MemberImportRowDTO;
use Modules\Memberships\Application\DTOs\UpdateMemberDTO;
use Modules\Memberships\Application\Services\LinkableAccountFinderInterface;
use Modules\Memberships\Application\Services\MemberImportServiceInterface;
use Modules\Memberships\Application\Services\MemberServiceInterface;
use Modules\Memberships\Console\Commands\AnonymizeFormerMembers;
use Modules\Memberships\Infrastructure\Persistence\Eloquent\Models\MemberModel;
use Modules\Memberships\Infrastructure\Privacy\MemberPersonalDataSource;
use Modules\Memberships\Tests\Support\CreatesBlockedMembers;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\Modules\ModuleTestCase;
use Tests\Support\Privacy\FakeRetentionPolicy;

require_once __DIR__.'/../../Support/CreatesBlockedMembers.php';

/** An address several records had is still of several people when only one is left (memberships#139). */
final class SharedAddressTest extends ModuleTestCase
{
    use CreatesBlockedMembers;

    private const string EMAIL = 'familia@example.test';

    protected ?string $moduleName = 'memberships';

    protected bool $autoEnableModule = true;

    private UserModel $parent;

    private MemberModel $marta;

    private MemberModel $lucia;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(CarbonImmutable::parse('2026-01-31T12:00:00+01:00'));
        $this->app->instance(RetentionPolicyInterface::class, FakeRetentionPolicy::defaults());
        $this->app->make(Kernel::class)->registerCommand($this->app->make(AnonymizeFormerMembers::class));

        $this->parent = UserModel::factory()->create(['email' => self::EMAIL, 'email_verified_at' => now()]);
        $this->marta = $this->memberWith(['first_name' => 'Marta', 'email' => self::EMAIL]);
        $this->lucia = $this->memberWith(['email' => ' Familia@example.test ']);
    }

    /** The whole way of the issue: two of a family, one is anonymized, and whoever has the address asks */
    public function test_the_one_left_when_the_other_is_anonymized_is_never_taken_for_who_asks(): void
    {
        $this->assertNobodyIsHandedOverNorChanged();

        $this->marta->update(['status' => 'inactive', 'left_on' => '2010-01-01']);
        $this->assertSame(Command::SUCCESS, $this->app->make(Kernel::class)->call('memberships:anonymize-former-members'));

        $this->assertNotNull($this->stored($this->marta)->anonymized_at);
        $this->assertFalse($this->stored($this->marta)->email_is_shared, 'It has no address any more');
        $this->assertTrue($this->stored($this->lucia)->email_is_shared);
        $this->assertNobodyIsHandedOverNorChanged();
    }

    /** @param  callable(MemberModel): mixed  $leave */
    #[DataProvider('waysOfLeavingAnAddress')]
    public function test_the_one_left_when_the_other_leaves_the_address(callable $leave): void
    {
        $leave($this->marta);

        $this->assertTrue($this->stored($this->lucia)->email_is_shared);
        $this->assertNobodyIsHandedOverNorChanged();
    }

    /** @return iterable<string, array{callable(MemberModel): mixed}> */
    public static function waysOfLeavingAnAddress(): iterable
    {
        yield 'deleted' => [static fn (MemberModel $member) => $member->delete()];
        yield 'deleted for good' => [static fn (MemberModel $member) => $member->forceDelete()];
        yield 'another address' => [static fn (MemberModel $member) => $member->update(['email' => 'marta@example.test'])];
        yield 'no address' => [static fn (MemberModel $member) => $member->update(['email' => null])];
        yield 'another address, by the service' => [static fn (MemberModel $member) => app(MemberServiceInterface::class)->update(UpdateMemberDTO::fromArray(['id' => $member->id, 'email' => 'marta@example.test']))];
        yield 'deleted, by the service' => [static fn (MemberModel $member) => app(MemberServiceInterface::class)->delete($member->id)];
    }

    public function test_the_one_left_when_the_account_of_the_other_is_erased_past_its_period(): void
    {
        $account = UserModel::factory()->create(['email' => 'marta@example.test', 'email_verified_at' => now()]);
        $this->marta->update(['status' => 'inactive', 'left_on' => '2010-01-01', 'user_id' => $account->id]);

        $erasure = $this->erase(PersonalDataSubject::forAccount((string) $account->id, $account->email));

        $this->assertSame(PersonalDataErasureOutcome::Anonymized, $erasure);
        $this->assertTrue($this->stored($this->lucia)->email_is_shared);
        $this->assertNobodyIsHandedOverNorChanged();
    }

    /** The core tries an erasure to say what it would do, and undoes it */
    public function test_a_preview_marks_nothing(): void
    {
        $account = UserModel::factory()->create();
        $this->marta->update(['status' => 'inactive', 'left_on' => '2010-01-01', 'user_id' => $account->id]);

        DB::beginTransaction();
        $this->source()->eraseFor(PersonalDataSubject::forAccount((string) $account->id));
        DB::rollBack();

        $this->assertFalse($this->stored($this->lucia)->email_is_shared);
    }

    /** Whoever left, or was deleted, is found by the address as well */
    public function test_blocked_records_are_marked_without_moving_the_day_they_left(): void
    {
        $this->lucia->update(['status' => 'inactive']);
        $this->forgetLeavingDay($this->lucia, '2024-03-02 10:00:00');
        $deleted = $this->memberWith(['first_name' => 'Ana', 'email' => self::EMAIL]);
        $deleted->delete();
        $updatedAt = $this->stored($this->lucia)->getRawOriginal('updated_at');

        $this->marta->update(['email' => 'marta@example.test']);

        $this->assertTrue($this->stored($this->lucia)->email_is_shared);
        $this->assertTrue($this->stored($deleted)->email_is_shared);
        $this->assertSame($updatedAt, $this->stored($this->lucia)->getRawOriginal('updated_at'));
        $this->assertSame('2024-03-02', $this->stored($this->lucia)->leftOn()?->format('Y-m-d'));
    }

    public function test_leaving_marks_nobody_with_another_address_nor_who_leaves(): void
    {
        $other = $this->memberWith(['email' => 'otra@example.test']);
        $without = $this->memberWith(['email' => null]);
        $alsoWithout = $this->memberWith(['email' => '']);

        $this->marta->update(['email' => 'marta@example.test']);
        $without->delete();
        $alsoWithout->delete();
        $other->delete();

        foreach ([$this->marta, $other, $without, $alsoWithout] as $member) {
            $this->assertFalse($this->stored($member)->email_is_shared);
        }
    }

    public function test_changing_anything_else_marks_nobody(): void
    {
        $this->marta->update(['phone' => '600999999', 'email' => 'FAMILIA@example.test']);
        $this->marta->update(['status' => 'inactive']);

        $this->assertFalse($this->stored($this->marta)->email_is_shared);
        $this->assertFalse($this->stored($this->lucia)->email_is_shared);
    }

    public function test_another_address_keeps_the_mark(): void
    {
        $this->lucia->update(['email_is_shared' => true]);
        $this->lucia->update(['email' => 'lucia@example.test']);

        $this->assertTrue($this->stored($this->lucia)->email_is_shared);
    }

    /** What is saved from a whole entity knows nothing of the mark */
    public function test_saving_through_the_service_keeps_the_mark(): void
    {
        $this->lucia->update(['email_is_shared' => true]);

        app(MemberServiceInterface::class)->update(UpdateMemberDTO::fromArray(['id' => $this->lucia->id, 'phone' => '600999999']));

        $this->assertTrue($this->stored($this->lucia)->email_is_shared);
    }

    /** The account it is linked to says whose it is, whatever the address */
    public function test_a_marked_record_linked_to_the_account_is_theirs(): void
    {
        $this->marta->forceDelete();
        $this->lucia->update(['email_is_shared' => true, 'user_id' => $this->parent->id]);
        $subject = PersonalDataSubject::forAccount((string) $this->parent->id, self::EMAIL);

        $export = $this->source()->exportFor($subject);
        $this->assertSame('Lucía', $export->data['members'][0]['first_name']);
        $this->assertStringNotContainsString('shared', (string) json_encode($export->data));

        $this->erase($subject);
        $this->assertNull($this->stored($this->lucia)->user_id);
        $this->assertTrue($this->stored($this->lucia)->email_is_shared);
        $this->assertNobodyIsHandedOverNorChanged();
    }

    public function test_a_marked_record_of_another_account_is_nothing_of_who_asks(): void
    {
        $this->marta->forceDelete();
        $this->lucia->update(['email_is_shared' => true, 'user_id' => UserModel::factory()->create()->id]);

        $this->assertTrue($this->source()->exportFor(PersonalDataSubject::forAccount((string) $this->parent->id, self::EMAIL))->isEmpty());
        $this->assertSame(['notice'], array_keys($this->source()->exportFor(PersonalDataSubject::forEmail(self::EMAIL))->data));
    }

    /**
     * A child's record with the address of a parent, and the account of the child still there
     * (memberships#143).
     *
     * @param  array<string, mixed>  $account
     * @param  array<string, mixed>  $record
     */
    #[DataProvider('recordsOfAccountsThatNeverProvedTheAddress')]
    public function test_an_address_alone_is_not_handed_the_record_of_an_account_that_never_proved_it(array $account, array $record = [], bool $deactivated = false): void
    {
        $child = $this->recordOfAChildWith($account, $record, $deactivated);

        $export = $this->source()->exportFor(PersonalDataSubject::forEmail(self::EMAIL));

        $this->assertSame(['notice'], array_keys($export->data));
        $this->assertStringNotContainsString('Lucía', (string) json_encode([$export->data, $export->records], JSON_UNESCAPED_UNICODE));

        // Whoever has the account still gets it, whatever the address of the record
        $own = $this->source()->exportFor(PersonalDataSubject::forAccount((string) $child->id));
        $this->assertSame('Lucía', $own->data['members'][0]['first_name'] ?? null);
    }

    /**
     * @param  array<string, mixed>  $account
     * @param  array<string, mixed>  $record
     */
    #[DataProvider('recordsOfAccountsThatNeverProvedTheAddress')]
    public function test_an_address_alone_changes_nothing_of_an_account_that_never_proved_it(array $account, array $record = [], bool $deactivated = false): void
    {
        $child = $this->recordOfAChildWith($account, $record, $deactivated);
        $before = $this->rows();

        $erasure = DB::transaction(fn () => $this->source()->eraseFor(PersonalDataSubject::forEmail(self::EMAIL)));

        $this->assertEquals($before, $this->rows());
        $this->assertSame(PersonalDataErasureOutcome::RetainedByLaw, $erasure->outcome);
        $this->assertStringStartsWith('No podemos confirmar qué datos son tuyos con este email', (string) $erasure->retentionReason);

        // Whoever has the account can still ask for it
        $this->erase(PersonalDataSubject::forAccount((string) $child->id));
        $this->assertNull($this->stored($this->lucia)->user_id);
    }

    /** @return iterable<string, array{0: array<string, mixed>, 1?: array<string, mixed>, 2?: bool}> */
    public static function recordsOfAccountsThatNeverProvedTheAddress(): iterable
    {
        yield 'another address' => [[]];
        yield 'another address, not verified' => [['email_verified_at' => null]];
        yield 'the same address, not verified' => [['email' => self::EMAIL, 'email_verified_at' => null]];
        yield 'a deactivated account' => [[], [], true];
        yield 'a blocked record' => [[], ['status' => 'inactive', 'left_on' => '2025-06-01']];
        // The nightly run would empty it, but nobody else may ask for it
        yield 'a blocked record past its period' => [[], ['status' => 'inactive', 'left_on' => '2010-01-01']];
        yield 'a record marked as shared' => [[], ['email_is_shared' => true]];
    }

    /** Whoever has the address is the one of the account, also of a deactivated one: it proved it */
    #[DataProvider('ownersOfTheAddress')]
    public function test_an_address_alone_gets_the_record_of_who_proved_it_or_has_no_account(bool $hasAccount, bool $deactivated): void
    {
        $this->parent->update(['email' => 'Familia@Example.test']);
        $this->onlyRecordOf($this->parent);

        if (! $hasAccount) {
            $this->lucia->update(['user_id' => null]);
        }

        if ($deactivated) {
            $this->parent->delete();
        }

        $subject = PersonalDataSubject::forEmail(self::EMAIL);
        $export = $this->source()->exportFor($subject);
        $kept = DB::transaction(fn () => $this->source()->eraseFor($subject));
        $this->lucia->update(['status' => 'inactive', 'left_on' => '2010-01-01']);
        $emptied = $this->erase($subject);

        $this->assertSame('Lucía', $export->data['members'][0]['first_name'] ?? null);
        $this->assertStringStartsWith('La asociación mantiene tu ficha', (string) $kept->retentionReason);
        $this->assertSame(PersonalDataErasureOutcome::Anonymized, $emptied);
        $this->assertNotNull($this->stored($this->lucia)->anonymized_at);
    }

    /** @return iterable<string, array{bool, bool}> */
    public static function ownersOfTheAddress(): iterable
    {
        yield 'an account that verified it' => [true, false];
        yield 'a deactivated account that verified it' => [true, true];
        yield 'no account' => [false, false];
    }

    /** Not even one that would be anonymized tonight */
    public function test_a_marked_record_past_its_period_is_not_changed_for_who_asks(): void
    {
        $this->marta->forceDelete();
        $this->lucia->update(['status' => 'inactive', 'left_on' => '2010-01-01']);

        $this->assertNobodyIsHandedOverNorChanged();
    }

    public function test_the_reason_is_the_same_for_several_records_and_for_one(): void
    {
        $subject = PersonalDataSubject::forEmail(self::EMAIL);
        /** @return array{PersonalDataExportDTO, PersonalDataErasureDTO} */
        $answers = fn (): array => [
            $this->source()->exportFor($subject),
            DB::transaction(fn () => $this->source()->eraseFor($subject)),
        ];

        // Everything but the note only whoever answers reads, which does say how many there are
        $told = static fn (PersonalDataExportDTO $export, PersonalDataErasureDTO $erasure): array => [
            array_diff_key(get_object_vars($export), ['forStaff' => null]),
            array_diff_key(get_object_vars($erasure), ['forStaff' => null]),
        ];

        $several = $answers();
        $this->marta->forceDelete();
        $one = $answers();
        $this->assertEquals($told(...$several), $told(...$one));
        $this->assertNotSame($several[0]->forStaff, $one[0]->forStaff);

        [$export, $erasure] = $several;
        $this->assertSame('No podemos confirmar qué datos son tuyos con este email. Escribe a la asociación para pedir tu copia.', $export->data['notice']);
        $this->assertStringStartsWith('No podemos confirmar qué datos son tuyos con este email, así que no se cambia nada.', (string) $erasure->retentionReason);
        // A month to answer, never past the next one: 31 January → 28 February
        $this->assertSame('2026-02-28', $erasure->retainedUntil?->format('Y-m-d'));

        $this->app->setLocale('en');
        [$export, $erasure] = $answers();
        $this->assertSame('We cannot confirm which data is yours with this email. Write to the association to ask for your copy.', $export->data['notice']);
        $this->assertStringStartsWith('We cannot confirm which data is yours with this email, so nothing is changed.', (string) $erasure->retentionReason);
    }

    public function test_nobody_left_with_the_address_leaves_the_next_one_alone(): void
    {
        $this->marta->forceDelete();
        $this->lucia->forceDelete();
        $new = $this->memberWith(['email' => self::EMAIL]);

        $this->assertFalse($this->stored($new)->email_is_shared);
        $this->assertCount(1, $this->source()->exportFor(PersonalDataSubject::forEmail(self::EMAIL))->data['members']);
    }

    public function test_the_mark_changes_nothing_for_the_import_nor_for_linking_accounts(): void
    {
        $this->marta->forceDelete();
        $this->lucia->update(['email' => 'Familia@example.test']);
        $before = $this->rows();
        $this->assertTrue($this->stored($this->lucia)->email_is_shared);

        $this->assertArrayHasKey(self::EMAIL, app(LinkableAccountFinderInterface::class)->findByEmails([self::EMAIL]));

        $result = app(MemberImportServiceInterface::class)->import([
            new MemberImportRowDTO(line: 2, values: ['Nombre' => 'Pablo', 'Apellidos' => 'Prado', 'Email' => self::EMAIL]),
            new MemberImportRowDTO(line: 3, values: ['Nombre' => 'Eva', 'Apellidos' => 'Ruiz', 'Email' => 'eva@example.test']),
        ], new MemberImportOptionsDTO(linkByEmail: true));

        $this->assertSame([1, 1], [$result->createdCount, $result->report->duplicateCount()]);
        $this->assertEquals($before, array_intersect_key($this->rows(), $before));
        $this->assertFalse(MemberModel::query()->where('email', 'eva@example.test')->sole()->email_is_shared);
    }

    /**
     * A child's record with the address of a parent, linked to the child's own account: once it is gone,
     * the address alone would give the record to the parent.
     *
     * @param  callable(MemberModel, UserModel): mixed  $lose
     */
    #[DataProvider('waysOfLosingTheAccount')]
    public function test_a_record_that_loses_an_account_with_another_address_is_marked(callable $lose): void
    {
        $child = UserModel::factory()->create(['email' => 'lucia@example.test', 'email_verified_at' => now()]);
        $this->onlyRecordOf($child);

        $lose($this->lucia, $child);

        $this->assertNull($this->stored($this->lucia)->user_id);
        $this->assertTrue($this->stored($this->lucia)->email_is_shared);
        $this->assertNobodyIsHandedOverNorChanged();
    }

    /** The whole way, by the core: it empties the address of the account after asking every module */
    public function test_a_parent_never_gets_the_record_of_a_child_whose_account_is_gone(): void
    {
        $child = UserModel::factory()->create(['email' => 'lucia@example.test', 'email_verified_at' => now()]);
        $this->onlyRecordOf($child);

        app(UserServiceInterface::class)->anonymize((string) $child->id);

        $this->assertNotNull(UserModel::withTrashed()->findOrFail($child->id)->anonymized_at);
        $read = app(PersonalDataReaderInterface::class)->exportFrom('memberships.member', PersonalDataSubject::forAccount((string) $this->parent->id, self::EMAIL));
        $this->assertTrue($read->isRead());
        $this->assertSame(['notice'], array_keys($read->export?->export->data ?? []));
        $this->assertNobodyIsHandedOverNorChanged();
    }

    public function test_erasing_an_account_again_changes_nothing_stored(): void
    {
        $child = UserModel::factory()->create(['email' => 'lucia@example.test', 'email_verified_at' => now()]);
        $this->onlyRecordOf($child);
        $subject = PersonalDataSubject::forAccount((string) $child->id, $child->email);

        $this->erase($subject);
        $before = $this->rows();
        $this->travel(1)->days();
        $this->erase($subject);

        $this->assertEquals($before, $this->rows());
    }

    /** @param  callable(MemberModel, UserModel): mixed  $lose */
    #[DataProvider('waysOfLosingTheAccount')]
    public function test_a_record_that_loses_an_account_with_its_address_stays_theirs(callable $lose): void
    {
        $this->parent->update(['email' => 'eva@example.test']);
        $own = UserModel::factory()->create(['email' => self::EMAIL, 'email_verified_at' => now()]);
        $this->onlyRecordOf($own);

        $lose($this->lucia, $own);

        $this->assertNull($this->stored($this->lucia)->user_id);
        $this->assertFalse($this->stored($this->lucia)->email_is_shared);
    }

    /** @return iterable<string, array{callable(MemberModel, UserModel): mixed}> */
    public static function waysOfLosingTheAccount(): iterable
    {
        yield 'its data erased' => [static fn (MemberModel $member, UserModel $account) => DB::transaction(static fn () => app(MemberPersonalDataSource::class)->eraseFor(PersonalDataSubject::forAccount((string) $account->id, $account->email)))];
        yield 'deleted for good' => [static fn (MemberModel $member, UserModel $account) => $account->forceDelete()];
        yield 'unlinked' => [static fn (MemberModel $member) => $member->update(['user_id' => null])];
        yield 'unlinked, by the service' => [static fn (MemberModel $member) => app(MemberServiceInterface::class)->unlinkFromUser($member->id)];
    }

    /** Nobody proved it was of that account: somebody else may */
    public function test_an_address_the_account_never_verified_does_not_count_as_its_own(): void
    {
        $this->parent->update(['email' => 'eva@example.test']);
        $account = UserModel::factory()->unverified()->create(['email' => self::EMAIL]);
        $this->onlyRecordOf($account);

        $this->erase(PersonalDataSubject::forAccount((string) $account->id));

        $this->assertTrue($this->stored($this->lucia)->email_is_shared);
    }

    public function test_a_first_account_or_no_address_marks_nothing(): void
    {
        $first = UserModel::factory()->create();
        $this->onlyRecordOf($first);
        $without = $this->memberWith(['email' => null, 'user_id' => $first->id]);

        $without->update(['user_id' => null]);

        $this->assertFalse($this->stored($this->lucia)->email_is_shared);
        $this->assertFalse($this->stored($without)->email_is_shared);
    }

    /** Linked by mistake to the parent, whose address it has, and unlinked again: nothing says it is theirs */
    public function test_another_account_marks_a_record_whose_address_the_first_never_proved(): void
    {
        $this->onlyRecordOf(UserModel::factory()->create(['email' => 'lucia@example.test', 'email_verified_at' => now()]));

        $this->stored($this->lucia)->update(['user_id' => $this->parent->id]);
        $this->assertTrue($this->stored($this->lucia)->email_is_shared);

        $this->stored($this->lucia)->update(['user_id' => null]);
        $this->assertNobodyIsHandedOverNorChanged();
    }

    public function test_another_account_marks_nothing_when_the_first_had_its_address(): void
    {
        $this->onlyRecordOf($this->parent);

        $this->stored($this->lucia)->update(['user_id' => UserModel::factory()->create()->id]);

        $this->assertFalse($this->stored($this->lucia)->email_is_shared);
    }

    /** The first one marks the second, which was read before */
    public function test_two_records_of_an_account_past_their_period_keep_no_mark(): void
    {
        foreach ([$this->marta, $this->lucia] as $member) {
            $member->update(['status' => 'inactive', 'left_on' => '2010-01-01', 'user_id' => $this->parent->id]);
        }

        $this->assertSame(PersonalDataErasureOutcome::Anonymized, $this->erase(PersonalDataSubject::forAccount((string) $this->parent->id, self::EMAIL)));

        foreach ([$this->marta, $this->lucia] as $member) {
            $stored = $this->stored($member);
            $this->assertNotNull($stored->anonymized_at);
            $this->assertFalse($stored->email_is_shared);
        }
    }

    public function test_a_restored_record_is_still_protected_when_the_other_leaves_the_address(): void
    {
        $this->lucia->delete();
        $this->stored($this->lucia)->restore();

        $this->stored($this->marta)->update(['email' => 'marta@example.test']);

        $this->assertFalse($this->stored($this->lucia)->isBlocked());
        $this->assertTrue($this->stored($this->lucia)->email_is_shared);
        $this->assertNobodyIsHandedOverNorChanged();
    }

    /**
     * Two that leave the address at once, each with its own row and wanting to mark the other, would
     * block each other: whoever writes takes them all first, in the order of their ids.
     */
    public function test_records_with_the_address_are_locked_together_and_in_order(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('Row locks need PostgreSQL');
        }

        $account = UserModel::factory()->create();
        $this->marta->update(['status' => 'inactive', 'left_on' => '2010-01-01', 'user_id' => $account->id]);
        $this->lucia->update(['status' => 'inactive', 'left_on' => '2010-01-01']);

        $first = $this->firstLock(fn () => $this->erase(PersonalDataSubject::forAccount((string) $account->id)));
        $this->assertStringContainsString('LOWER(TRIM(email)) = ?', $first);
        $this->assertStringContainsString('order by "id" asc for update', $first);

        $this->assertSame($first, $this->firstLock(fn () => $this->app->make(Kernel::class)->call('memberships:anonymize-former-members')));
        $this->assertNotNull($this->stored($this->lucia)->anonymized_at);
    }

    /** @param  callable(): mixed  $write */
    private function firstLock(callable $write): string
    {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $write();
        DB::disableQueryLog();

        return (string) collect(DB::getQueryLog())->pluck('query')
            ->first(static fn (string $query): bool => str_contains($query, 'memberships_members') && str_ends_with($query, 'for update'));
    }

    /** The one record with the address, not marked, linked to the account */
    private function onlyRecordOf(UserModel $account): void
    {
        $this->marta->forceDelete();
        $this->lucia->refresh()->update(['email_is_shared' => false, 'user_id' => $account->id]);
        $this->assertFalse($this->stored($this->lucia)->email_is_shared);
    }

    /**
     * The one record with the address, linked to the account of somebody else
     *
     * @param  array<string, mixed>  $account
     * @param  array<string, mixed>  $record
     */
    private function recordOfAChildWith(array $account, array $record, bool $deactivated): UserModel
    {
        $this->parent->update(['email' => 'eva@example.test']);
        $child = UserModel::factory()->create(['email' => 'lucia@example.test', 'email_verified_at' => now(), ...$account]);
        $this->onlyRecordOf($child);
        $this->lucia->update($record);

        if ($deactivated) {
            $child->delete();
        }

        return $child;
    }

    private function assertNobodyIsHandedOverNorChanged(): void
    {
        foreach ([PersonalDataSubject::forAccount((string) $this->parent->id, self::EMAIL), PersonalDataSubject::forEmail(self::EMAIL)] as $subject) {
            $before = $this->rows();
            $export = $this->source()->exportFor($subject);

            $this->assertSame(['notice'], array_keys($export->data));
            $this->assertStringNotContainsString('Lucía', (string) json_encode([$export->data, $export->records], JSON_UNESCAPED_UNICODE));
            $this->assertSame(PersonalDataErasureOutcome::RetainedByLaw, $this->erase($subject));
            $this->assertEquals($before, $this->rows());
        }
    }

    /** @return array<string, object> */
    private function rows(): array
    {
        return DB::table('memberships_members')->get()->keyBy('id')->all();
    }

    private function source(): MemberPersonalDataSource
    {
        return $this->app->make(MemberPersonalDataSource::class);
    }

    private function erase(PersonalDataSubject $subject): PersonalDataErasureOutcome
    {
        return DB::transaction(fn (): PersonalDataErasureOutcome => $this->source()->eraseFor($subject)->outcome);
    }
}
