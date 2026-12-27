<?php

declare(strict_types=1);

namespace Modules\Memberships\Tests\Integration\Association;

use App\Application\Authorization\Contracts\AssociationMemberHistoryProviderInterface;
use App\Application\Authorization\Services\AssociationMemberHistoryInterface;
use App\Domain\Authorization\Enums\AssociationMemberCountSource;
use App\Domain\Authorization\Enums\AssociationMembershipStatus;
use App\Domain\Authorization\ValueObjects\AgeBands;
use App\Domain\Authorization\ValueObjects\MembershipDay;
use App\Domain\Authorization\ValueObjects\MembershipPeriod;
use App\Domain\PersonalData\ValueObjects\PersonalDataSubject;
use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use Carbon\CarbonImmutable;
use Closure;
use DateTimeImmutable;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Memberships\Console\Commands\ProcessExpiredMemberships;
use Modules\Memberships\Domain\Enums\MembershipStatus;
use Modules\Memberships\Domain\Enums\MemberStatus;
use Modules\Memberships\Infrastructure\Association\MembersRegisterCount;
use Modules\Memberships\Infrastructure\Association\MembersRegisterHistory;
use Modules\Memberships\Infrastructure\Persistence\Eloquent\Models\MemberModel;
use Modules\Memberships\Infrastructure\Persistence\Eloquent\Models\MembershipModel;
use Modules\Memberships\Infrastructure\Privacy\FormerMemberAnonymizer;
use Modules\Memberships\Infrastructure\Privacy\MemberPersonalDataSource;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\Authorization\AssociationMemberHistoryProviderTestCase;

/**
 * Who was a member on a day, and the members of a period, for the core's member history
 * (memberships#117): by the memberships of each record, never by its status today.
 */
final class MemberHistoryProviderTest extends AssociationMemberHistoryProviderTestCase
{
    private const string TODAY = '2026-12-22';

    protected ?string $moduleName = 'memberships';

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(CarbonImmutable::parse(self::TODAY.' 12:00:00', 'Europe/Madrid'));
        config()->set('modules.settings.memberships.permanent_member_types', ['honorary']);
    }

    protected function associationMemberHistoryProvider(): AssociationMemberHistoryProviderInterface
    {
        return $this->app->make(MembersRegisterHistory::class);
    }

    /**
     * Who left is stored in the two ways it happens: some leave in the middle of their membership, and
     * others just let it end and never renew.
     */
    protected function createRegisterMember(MembershipDay $firstDay, ?MembershipDay $lastDay, bool $withAccount, ?MembershipDay $bornOn): ?string
    {
        $leaves = $lastDay instanceof MembershipDay && $withAccount;
        $member = $this->member([
            'joined_at' => $firstDay->value.' 10:00:00',
            'birth_date' => $bornOn?->value,
            'user_id' => $withAccount ? UserModel::factory()->create()->id : null,
            'status' => $leaves ? 'inactive' : 'active',
            'left_on' => $leaves ? CarbonImmutable::parse($lastDay->value)->addDay()->toDateString() : null,
        ]);

        if ($lastDay instanceof MembershipDay && ! $leaves) {
            $this->membership($member, $firstDay->value, $lastDay->value, 'expired');
        } else {
            $this->membership($member, $firstDay->value, '2027-12-31');
        }

        return $member->user_id;
    }

    // Renewals and several memberships

    public function test_renewing_late_within_the_period_is_neither_leaving_nor_joining(): void
    {
        $member = $this->member();
        $this->membership($member, '2025-01-01', '2025-12-31', 'expired');
        $this->membership($member, '2026-03-01', '2027-02-28');

        $this->assertMovement([1, 0, 0, 1]);
        $this->assertDays($member, ['2025-12-31' => true, '2026-01-01' => false, '2026-02-28' => false, '2026-03-01' => true]);
    }

    public function test_a_gap_over_the_turn_of_the_year_leaves_one_year_and_joins_the_next(): void
    {
        $member = $this->member();
        $this->membership($member, '2025-01-01', '2025-12-15', 'expired');
        $this->membership($member, '2026-01-10', '2027-01-09');

        $this->assertMovement([0, 1, 1, 0], '2025-01-01', '2025-12-31');
        $this->assertMovement([0, 1, 0, 1]);
    }

    public function test_a_member_with_several_memberships_is_one_person(): void
    {
        $member = $this->member();
        $this->membership($member, '2025-01-01', '2025-12-31', 'expired');
        $this->membership($member, '2026-01-01', '2026-12-31');
        // Overlaps the one before
        $this->membership($member, '2026-06-01', '2027-05-31');

        $this->assertMovement([1, 0, 0, 1]);
        $this->assertDays($member, ['2025-12-31' => true, '2026-01-01' => true, '2026-07-01' => true]);
    }

    public function test_coming_and_going_twice_within_the_period_is_one_join_and_one_leave(): void
    {
        $member = $this->member();
        $this->membership($member, '2026-02-01', '2026-03-31', 'expired');
        $this->membership($member, '2026-05-01', '2026-06-30', 'expired');

        $this->assertMovement([0, 1, 1, 0]);
    }

    // Whoever left

    #[DataProvider('statusesOfWhoLeft')]
    public function test_who_left_counts_until_the_day_before_they_did(string $status): void
    {
        $member = $this->member(['status' => $status, 'left_on' => '2026-04-10']);
        $this->membership($member, '2026-01-01', '2026-12-31');
        // Paid ahead: they had already left when it began
        $this->membership($member, '2026-06-01', '2027-05-31');

        $this->assertMovement([0, 1, 1, 0]);
        $this->assertDays($member, ['2026-01-01' => true, '2026-04-09' => true, '2026-04-10' => false, '2026-07-01' => false, self::TODAY => false]);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function statusesOfWhoLeft(): array
    {
        return ['who left' => ['inactive'], 'who was expelled' => ['expelled']];
    }

    public function test_who_left_still_counts_in_the_years_they_were_a_member(): void
    {
        $member = $this->member(['status' => 'expelled', 'left_on' => '2026-04-10']);
        $this->membership($member, '2024-01-01', '2024-12-31', 'expired');
        $this->membership($member, '2025-01-01', '2025-12-31', 'expired');

        $this->assertMovement([1, 0, 0, 1], '2025-01-01', '2025-12-31');
        $this->assertMovement([1, 0, 1, 0]);
    }

    public function test_joining_and_leaving_the_same_day_never_counts(): void
    {
        $member = $this->member(['status' => 'inactive', 'left_on' => '2026-05-05']);
        $this->membership($member, '2026-05-05', '2027-05-04');
        $this->member(['member_type' => 'honorary', 'joined_at' => '2026-05-05 10:00:00', 'status' => 'inactive', 'left_on' => '2026-05-05']);

        $this->assertMovement([0, 0, 0, 0]);
        $this->assertDays($member, ['2026-05-04' => false, '2026-05-05' => false]);
    }

    public function test_leaving_today_is_no_longer_a_member_today(): void
    {
        $member = $this->member();
        $this->membership($member, '2026-01-01', '2026-12-31');
        $member->update(['status' => MemberStatus::Inactive]);

        $this->assertDays($member, ['2026-12-21' => true, self::TODAY => false]);
        $this->assertMovement([0, 1, 1, 0], '2026-01-01', self::TODAY);
    }

    public function test_a_membership_tells_until_when_when_the_day_of_leaving_was_not_kept(): void
    {
        $member = $this->member(['status' => 'inactive']);
        $this->membership($member, '2025-01-01', '2025-12-31', 'expired');
        $this->forgetLeavingDay($member, '2026-02-10 10:00:00');

        $this->assertDays($member, ['2025-12-31' => true, '2026-01-01' => false]);
        $this->assertMovement([1, 0, 1, 0]);
    }

    /** The membership in course says nothing of when they left, and the record only that they had by then */
    #[DataProvider('statusesOfWhoLeft')]
    public function test_the_membership_in_course_is_unknown_when_the_day_of_leaving_was_not_kept(string $status): void
    {
        $member = $this->member(['status' => $status]);
        $this->membership($member, '2025-01-01', '2025-12-31', 'expired');
        $this->membership($member, '2026-01-01', '2026-12-31');
        // Paid ahead: they had already left when it began
        $this->membership($member, '2026-06-01', '2027-05-31');
        $this->forgetLeavingDay($member, '2026-03-10 10:00:00');

        $this->assertDays($member, [
            '2025-12-31' => true,
            '2026-01-01' => null,
            '2026-03-09' => null,
            '2026-03-10' => false,
            '2026-10-01' => false,
            self::TODAY => false,
        ]);
        $this->assertMovement([0, 1, 0, 1], '2025-01-01', '2025-12-31');
        // A member at the start and not at the close, whatever the days between
        $this->assertMovement([1, 0, 1, 0]);
        $this->assertMovement([null, null, null, null], '2026-01-01', '2026-02-28');
        $this->assertMovement([null, null, null, 0], '2026-02-01', '2026-11-30');
    }

    public function test_a_membership_ending_the_day_before_the_record_said_they_had_left_counts_whole(): void
    {
        $ended = $this->member(['status' => 'inactive']);
        $this->membership($ended, '2025-03-10', '2026-03-09', 'expired');
        $this->forgetLeavingDay($ended, '2026-03-10 10:00:00');
        $inCourse = $this->member(['status' => 'inactive']);
        $this->membership($inCourse, '2025-03-11', '2026-03-10', 'expired');
        $this->forgetLeavingDay($inCourse, '2026-03-10 10:00:00');

        $this->assertDays($ended, ['2026-03-09' => true, '2026-03-10' => false]);
        $this->assertDays($inCourse, ['2026-03-09' => null, '2026-03-10' => false]);
    }

    /** Deleted while still a member: the deletion is the day they left, whatever their membership had left */
    public function test_a_record_deleted_before_the_day_was_kept_left_that_day(): void
    {
        $member = $this->member();
        $this->membership($member, '2026-01-01', '2026-12-31');
        $honorary = $this->member(['member_type' => 'honorary', 'joined_at' => '2025-01-01 10:00:00']);

        foreach ([$member, $honorary] as $deleted) {
            $deleted->delete();
            DB::table('memberships_members')->where('id', $deleted->id)->update(['left_on' => null, 'deleted_at' => '2026-04-10 10:00:00']);
            $this->assertDays($deleted, ['2026-04-09' => true, '2026-04-10' => false, '2026-10-01' => false]);
        }

        $this->assertMovement([1, 1, 2, 0]);
    }

    /** Before left_by, writing on one of those filled left_on with the latest day it may have been */
    #[DataProvider('statusesOfAMember')]
    public function test_a_record_deleted_while_a_member_left_that_day_whatever_later_one_was_kept(string $status): void
    {
        $member = $this->member(['status' => $status]);
        $this->membership($member, '2026-01-01', '2026-10-31', 'expired');
        $member->delete();
        DB::table('memberships_members')->where('id', $member->id)->update(['left_on' => '2026-10-31', 'deleted_at' => '2026-04-10 10:00:00']);

        $this->assertDays($member, ['2026-04-09' => true, '2026-04-10' => false, '2026-10-01' => false]);
        $this->assertMovement([0, 1, 1, 0]);

        // The retention period still counts from the day that was kept
        $stored = MemberModel::everyRecord()->findOrFail($member->id);
        $this->assertSame(['2026-10-31', '2026-10-31'], [$stored->leftOn()?->format('Y-m-d'), $stored->retentionCountsFrom()?->format('Y-m-d')]);

        $this->app->make(FormerMemberAnonymizer::class)->anonymize($stored);
        $this->assertDays(MemberModel::everyRecord()->findOrFail($member->id), ['2026-04-09' => true, '2026-04-10' => false]);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function statusesOfAMember(): array
    {
        return ['active' => ['active'], 'suspended' => ['suspended']];
    }

    /** Whoever had left before is another matter: the day kept is the one they left */
    public function test_a_record_deleted_after_leaving_left_the_day_that_was_kept(): void
    {
        $member = $this->member(['status' => 'inactive', 'left_on' => '2026-03-01']);
        $this->membership($member, '2026-01-01', '2026-12-31');
        $member->delete();
        DB::table('memberships_members')->where('id', $member->id)->update(['deleted_at' => '2026-04-10 10:00:00']);

        $this->assertDays($member, ['2026-02-28' => true, '2026-03-01' => false, '2026-04-09' => false]);
    }

    /**
     * What writes on a record keeps the day leftOn() says, which for these is only the latest it may have been.
     */
    #[DataProvider('waysToWriteOnARecord')]
    public function test_writing_on_a_record_never_turns_what_is_unknown_into_a_figure(Closure $write): void
    {
        $regular = $this->member(['status' => 'inactive']);
        $this->membership($regular, '2025-01-01', '2025-12-31', 'expired');
        $this->membership($regular, '2026-01-01', '2026-12-31');
        $honorary = $this->member(['member_type' => 'honorary', 'status' => 'expelled', 'joined_at' => '2025-03-01 10:00:00']);
        $deleted = $this->member();
        $this->membership($deleted, '2025-01-01', '2026-12-31');
        $deleted->delete();
        $accounts = [];

        foreach ([$regular, $honorary, $deleted] as $member) {
            $accounts[$member->id] = UserModel::factory()->create()->id;
            $this->forgetLeavingDay($member, '2026-03-10 10:00:00');
            DB::table('memberships_members')->where('id', $member->id)->update(['user_id' => $accounts[$member->id]]);
        }

        DB::table('memberships_members')->where('id', $deleted->id)->update(['deleted_at' => '2026-05-10 10:00:00']);
        $before = $this->everythingTold($accounts);
        $this->assertSame([null, null], [$before['2025-01-01'][0], $before[$honorary->id.' 2026-02-01']], 'Something is unknown to begin with');

        foreach ([$regular, $honorary, $deleted] as $member) {
            $write(MemberModel::everyRecord()->findOrFail($member->id));
            // The link goes with the data, and the days are asked by account
            DB::table('memberships_members')->where('id', $member->id)->update(['user_id' => $accounts[$member->id]]);
        }

        $this->assertSame($before, $this->everythingTold($accounts));
    }

    /**
     * @return iterable<string, array{Closure}>
     */
    public static function waysToWriteOnARecord(): iterable
    {
        yield 'saving it as it is' => [static fn (MemberModel $member) => $member->update(['notes' => 'Algo'])];
        yield 'saving the day shown as it is' => [static fn (MemberModel $member) => $member->update(['notes' => 'Algo', 'left_on' => $member->leftOn()?->format('Y-m-d')])];
        yield 'saving it twice' => [static function (MemberModel $member): void {
            $member->update(['notes' => 'Algo']);
            MemberModel::everyRecord()->findOrFail($member->id)->update(['notes' => null, 'left_on' => $member->leftOn()?->format('Y-m-d')]);
        }];
        yield 'deleting it' => [static fn (MemberModel $member) => $member->trashed() ? null : $member->delete()];
        yield 'anonymizing it' => [static fn (MemberModel $member) => app(FormerMemberAnonymizer::class)->anonymize($member)];
        yield 'saving, deleting and anonymizing it' => [static function (MemberModel $member): void {
            $member->update(['notes' => 'Algo']);
            $member->trashed() ?: $member->delete();
            app(FormerMemberAnonymizer::class)->anonymize(MemberModel::everyRecord()->findOrFail($member->id));
        }];
        yield 'erasing the data of the account' => [static fn (MemberModel $member) => app(MemberPersonalDataSource::class)->eraseFor(PersonalDataSubject::forAccount((string) $member->user_id))];
    }

    public function test_restoring_a_deleted_record_that_had_left_keeps_what_is_unknown(): void
    {
        $member = $this->permanentWhoLeftSomeDay(joinedOn: '2024-03-01', writtenOn: '2026-06-15');
        DB::table('memberships_members')->where('id', $member->id)->update(['deleted_at' => '2026-07-01 10:00:00']);

        MemberModel::everyRecord()->findOrFail($member->id)->restore();

        $this->assertDays($member, ['2024-02-29' => false, '2026-05-01' => null, '2026-06-30' => null, '2026-07-01' => false]);
    }

    public function test_a_day_somebody_gives_makes_it_known(): void
    {
        $member = $this->permanentWhoLeftSomeDay(joinedOn: '2024-03-01', writtenOn: '2026-06-15');
        // Kept as the latest it may have been
        $member = MemberModel::everyRecord()->findOrFail($member->id);
        $member->update(['notes' => 'Algo']);
        $this->assertDays($member, ['2026-05-01' => null]);

        MemberModel::everyRecord()->findOrFail($member->id)->update(['left_on' => '2026-05-01']);

        $this->assertDays($member, ['2026-04-30' => true, '2026-05-01' => false]);
        $this->assertMovement([1, 0, 1, 0]);
    }

    /** memberships#154: the panel gives the day without bringing them back, and it may be the very one it shows */
    #[DataProvider('realDays')]
    public function test_the_day_corrected_from_the_panel_gives_the_figures_back(string $day): void
    {
        $member = $this->permanentWhoLeftSomeDay(joinedOn: '2024-03-01', writtenOn: '2026-06-15');
        $this->assertMovement([null, null, null, null], '2025-01-01', '2025-12-31');

        MemberModel::everyRecord()->findOrFail($member->id)->correctLeavingDay(new DateTimeImmutable($day));

        $this->assertNull($this->goneByKept($member));
        $this->assertDays($member, [CarbonImmutable::parse($day)->subDay()->toDateString() => true, $day => false, self::TODAY => false]);
        $this->assertMovement([1, 0, 0, 1], '2025-01-01', '2025-12-31');
        $this->assertMovement([1, 0, 1, 0]);

        // Written on again, it stays the day itself
        MemberModel::everyRecord()->findOrFail($member->id)->update(['notes' => 'Otra']);
        $this->assertNull($this->goneByKept($member));
    }

    /** @return array<string, array{string}> */
    public static function realDays(): array
    {
        return ['another one' => ['2026-05-01'], 'the estimate' => ['2026-06-15']];
    }

    /** The long way round, which still works */
    public function test_coming_back_and_leaving_again_with_the_real_day_makes_it_known(): void
    {
        $member = $this->permanentWhoLeftSomeDay(joinedOn: '2024-03-01', writtenOn: '2026-06-15');
        // So left_by says that nobody kept the day
        MemberModel::everyRecord()->findOrFail($member->id)->update(['notes' => 'Algo']);
        $this->assertSame('2026-06-15', $this->goneByKept($member));

        MemberModel::everyRecord()->findOrFail($member->id)->update(['status' => MemberStatus::Active]);
        $this->assertNull($this->goneByKept($member));
        $this->assertDays($member, ['2026-05-01' => true, self::TODAY => true]);

        // Leaving now clears it by itself, wherever one came from
        DB::table('memberships_members')->where('id', $member->id)->update(['left_by' => '2026-06-15']);
        MemberModel::everyRecord()->findOrFail($member->id)->update(['status' => MemberStatus::Inactive, 'left_on' => '2026-05-01']);
        $this->assertNull($this->goneByKept($member));

        $this->assertDays($member, ['2026-04-30' => true, '2026-05-01' => false, self::TODAY => false]);
    }

    public function test_a_membership_counts_from_its_first_day_whenever_they_joined(): void
    {
        $member = $this->member(['joined_at' => '2026-03-15 10:00:00']);
        $this->membership($member, '2026-01-01', '2026-12-31');

        $this->assertDays($member, ['2025-12-31' => false, '2026-01-01' => true, '2026-03-14' => true]);
        $this->assertMovement([0, 1, 0, 1]);
    }

    public function test_a_deleted_record_counts_until_the_day_before_it_was(): void
    {
        $member = $this->member();
        $this->membership($member, '2025-01-01', '2026-12-31');
        $honorary = $this->member(['member_type' => 'honorary', 'joined_at' => '2025-03-01 10:00:00']);

        $this->travelTo(CarbonImmutable::parse('2026-04-10 12:00:00', 'Europe/Madrid'));
        $member->delete();
        $honorary->delete();
        $this->travelTo(CarbonImmutable::parse(self::TODAY.' 12:00:00', 'Europe/Madrid'));

        $this->assertMovement([2, 0, 2, 0]);
        $this->assertDays($member, ['2026-04-09' => true, '2026-04-10' => false]);
        $this->assertDays($honorary, ['2025-02-28' => false, '2025-03-01' => true, '2026-04-09' => true, '2026-04-10' => false]);
    }

    public function test_anonymizing_a_record_changes_no_figure_but_the_ages(): void
    {
        $regular = $this->member(['status' => 'inactive', 'left_on' => '2026-04-10', 'birth_date' => '1990-01-01']);
        $this->membership($regular, '2025-01-01', '2026-12-31');
        $honorary = $this->member(['member_type' => 'honorary', 'status' => 'expelled', 'left_on' => '2026-05-10', 'joined_at' => '2024-01-01 10:00:00', 'birth_date' => '1960-01-01']);
        $this->membership($this->member(['birth_date' => '1990-01-01']), '2025-01-01', '2026-12-31');

        $this->assertMovement([3, 0, 2, 1]);
        $this->assertAges([0, 3], 0, '2025-12-31');

        foreach ([$regular, $honorary] as $member) {
            $this->app->make(FormerMemberAnonymizer::class)->anonymize(MemberModel::everyRecord()->findOrFail($member->id));
        }

        $this->assertMovement([3, 0, 2, 1]);
        $this->assertAges([0, 1], 2, '2025-12-31');
    }

    // Suspended

    public function test_a_suspended_member_counts_on_past_days_but_not_today(): void
    {
        $member = $this->member(['status' => 'suspended']);
        $this->membership($member, '2025-01-01', '2026-12-31');
        $honorary = $this->member(['member_type' => 'honorary', 'joined_at' => '2025-01-01 10:00:00', 'status' => 'suspended']);

        $this->assertMovement([2, 0, 0, 2]);
        // Accepted: suspensions keep no dates, and today's count leaves them out
        $this->assertMovement([2, 0, 2, 0], '2026-01-01', self::TODAY);

        foreach ([$member, $honorary] as $suspended) {
            $this->assertDays($suspended, ['2025-06-01' => true, '2026-12-21' => true, self::TODAY => null]);
        }
    }

    /** They still belong to the association, so nobody may take the answer of today for a no */
    public function test_an_account_of_a_suspended_member_is_unknown_today_whatever_their_memberships(): void
    {
        $without = $this->member(['status' => 'suspended']);
        $ended = $this->member(['status' => 'suspended']);
        $this->membership($ended, '2025-01-01', '2025-12-31', 'expired');

        // Past days are told by their memberships alone
        $this->assertDays($without, ['2026-12-21' => false, self::TODAY => null]);
        $this->assertDays($ended, ['2025-12-31' => true, '2026-12-21' => false, self::TODAY => null]);
    }

    public function test_a_suspended_member_leaves_every_figure_known_and_is_not_counted_today(): void
    {
        $this->membership($this->member(['status' => 'suspended', 'birth_date' => '1990-01-01']), '2026-01-01', '2026-12-31');
        $this->membership($this->member(['birth_date' => '1990-01-01']), '2026-01-01', '2026-12-31');

        $this->assertMovement([0, 2, 1, 1], '2026-01-01', self::TODAY);
        $this->assertAges([0, 1], 0, self::TODAY);
        $this->assertSame(1, $this->app->make(MembersRegisterCount::class)->currentCount());
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    #[DataProvider('whoeverIsNoMemberToday')]
    public function test_only_a_suspended_member_who_still_belongs_is_unknown_today(array $attributes, bool $isDeleted): void
    {
        $member = $this->member($attributes);
        $this->membership($member, '2025-01-01', '2025-12-31', 'expired');

        if ($isDeleted) {
            $member->delete();
        }

        $this->assertDays($member, [self::TODAY => false]);
    }

    /**
     * @return array<string, array{array<string, mixed>, bool}>
     */
    public static function whoeverIsNoMemberToday(): array
    {
        return [
            'active without a membership in force' => [['status' => 'active'], false],
            'who left' => [['status' => 'inactive'], false],
            'expelled' => [['status' => 'expelled'], false],
            'suspended and deleted' => [['status' => 'suspended'], true],
            'suspended and anonymized' => [['status' => 'suspended', 'anonymized_at' => '2026-12-01 10:00:00', 'left_on' => '2026-12-01'], false],
        ];
    }

    public function test_an_account_with_a_suspended_record_is_a_member_today_when_another_says_so(): void
    {
        $member = UserModel::factory()->create()->id;
        $this->member(['user_id' => $member, 'status' => 'suspended']);
        $this->membership($this->member(['user_id' => $member]), '2026-01-01', '2026-12-31');
        $unknown = UserModel::factory()->create()->id;
        $this->member(['user_id' => $unknown, 'status' => 'inactive']);
        $this->member(['user_id' => $unknown, 'status' => 'suspended']);
        $this->member(['user_id' => $unknown]);

        $this->assertAccount($member, [self::TODAY => true]);
        $this->assertAccount($unknown, [self::TODAY => null]);
    }

    /** What the core reads before deactivating an account nobody uses */
    public function test_the_core_is_told_that_a_suspended_member_is_unknown_today(): void
    {
        $accounts = [];

        foreach (['suspended', 'inactive', 'active'] as $status) {
            $accounts[$status] = UserModel::factory()->create()->id;
            $this->member(['user_id' => $accounts[$status], 'status' => $status]);
        }

        $answer = $this->app->make(AssociationMemberHistoryInterface::class)->membersOn(MembershipDay::fromString(self::TODAY), array_values($accounts));

        $this->assertSame(AssociationMemberCountSource::Register, $answer->source);
        $this->assertSame(
            [AssociationMembershipStatus::Unknown, AssociationMembershipStatus::NotMember, AssociationMembershipStatus::NotMember],
            array_map($answer->statusOf(...), array_values($accounts)),
        );
        $this->assertFalse($answer->approximate);
    }

    // Permanent types

    public function test_a_permanent_member_counts_from_the_day_they_joined(): void
    {
        $member = $this->member(['member_type' => 'honorary', 'joined_at' => '2026-02-15 10:00:00']);

        $this->assertDays($member, ['2026-02-14' => false, '2026-02-15' => true, self::TODAY => true]);
        $this->assertMovement([0, 1, 0, 1]);
    }

    public function test_a_permanent_member_who_left_counts_until_the_day_before(): void
    {
        $member = $this->member(['member_type' => 'honorary', 'joined_at' => '2024-02-15 10:00:00', 'status' => 'inactive', 'left_on' => '2026-04-10']);

        $this->assertDays($member, ['2025-06-01' => true, '2026-04-09' => true, '2026-04-10' => false]);
        $this->assertMovement([1, 0, 1, 0]);
    }

    public function test_the_day_they_joined_is_a_day_of_the_display_zone(): void
    {
        // Already 1 January 2026 in Madrid
        $member = $this->member(['member_type' => 'honorary', 'joined_at' => CarbonImmutable::parse('2025-12-31 23:30:00', 'UTC')]);

        $this->assertDays($member, ['2025-12-31' => false, '2026-01-01' => true]);
        $this->assertMovement([0, 1, 0, 1]);
    }

    public function test_only_the_types_marked_as_permanent_count_without_a_membership(): void
    {
        $member = $this->member(['member_type' => 'honorary', 'joined_at' => '2024-01-01 10:00:00']);
        config()->set('modules.settings.memberships.permanent_member_types', []);

        $this->assertDays($member, ['2025-06-01' => false, self::TODAY => false]);
    }

    public function test_a_permanent_member_is_unknown_when_nobody_kept_the_day_they_left(): void
    {
        $member = $this->permanentWhoLeftSomeDay(joinedOn: '2024-03-01', writtenOn: '2026-06-15');

        $this->assertDays($member, [
            '2024-02-29' => false,
            '2024-03-01' => null,
            '2026-06-14' => null,
            // The record already said they had left
            '2026-06-15' => false,
            self::TODAY => false,
        ]);
    }

    public function test_the_figures_are_unknown_while_somebody_is(): void
    {
        $this->membership($this->member(), '2023-01-01', '2026-12-31');
        $this->permanentWhoLeftSomeDay(joinedOn: '2024-03-01', writtenOn: '2026-06-15');

        // Before they joined, and once they had surely left, nothing is missing
        $this->assertMovement([1, 0, 0, 1], '2023-06-01', '2024-02-29');
        $this->assertMovement([1, 0, 0, 1], '2026-07-01', '2026-11-30');
        // Unknown at the close, so nothing is told
        $this->assertMovement([null, null, null, null], '2025-01-01', '2025-12-31');
        $this->assertMovement([null, null, null, null], '2024-01-01', '2024-12-31');
        // Known at the close, unknown before it
        $this->assertMovement([null, null, null, 1]);
        $this->assertMovement([null, null, null, 1], '2024-01-01', '2026-11-30');
    }

    public function test_the_memberships_of_a_permanent_member_tell_what_the_record_cannot(): void
    {
        $member = $this->permanentWhoLeftSomeDay(joinedOn: '2024-03-01', writtenOn: '2026-06-15');
        $this->membership($member, '2025-01-01', '2025-12-31', 'expired');

        $this->assertDays($member, ['2024-12-31' => null, '2025-01-01' => true, '2025-12-31' => true, '2026-01-01' => null]);
        // A member at the start, whatever happened later in between, and not one at the close
        $this->assertMovement([1, 0, 1, 0]);
    }

    // The status of each membership

    public function test_a_membership_waiting_or_cancelled_never_counts(): void
    {
        $waiting = $this->member();
        $this->membership($waiting, '2025-01-01', '2027-12-31', 'pending');
        $cancelled = $this->member();
        $membership = $this->membership($cancelled, '2025-01-01', '2027-12-31');
        $membership->update(['status' => MembershipStatus::Cancelled]);

        $this->assertMovement([0, 0, 0, 0]);

        foreach ([$waiting, $cancelled] as $member) {
            $this->assertDays($member, ['2025-06-01' => false, '2026-12-21' => false, self::TODAY => false]);
        }
    }

    public function test_a_membership_expired_by_hand_counts_until_the_day_before(): void
    {
        $member = $this->member();
        $membership = $this->membership($member, '2025-01-01', '2026-12-31');
        // Already 10 April in Madrid
        $this->travelTo(CarbonImmutable::parse('2026-04-09 22:30:00', 'UTC'));
        $membership->update(['status' => MembershipStatus::Expired]);
        $this->travelTo(CarbonImmutable::parse(self::TODAY.' 12:00:00', 'Europe/Madrid'));

        $this->assertDays($member, ['2026-04-09' => true, '2026-04-10' => false, '2026-05-01' => false]);
        $this->assertMovement([1, 0, 1, 0]);
    }

    public function test_a_membership_expired_by_the_daily_command_counts_to_its_last_day(): void
    {
        $member = $this->member();
        $this->membership($member, '2025-12-22', '2026-12-21');
        $kernel = $this->app->make(Kernel::class);
        $kernel->registerCommand($this->app->make(ProcessExpiredMemberships::class));
        $this->assertSame(0, $kernel->call('memberships:process-expired'));

        $this->assertSame('expired', MembershipModel::query()->where('member_id', $member->id)->firstOrFail()->status->value);
        $this->assertDays($member, ['2026-12-21' => true, self::TODAY => false]);
    }

    // The ends of the year

    public function test_the_last_and_first_days_of_the_year_belong_to_each_one(): void
    {
        $this->membership($this->member(), '2025-01-01', '2025-12-31', 'expired');
        $this->membership($this->member(), '2026-01-01', '2026-12-31');
        $this->member(['member_type' => 'honorary', 'joined_at' => '2020-01-01 10:00:00', 'status' => 'inactive', 'left_on' => '2026-01-01']);

        $this->assertMovement([1, 1, 0, 2], '2025-01-01', '2025-12-31');
        $this->assertMovement([2, 1, 2, 1]);
    }

    public function test_a_period_of_one_day_is_told_like_any_other(): void
    {
        $this->membership($this->member(), '2026-03-01', '2026-03-01', 'expired');

        $this->assertMovement([0, 1, 0, 1], '2026-03-01', '2026-03-01');
        $this->assertMovement([1, 0, 1, 0], '2026-03-02', '2026-03-02');
    }

    // Ages

    public function test_the_members_at_the_close_are_split_by_their_age_that_day(): void
    {
        // 18 on the day of the close, 17 until the day after, and two without a usable date
        $this->membership($this->member(['birth_date' => '2008-11-30']), '2026-01-01', '2026-12-31');
        $this->membership($this->member(['birth_date' => '2008-12-01']), '2026-01-01', '2026-12-31');
        $this->membership($this->member(), '2026-01-01', '2026-12-31');
        $this->membership($this->member(['birth_date' => '2026-12-01']), '2026-01-01', '2026-12-31');
        // Not a member at the close
        $this->membership($this->member(['birth_date' => '1990-01-01']), '2026-01-01', '2026-06-30', 'expired');

        $this->assertAges([1, 1], 2, '2026-11-30');
    }

    public function test_the_ages_are_told_when_only_the_close_is_known(): void
    {
        $this->permanentWhoLeftSomeDay(joinedOn: '2024-03-01', writtenOn: '2026-06-15');
        $this->membership($this->member(['birth_date' => '1990-01-01']), '2026-01-01', '2026-12-31');

        $this->assertAges([0, 1], 0, '2026-11-30');
    }

    public function test_there_are_no_ages_without_bands_or_without_the_close(): void
    {
        $this->permanentWhoLeftSomeDay(joinedOn: '2024-03-01', writtenOn: '2026-06-15');
        $history = $this->associationMemberHistoryProvider();

        $this->assertNull($history->movement($this->period('2026-01-01', '2026-11-30'), null)->closingByAge);
        $this->assertNull($history->movement($this->period('2025-01-01', '2025-12-31'), AgeBands::startingAt(0, 18))->closingByAge);
    }

    // Today

    /** Every status of a record with every one of a membership, in and out of its dates, against today's count */
    public function test_the_close_of_today_is_always_the_count_of_today(): void
    {
        foreach (['regular', 'honorary'] as $type) {
            foreach (MemberStatus::cases() as $status) {
                foreach (MembershipStatus::cases() as $membershipStatus) {
                    foreach ([['2026-01-01', '2026-12-31'], ['2025-01-01', '2026-12-21'], [self::TODAY, '2027-12-21'], ['2025-12-23', self::TODAY], ['2026-12-23', '2027-12-22']] as [$start, $end]) {
                        $member = $this->member(['member_type' => $type, 'status' => $status, 'joined_at' => '2026-01-01 10:00:00']);
                        $this->membership($member, $start, $end, $membershipStatus->value);
                    }
                }

                $this->member(['member_type' => $type, 'status' => $status, 'joined_at' => '2026-01-01 10:00:00']);
                // Joined later than today by mistake: the count of today does not look at it
                $this->member(['member_type' => $type, 'status' => $status, 'joined_at' => '2027-01-01 10:00:00']);
                $deleted = $this->member(['member_type' => $type, 'status' => $status, 'joined_at' => '2026-01-01 10:00:00']);
                $this->membership($deleted, '2026-01-01', '2026-12-31');
                $deleted->delete();
            }
        }

        $count = $this->app->make(MembersRegisterCount::class)->currentCount();
        $movement = $this->associationMemberHistoryProvider()->movement($this->period('2026-01-01', self::TODAY), AgeBands::startingAt(0));

        $this->assertGreaterThan(0, $count);
        $this->assertSame($count, $movement->closing);
        $this->assertNull($movement->brokenRule(AgeBands::startingAt(0)));
    }

    public function test_only_today_is_exact(): void
    {
        $member = $this->member(['user_id' => UserModel::factory()->create()->id]);
        $history = $this->associationMemberHistoryProvider();

        $this->assertFalse($history->membersOn(MembershipDay::fromString(self::TODAY), [(string) $member->user_id])->approximate);
        $this->assertTrue($history->membersOn(MembershipDay::fromString('2026-12-21'), [(string) $member->user_id])->approximate);
        // It starts with the members of the day before
        $this->assertTrue($history->movement($this->period(self::TODAY, self::TODAY), null)->approximate);
    }

    public function test_an_empty_register_has_no_members(): void
    {
        $this->assertMovement([0, 0, 0, 0]);
        $this->assertAges([0, 0], 0, '2026-11-30');
    }

    // Accounts

    public function test_an_account_linked_to_several_records_is_a_member_when_any_of_them_is(): void
    {
        $account = UserModel::factory()->create()->id;
        $this->membership($this->member(['user_id' => $account]), '2025-01-01', '2025-12-31', 'expired');
        $this->membership($this->member(['user_id' => $account]), '2026-03-01', '2026-12-31');

        $this->assertAccount($account, ['2025-06-01' => true, '2026-02-01' => false, '2026-04-01' => true, self::TODAY => true]);
        // The figures count records, as today's count does
        $this->assertMovement([1, 1, 1, 1]);
    }

    public function test_an_account_linked_to_several_records_is_unknown_only_when_none_says_it_is(): void
    {
        $account = UserModel::factory()->create()->id;
        $this->permanentWhoLeftSomeDay(joinedOn: '2024-03-01', writtenOn: '2026-06-15', account: $account);
        $this->membership($this->member(['user_id' => $account]), '2026-01-01', '2026-12-31');

        $this->assertAccount($account, ['2024-02-01' => false, '2025-06-01' => null, '2026-02-01' => true]);
    }

    public function test_an_account_without_a_record_was_not_a_member(): void
    {
        $this->assertAccount(UserModel::factory()->create()->id, ['2025-06-01' => false, self::TODAY => false]);
    }

    // What it reads

    public function test_the_queries_do_not_grow_with_who_left_before_the_day_was_kept(): void
    {
        $accounts = [UserModel::factory()->create()->id];
        $this->permanentWhoLeftSomeDay(joinedOn: '2024-03-01', writtenOn: '2026-06-15', account: $accounts[0]);
        $forOne = count($this->queries($accounts));

        for ($i = 0; $i < 4; $i++) {
            $accounts[] = $account = UserModel::factory()->create()->id;
            $member = $this->permanentWhoLeftSomeDay(joinedOn: '2024-03-01', writtenOn: '2026-06-15', account: $account);
            $this->membership($member, '2025-01-01', '2025-12-31', 'expired');
        }

        $this->assertCount($forOne, $this->queries($accounts));
    }

    public function test_it_never_reads_who_they_are_nor_a_date_of_birth_nobody_asked_for(): void
    {
        $member = $this->member(['user_id' => UserModel::factory()->create()->id]);
        $sql = implode("\n", $this->queries([(string) $member->user_id]));

        foreach (['select *', 'first_name', 'last_name', 'email', 'phone', 'address', 'notes', 'birth_date', 'member_number'] as $column) {
            $this->assertStringNotContainsString($column, $sql);
        }
    }

    #[DataProvider('unreadableTables')]
    public function test_a_register_that_cannot_be_read_throws_instead_of_counting_nobody(string $table): void
    {
        $account = UserModel::factory()->create()->id;
        $this->member(['user_id' => $account]);
        $history = $this->associationMemberHistoryProvider();
        Schema::rename($table, 'memberships_gone');
        $failures = 0;

        foreach ([
            fn () => $history->membersOn(MembershipDay::fromString('2026-03-01'), [$account]),
            fn () => $history->movement($this->period('2026-01-01', '2026-11-30'), null),
        ] as $question) {
            try {
                // Its own savepoint: PostgreSQL refuses anything else in a transaction that failed
                DB::transaction($question);
            } catch (QueryException) {
                $failures++;
            }
        }

        $this->assertSame(2, $failures);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function unreadableTables(): array
    {
        return ['the records' => ['memberships_members'], 'their memberships' => ['memberships_memberships']];
    }

    /**
     * @param  array<string, string>  $accounts  record => account
     * @return array<string, mixed> the figures of some periods, and whether each one was a member some days
     */
    private function everythingTold(array $accounts): array
    {
        $history = $this->associationMemberHistoryProvider();
        $told = [];

        foreach (['2025-01-01' => '2026-02-28', '2025-02-01' => '2025-12-31', '2026-01-01' => '2026-11-30', '2026-06-01' => '2026-11-30'] as $first => $last) {
            $movement = $history->movement($this->period($first, $last), null);
            $told[$first] = [$movement->opening, $movement->joined, $movement->left, $movement->closing];
        }

        foreach (['2025-06-01', '2026-02-01', '2026-03-09', '2026-03-10', '2026-05-09', '2026-05-10', '2026-10-01', self::TODAY] as $day) {
            foreach ($accounts as $record => $account) {
                $told[$record.' '.$day] = match ($history->membersOn(MembershipDay::fromString($day), [$account])->statuses[$account]) {
                    AssociationMembershipStatus::Member => true,
                    AssociationMembershipStatus::NotMember => false,
                    AssociationMembershipStatus::Unknown => null,
                };
            }
        }

        return $told;
    }

    /**
     * @param  array{int|null, int|null, int|null, int|null}  $expected  opening, joined, left and closing
     */
    private function assertMovement(array $expected, string $first = '2026-01-01', string $last = '2026-11-30'): void
    {
        $movement = $this->associationMemberHistoryProvider()->movement($this->period($first, $last), null);

        $this->assertSame($expected, [$movement->opening, $movement->joined, $movement->left, $movement->closing], "From {$first} to {$last}.");
        $this->assertNull($movement->brokenRule(null));
    }

    /**
     * @param  array{int, int}  $counts  under 18 and the rest
     */
    private function assertAges(array $counts, int $withoutBirthDate, string $on): void
    {
        $bands = AgeBands::startingAt(0, 18);
        $movement = $this->associationMemberHistoryProvider()->movement($this->period('2025-01-01', $on), $bands);

        $this->assertSame($counts, $movement->closingByAge?->counts);
        $this->assertSame($withoutBirthDate, $movement->closingByAge->withoutBirthDate);
        $this->assertNull($movement->brokenRule($bands));
    }

    /**
     * Links the record to an account to ask about it.
     *
     * @param  array<string, bool|null>  $days  day => whether they were a member, null for unknown
     */
    private function assertDays(MemberModel $member, array $days): void
    {
        if ($member->user_id === null) {
            $member->user_id = UserModel::factory()->create()->id;
            DB::table('memberships_members')->where('id', $member->id)->update(['user_id' => $member->user_id]);
        }

        $this->assertAccount($member->user_id, $days);
    }

    /**
     * @param  array<string, bool|null>  $days  day => whether they were a member, null for unknown
     */
    private function assertAccount(string $account, array $days): void
    {
        foreach ($days as $day => $expected) {
            $answer = $this->associationMemberHistoryProvider()->membersOn(MembershipDay::fromString($day), [$account]);

            $this->assertNull($answer->brokenRule([$account]));
            $this->assertSame(match ($expected) {
                true => AssociationMembershipStatus::Member,
                false => AssociationMembershipStatus::NotMember,
                null => AssociationMembershipStatus::Unknown,
            }, $answer->statuses[$account], "On {$day}.");
        }
    }

    /**
     * @param  non-empty-list<string>  $accounts
     * @return list<string> the SQL of one question of each kind
     */
    private function queries(array $accounts): array
    {
        $history = $this->associationMemberHistoryProvider();
        DB::flushQueryLog();
        DB::enableQueryLog();
        $history->membersOn(MembershipDay::fromString('2026-03-01'), $accounts);
        $history->movement($this->period('2026-01-01', '2026-11-30'), null);
        $queries = array_column(DB::getQueryLog(), 'query');
        DB::disableQueryLog();

        return array_map(strtolower(...), $queries);
    }

    private function period(string $first, string $last): MembershipPeriod
    {
        return new MembershipPeriod(MembershipDay::fromString($first), MembershipDay::fromString($last));
    }

    private function goneByKept(MemberModel $member): ?string
    {
        return MemberModel::everyRecord()->findOrFail($member->id)->left_by?->toDateString();
    }

    private function permanentWhoLeftSomeDay(string $joinedOn, string $writtenOn, ?string $account = null): MemberModel
    {
        $member = $this->member([
            'member_type' => 'honorary',
            'joined_at' => $joinedOn.' 10:00:00',
            'status' => 'inactive',
            'user_id' => $account,
        ]);
        $this->forgetLeavingDay($member, $writtenOn.' 10:00:00');

        return $member;
    }

    /** As it was stored before the day somebody leaves was kept */
    private function forgetLeavingDay(MemberModel $member, string $writtenAt): void
    {
        DB::table('memberships_members')->where('id', $member->id)->update(['left_on' => null, 'updated_at' => $writtenAt]);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function member(array $attributes = []): MemberModel
    {
        return MemberModel::query()->create([
            'first_name' => 'Ana',
            'last_name' => 'Pérez',
            'member_type' => 'regular',
            'status' => 'active',
            'joined_at' => '2020-01-10 10:00:00',
            ...$attributes,
        ]);
    }

    private function membership(MemberModel $member, string $start, string $end, string $status = 'active'): MembershipModel
    {
        return MembershipModel::query()->create([
            'member_id' => $member->id,
            'period_type' => 'rolling',
            'start_date' => $start,
            'end_date' => $end,
            'status' => $status,
        ]);
    }
}
