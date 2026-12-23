<?php

declare(strict_types=1);

namespace Modules\Memberships\Tests\Integration\PersonalData;

use App\Application\Privacy\Services\RetentionPolicyInterface;
use App\Domain\PersonalData\PersonalDataErasureOutcome;
use App\Domain\PersonalData\ValueObjects\PersonalDataSubject;
use App\Domain\Privacy\Enums\RetentionPeriodKey;
use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Modules\Memberships\Console\Commands\AnonymizeFormerMembers;
use Modules\Memberships\Filament\Support\FormerMemberTexts;
use Modules\Memberships\Infrastructure\Persistence\Eloquent\Models\MemberModel;
use Modules\Memberships\Infrastructure\Privacy\FormerMemberRetention;
use Modules\Memberships\Infrastructure\Privacy\MemberPersonalDataSource;
use Modules\Memberships\Tests\Support\CreatesBlockedMembers;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\Modules\ModuleTestCase;
use Tests\Support\Privacy\FakeRetentionPolicy;

require_once __DIR__.'/../../Support/CreatesBlockedMembers.php';

/**
 * The day a former member's record loses its data is one for everybody (memberships#145): what the panel
 * and the person are told is the night the record is emptied, neither before nor after.
 */
final class RetentionDayTest extends ModuleTestCase
{
    use CreatesBlockedMembers;

    protected ?string $moduleName = 'memberships';

    protected bool $autoEnableModule = true;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(CarbonImmutable::parse('2026-12-23T12:00:00+01:00'));
        $this->app->make(Kernel::class)->registerCommand($this->app->make(AnonymizeFormerMembers::class));
    }

    /**
     * Years of the period, day they left (null for a record from before it was kept), membership that has
     * not ended (its end and status) and day told.
     *
     * @return iterable<string, array{int, string|null, array{string, string}|null, string}>
     */
    public static function records(): iterable
    {
        yield 'the membership ends after the period' => [1, '2025-06-30', ['2026-12-31', 'active'], '2027-01-01'];
        yield 'a renewal waiting ends after the period' => [1, '2025-06-30', ['2027-06-30', 'pending'], '2027-07-01'];
        yield 'the membership ends today' => [1, '2010-01-01', ['2026-12-23', 'active'], '2026-12-24'];
        yield 'the period ends after the membership' => [6, '2025-06-30', ['2026-12-31', 'active'], '2031-06-30'];
        yield 'both the same day' => [1, '2026-01-01', ['2026-12-31', 'active'], '2027-01-01'];
        yield 'no membership left' => [1, '2026-01-15', null, '2027-01-15'];
        yield 'a leap day' => [6, '2024-02-29', null, '2030-02-28'];
        yield 'no day kept' => [6, null, null, '2030-01-01'];
    }

    /**
     * @param  array{string, string}|null  $membership
     */
    #[DataProvider('records')]
    public function test_the_panel_and_the_copy_say_the_night_it_is_emptied(int $years, ?string $leftOn, ?array $membership, string $day): void
    {
        [$user, $member] = $this->formerMember($years, $leftOn, $membership);

        $this->assertSame('Perderá sus datos personales el '.CarbonImmutable::parse($day)->format('d/m/Y').'.', $this->told($member));
        $export = $this->source()->exportFor($this->subjectOf($user));
        $this->assertSame($day, $export->data['members'][0]['kept_until']);
        $this->assertStringContainsString(CarbonImmutable::parse($day)->format('d/m/Y'), $export->records[0]->fields['Ficha bloqueada']);

        $this->assertEmptiedOn($day, $member);
    }

    /**
     * @param  array{string, string}|null  $membership
     */
    #[DataProvider('records')]
    public function test_whoever_deletes_their_account_is_told_that_night_too(int $years, ?string $leftOn, ?array $membership, string $day): void
    {
        [$user, $member] = $this->formerMember($years, $leftOn, $membership);

        $erasure = DB::transaction(fn () => $this->source()->eraseFor($this->subjectOf($user)));

        $this->assertSame(PersonalDataErasureOutcome::RetainedByLaw, $erasure->outcome);
        $this->assertSame($day, $erasure->retainedUntil?->toDateString());
        $this->assertEmptiedOn($day, $member);
    }

    /** It counts from the end of the last membership, until taking the account off keeps today as the day they left */
    public function test_a_record_with_no_day_and_a_membership_to_end_is_told_the_night_too(): void
    {
        [$user, $member] = $this->formerMember(1, null, ['2027-12-31', 'active']);

        $this->assertSame('Perderá sus datos personales el 31/12/2028.', $this->told($member));
        $this->assertSame('2028-12-31', $this->source()->exportFor($this->subjectOf($user))->data['members'][0]['kept_until']);

        $erasure = DB::transaction(fn () => $this->source()->eraseFor($this->subjectOf($user)));
        $this->assertSame('2028-01-01', $erasure->retainedUntil?->toDateString());
        $this->assertSame('Perderá sus datos personales el 01/01/2028.', $this->told($member));
        $this->assertEmptiedOn('2028-01-01', $member);

        [, $untouched] = $this->formerMember(1, null, null);
        $this->travelTo(CarbonImmutable::parse('2026-12-23T12:00:00+01:00'));
        $this->periodOf($untouched, '2026-01-01', '2027-12-31');
        $this->forgetLeavingDay($untouched, '2024-01-01 10:00:00');
        $this->assertEmptiedOn('2028-12-31', $untouched);
    }

    /** On the day itself it is over: emptied at once, never a day that has already come */
    public function test_an_account_deleted_that_same_day_takes_the_data_with_it(): void
    {
        [$user, $member] = $this->formerMember(1, '2025-06-30', ['2026-12-31', 'active']);
        $this->travelTo(CarbonImmutable::parse('2027-01-01T00:30:00+01:00'));

        $this->assertStringContainsString('próxima revisión nocturna', (string) $this->told($member));
        $erasure = DB::transaction(fn () => $this->source()->eraseFor($this->subjectOf($user)));

        $this->assertSame(PersonalDataErasureOutcome::Anonymized, $erasure->outcome);
        $this->assertNotNull($this->stored($member)->anonymized_at);
    }

    public function test_with_the_period_off_there_is_no_day_whatever_membership_it_has(): void
    {
        [$user, $member] = $this->formerMember(1, '2025-06-30', ['2026-12-31', 'active']);
        $this->app->instance(RetentionPolicyInterface::class, FakeRetentionPolicy::defaults()->disabled(RetentionPeriodKey::FormerMembers));

        $this->assertSame('Se conserva sin fecha de fin.', $this->told($member));
        $this->assertTrue($this->source()->exportFor($this->subjectOf($user))->data['members'][0]['kept_without_end']);
        $this->assertTrue(DB::transaction(fn () => $this->source()->eraseFor($this->subjectOf($user)))->isRetainedIndefinitely());
    }

    /** Nobody knows when they will leave: the day it would be if they did today, as the reason says */
    public function test_a_current_member_is_told_the_day_it_would_be_if_they_left_today(): void
    {
        $this->app->instance(RetentionPolicyInterface::class, FakeRetentionPolicy::defaults()->with(RetentionPeriodKey::FormerMembers, 1));
        $user = UserModel::factory()->create();
        $member = $this->memberWith(['user_id' => $user->id]);
        $this->periodOf($member, '2026-01-01', '2026-12-31');
        $this->periodOf($member, '2027-01-01', '2027-12-31', 'pending');

        $this->assertNull($this->told($member));
        $this->assertSame('2028-01-01', DB::transaction(fn () => $this->source()->eraseFor($this->subjectOf($user)))->retainedUntil?->toDateString());

        // And so it is when they do leave today
        $this->stored($member)->update(['status' => 'inactive']);
        $this->assertSame('Perderá sus datos personales el 01/01/2028.', $this->told($member));
        $this->assertEmptiedOn('2028-01-01', $member);
    }

    /** Whatever day it would be, a member's record is never emptied: not by the nightly run nor with the account */
    public function test_no_day_empties_the_record_of_a_current_member(): void
    {
        [$user, $member] = $this->formerMember(1, '2010-01-01', null);
        $this->stored($member)->update(['status' => 'active']);
        $this->travelTo(CarbonImmutable::parse('2050-01-01T12:00:00+01:00'));

        $this->assertFalse($this->app->make(FormerMemberRetention::class)->isOverForRecord($this->stored($member)));
        $this->assertSame(Command::SUCCESS, $this->app->make(Kernel::class)->call('memberships:anonymize-former-members'));
        $this->assertSame(PersonalDataErasureOutcome::RetainedByLaw, DB::transaction(fn () => $this->source()->eraseFor($this->subjectOf($user)))->outcome);
        $this->assertNull($this->stored($member)->anonymized_at);
    }

    private function assertEmptiedOn(string $day, MemberModel $member): void
    {
        foreach ([[CarbonImmutable::parse($day)->subDay()->toDateString(), false], [$day, true]] as [$night, $emptied]) {
            $this->travelTo(CarbonImmutable::parse($night.'T12:00:00', 'Europe/Madrid'));
            $this->assertSame(Command::SUCCESS, $this->app->make(Kernel::class)->call('memberships:anonymize-former-members'));
            $this->assertSame($emptied, $this->stored($member)->anonymized_at !== null, "The night of {$night}");
        }
    }

    /**
     * @param  array{string, string}|null  $membership
     * @return array{UserModel, MemberModel}
     */
    private function formerMember(int $years, ?string $leftOn, ?array $membership): array
    {
        $this->app->instance(RetentionPolicyInterface::class, FakeRetentionPolicy::defaults()->with(RetentionPeriodKey::FormerMembers, $years));
        $user = UserModel::factory()->create();
        $member = $this->memberWith(['status' => 'inactive', 'left_on' => $leftOn, 'user_id' => $user->id]);

        if ($membership !== null) {
            $this->periodOf($member, '2026-01-01', ...$membership);
        }

        if ($leftOn === null) {
            $this->forgetLeavingDay($member, '2024-01-01 10:00:00');
        }

        return [$user, $member];
    }

    private function told(MemberModel $member): ?string
    {
        return $this->app->make(FormerMemberTexts::class)->whenEmptied($this->stored($member));
    }

    private function source(): MemberPersonalDataSource
    {
        return $this->app->make(MemberPersonalDataSource::class);
    }

    private function subjectOf(UserModel $user): PersonalDataSubject
    {
        return PersonalDataSubject::forAccount((string) $user->id);
    }
}
