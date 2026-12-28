<?php

declare(strict_types=1);

namespace Modules\Memberships\Tests\Integration\PersonalData;

use App\Application\PersonalData\Contracts\PersonalDataSourceInterface;
use App\Application\PersonalData\DTOs\PersonalDataErasureDTO;
use App\Application\PersonalData\DTOs\PersonalDataExportDTO;
use App\Application\Privacy\Services\RetentionPolicyInterface;
use App\Domain\PersonalData\PersonalDataErasureOutcome;
use App\Domain\PersonalData\ValueObjects\PersonalDataSubject;
use App\Domain\Privacy\Enums\RetentionPeriodKey;
use App\Domain\Privacy\Exceptions\RetentionPolicyUnavailableException;
use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use Carbon\CarbonImmutable;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Modules\Memberships\Infrastructure\Persistence\Eloquent\Models\MemberModel;
use Modules\Memberships\Infrastructure\Persistence\Eloquent\Models\MembershipFeeModel;
use Modules\Memberships\Infrastructure\Persistence\Eloquent\Models\MembershipModel;
use Modules\Memberships\Infrastructure\Privacy\MemberPersonalDataSource;
use Modules\Memberships\Infrastructure\Services\CalendarDate;
use Modules\Memberships\Tests\Support\CreatesBlockedMembers;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\PersonalData\PersonalDataPerson;
use Tests\Support\PersonalData\PersonalDataSourceTestCase;
use Tests\Support\Privacy\FakeRetentionPolicy;

require_once __DIR__.'/../../Support/CreatesBlockedMembers.php';

final class MemberPersonalDataSourceTest extends PersonalDataSourceTestCase
{
    use CreatesBlockedMembers;

    private const string SHARED_ADDRESS = 'Memberships: the address of a personal data request may be of several people, and no member record was handed over nor changed';

    protected ?string $moduleName = 'memberships';

    protected function personalDataSource(): PersonalDataSourceInterface
    {
        return $this->app->make(MemberPersonalDataSource::class);
    }

    protected function seedPersonalData(PersonalDataSubject $subject, PersonalDataPerson $person): void
    {
        $member = $this->memberWith([
            'first_name' => $person->firstName,
            'last_name' => $person->lastName,
            'email' => $person->email,
            'phone' => $person->phone,
            'notes' => 'Llamar a '.$person->firstName,
            'user_id' => $subject->userId(),
        ]);
        $period = $this->periodOf($member, $this->today()->startOfYear()->toDateString(), $this->today()->addMonth()->toDateString());
        $period->update(['notes' => 'De '.$person->lastName]);
        $period->fees()->update(['transaction_reference' => 'Cuota '.$person->lastName, 'notes' => $person->phone]);
    }

    protected function personalDataTables(): array
    {
        return ['memberships_members', 'memberships_memberships', 'memberships_fees'];
    }

    protected function storesDataOfEmailsWithoutAccount(): bool
    {
        return true;
    }

    protected function retainedPersonalDataColumns(): array
    {
        return [
            'memberships_members' => ['first_name', 'last_name', 'email', 'phone', 'notes'],
            'memberships_memberships' => ['notes'],
            'memberships_fees' => ['transaction_reference', 'notes'],
        ];
    }

    /**
     * Closing the web account never ends the membership, paid up or not: the association decides that.
     *
     * @param  array<string, mixed>  $attributes
     * @param  array{string, string, string}|null  $period
     */
    #[DataProvider('membersOnTheRegister')]
    public function test_closing_the_account_never_ends_the_membership(array $attributes, ?array $period): void
    {
        [$user, $member] = $this->accountAndRecord($attributes);

        if ($period !== null) {
            $this->periodOf($member, $this->today()->modify($period[0])->toDateString(), $this->today()->modify($period[1])->toDateString(), $period[2]);
        }

        $before = $this->contentOf($member);
        $erasure = $this->erase($this->subjectOf($user));

        $this->assertNull($this->stored($member)->user_id);
        // The address is not the account's, so nobody else gets the record for having it
        $this->assertEquals([...$before, 'user_id' => null, 'email_is_shared' => true], $this->contentOf($member));
        $this->assertFalse($this->stored($member)->isBlocked());
        $this->assertSame(PersonalDataErasureOutcome::RetainedByLaw, $erasure->outcome);
        // As if they left today, so nobody can say that it will be that one
        $this->assertSame([$this->keptUntil($this->today()), true], [$erasure->retainedUntil?->toDateString(), $erasure->atLeast]);
        $this->assertStringContainsString('sigues figurando como socio', (string) $erasure->retentionReason);
        $this->assertStringEndsWith('Para darte de baja como socio tienes que pedirlo a la asociación.', (string) $erasure->retentionReason);
    }

    /** The other one gives the day, and that of who is still a member may stay longer */
    public function test_with_a_record_still_on_the_register_any_day_is_the_earliest_one(): void
    {
        [$user] = $this->accountAndRecord();
        $left = $this->memberWith(['user_id' => $user->id, 'status' => 'inactive', 'left_on' => $this->today()->subYears(2)->toDateString()]);
        $end = $this->today()->addYears(20);
        $this->periodOf($left, $this->today()->subYear()->toDateString(), $end->toDateString());

        $erasure = $this->erase($this->subjectOf($user));

        $this->assertSame([$end->addDay()->toDateString(), true], [$erasure->retainedUntil?->toDateString(), $erasure->atLeast]);
        $this->assertStringContainsString('sigues figurando como socio', (string) $erasure->retentionReason);
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @param  array{string, string, string}|null  $period
     */
    #[DataProvider('membersOnTheRegister')]
    public function test_asking_with_the_address_alone_leaves_the_record_as_it_was(array $attributes, ?array $period): void
    {
        $account = UserModel::factory()->create(['email' => 'lucia@example.test', 'email_verified_at' => now()]);
        $member = $this->memberWith([...$attributes, 'user_id' => $account->id]);

        if ($period !== null) {
            $this->periodOf($member, $this->today()->modify($period[0])->toDateString(), $this->today()->modify($period[1])->toDateString(), $period[2]);
        }

        $before = $this->contentOf($member);
        $erasure = $this->erase(PersonalDataSubject::forEmail('lucia@example.test'));

        $this->assertSame($before, $this->contentOf($member), 'Its account is not the one going');
        $this->assertStringContainsString('sigues figurando como socio', (string) $erasure->retentionReason);
    }

    /** @return iterable<string, array{array<string, mixed>, array{string, string, string}|null}> */
    public static function membersOnTheRegister(): iterable
    {
        yield 'paid up' => [[], ['-1 month', '+1 month', 'active']];
        yield 'a renewal waiting' => [[], ['+1 day', '+1 year', 'pending']];
        yield 'the membership expired' => [[], ['-3 years', '-2 years', 'expired']];
        yield 'no membership at all' => [[], null];
        yield 'suspended' => [['status' => 'suspended'], ['-3 years', '-2 years', 'expired']];
        yield 'a permanent type' => [['member_type' => 'honorary'], null];
    }

    public function test_the_record_of_who_had_left_stays_blocked_from_that_day(): void
    {
        [$user, $member] = $this->accountAndRecord(['status' => 'inactive', 'left_on' => $this->today()->subYear()->toDateString()]);

        $erasure = $this->erase($this->subjectOf($user));

        $record = $this->stored($member);
        $this->assertTrue($record->isBlocked());
        $this->assertSame($this->today()->subYear()->toDateString(), $record->left_on?->toDateString());
        $this->assertSame('Lucía', $record->first_name);
        $this->assertNull($record->user_id);
        $this->assertStringContainsString('sigue bloqueada', (string) $erasure->retentionReason);
    }

    public function test_the_period_counts_from_the_day_they_left(): void
    {
        $leftOn = $this->today()->subYears(2);
        [$user] = $this->accountAndRecord(['status' => 'expelled', 'left_on' => $leftOn->toDateString()]);

        $erasure = $this->erase($this->subjectOf($user));
        $this->assertSame([$this->keptUntil($leftOn), false], [$erasure->retainedUntil?->toDateString(), $erasure->atLeast]);
    }

    public function test_a_record_past_its_period_is_anonymized_at_once(): void
    {
        [$user, $member] = $this->accountAndRecord(['status' => 'inactive', 'left_on' => $this->today()->subYears(7)->toDateString()]);
        $this->periodOf($member, '2018-01-01', '2018-12-31', 'expired');

        $this->assertSame(PersonalDataErasureOutcome::Anonymized, $this->erase($this->subjectOf($user))->outcome);
        $this->assertNotNull($this->stored($member)->anonymized_at);
        $this->assertSame(PersonalDataErasureOutcome::Erased, $this->erase($this->subjectOf($user))->outcome, 'Nothing names them any more');
    }

    public function test_nothing_is_erased_when_the_period_cannot_be_read(): void
    {
        [$user, $member] = $this->accountAndRecord();
        $this->app->instance(RetentionPolicyInterface::class, FakeRetentionPolicy::failing());

        try {
            $this->erase($this->subjectOf($user));
            $this->fail('An unreadable period must stop the erasure.');
        } catch (RetentionPolicyUnavailableException) {
            $this->assertSame($user->id, $this->stored($member)->user_id);
            $this->assertFalse($this->stored($member)->isBlocked());
        }
    }

    /** memberships#145: no day is made up for a period the association switched off */
    public function test_a_former_member_is_kept_without_a_date_while_the_period_is_off(): void
    {
        [$user, $member] = $this->accountAndRecord(['status' => 'inactive', 'left_on' => '1990-01-01']);
        $this->switchPeriodOff();

        $erasure = $this->erase($this->subjectOf($user));

        $this->assertTrue($erasure->isRetainedIndefinitely());
        $this->assertStringContainsString('sin fecha de fin', (string) $erasure->retentionReason);
        $this->assertStringContainsString('sigue bloqueada', (string) $erasure->retentionReason);
        $record = $this->stored($member);
        $this->assertSame(['Lucía', null, null], [$record->first_name, $record->user_id, $record->anonymized_at]);
        $this->assertSame('1990-01-01', $record->left_on?->toDateString());
    }

    public function test_a_current_member_is_kept_without_a_date_while_the_period_is_off(): void
    {
        [$user, $member] = $this->accountAndRecord();
        $this->switchPeriodOff();

        $erasure = $this->erase($this->subjectOf($user));

        $this->assertTrue($erasure->isRetainedIndefinitely());
        $this->assertStringContainsString('sigues figurando como socio', (string) $erasure->retentionReason);
        $this->assertStringContainsString('sin fecha de fin', (string) $erasure->retentionReason);
        $this->assertStringNotContainsString('La fecha es', (string) $erasure->retentionReason);
        $this->assertFalse($this->stored($member)->isBlocked());
        $this->assertNull($this->stored($member)->user_id);
    }

    public function test_the_export_says_there_is_no_date_while_the_period_is_off_and_not_when_it_cannot_be_read(): void
    {
        [$user] = $this->accountAndRecord(['status' => 'inactive']);
        $export = fn (): array => [($told = $this->personalDataSource()->exportFor($this->subjectOf($user)))->data['members'][0]['kept_until'], $told->data['members'][0]['kept_without_end'], $told->records[0]->fields['Ficha bloqueada']];

        [$until, $endless, $note] = $export();
        $this->assertSame([$this->keptUntil($this->today()), false], [$until, $endless]);
        $this->assertStringNotContainsString('sin fecha de fin', $note);

        $this->switchPeriodOff();
        [$until, $endless, $note] = $export();
        $this->assertSame([null, true], [$until, $endless]);
        $this->assertStringContainsString('sin fecha de fin', $note);

        $this->app->instance(RetentionPolicyInterface::class, FakeRetentionPolicy::failing());
        [$until, $endless, $note] = $export();
        $this->assertSame([null, null], [$until, $endless], 'Not known, which is not the same');
        $this->assertStringNotContainsString('sin fecha de fin', $note);
    }

    public function test_somebody_with_no_record_needs_no_period(): void
    {
        $this->app->instance(RetentionPolicyInterface::class, FakeRetentionPolicy::failing());

        $this->assertSame(PersonalDataErasureOutcome::Erased, $this->erase($this->subjectOf(UserModel::factory()->create()))->outcome);
    }

    public function test_the_site_chooses_the_period(): void
    {
        $this->app->instance(RetentionPolicyInterface::class, FakeRetentionPolicy::defaults()->with(RetentionPeriodKey::FormerMembers, 10));
        $leftOn = $this->today()->subYears(7);
        [$user] = $this->accountAndRecord(['status' => 'inactive', 'left_on' => $leftOn->toDateString()]);

        $this->assertSame($this->keptUntil($leftOn, 10), $this->erase($this->subjectOf($user))->retainedUntil?->toDateString());
    }

    /** Erasing writes the record, which must not begin its period again */
    public function test_one_who_left_before_the_day_was_kept_keeps_counting_from_then(): void
    {
        $leftOn = $this->today()->subYears(2);
        [$user, $member] = $this->accountAndRecord(['status' => 'inactive']);
        $this->forgetLeavingDay($member, $leftOn->format('Y-m-d 10:00:00'));

        $first = $this->erase($this->subjectOf($user));

        $this->assertSame($this->keptUntil($leftOn), $first->retainedUntil?->toDateString());
        $this->assertSame($leftOn->toDateString(), $this->stored($member)->left_on?->toDateString());
        $this->assertNull($this->stored($member)->user_id);
    }

    public function test_one_who_left_before_the_day_was_kept_is_anonymized_when_its_period_is_over(): void
    {
        [$user, $member] = $this->accountAndRecord(['status' => 'inactive']);
        $this->forgetLeavingDay($member, $this->today()->subYears(7)->format('Y-m-d 10:00:00'));

        $this->assertSame(PersonalDataErasureOutcome::Anonymized, $this->erase($this->subjectOf($user))->outcome);
        $this->assertSame($this->today()->subYears(7)->toDateString(), $this->stored($member)->left_on?->toDateString());
    }

    public function test_a_blocked_record_with_a_membership_that_has_not_ended_is_kept_until_it_does(): void
    {
        [$user, $member] = $this->accountAndRecord(['status' => 'inactive', 'left_on' => '2010-01-01']);
        $this->periodOf($member, $this->today()->startOfYear()->toDateString(), $this->today()->toDateString());

        $kept = $this->today()->addDay()->toDateString();
        $this->assertSame($kept, $this->personalDataSource()->exportFor($this->subjectOf($user))->data['members'][0]['kept_until']);
        $this->assertSame($kept, $this->erase($this->subjectOf($user))->retainedUntil?->toDateString());
        $this->assertNull($this->stored($member)->anonymized_at);
    }

    /**
     * Written by hand, not worked out: between midnight in Madrid and midnight in UTC the days differ.
     */
    #[DataProvider('nightsWhenTheDaysDiffer')]
    public function test_the_days_told_are_those_of_the_site_past_midnight(string $now, string $sixYears, string $tomorrow, string $inAMonth): void
    {
        $this->travelTo(CarbonImmutable::parse($now));
        [$leaving] = $this->accountAndRecord(['status' => 'inactive']);
        $endingToday = UserModel::factory()->create();
        $member = $this->memberWith(['status' => 'inactive', 'left_on' => '2010-01-01', 'email' => 'otra@example.test', 'user_id' => $endingToday->id]);
        $this->periodOf($member, '2026-01-01', CarbonImmutable::parse($tomorrow)->subDay()->toDateString());
        $endedYesterday = UserModel::factory()->create();
        $member = $this->memberWith(['status' => 'inactive', 'left_on' => '2010-01-01', 'email' => 'ayer@example.test', 'user_id' => $endedYesterday->id]);
        $this->periodOf($member, '2026-01-01', CarbonImmutable::parse($tomorrow)->subDays(2)->toDateString());
        $this->memberWith(['email' => 'familia@example.test']);
        $this->memberWith(['email' => 'familia@example.test']);

        foreach ([[$leaving, $sixYears], [$endingToday, $tomorrow]] as [$user, $day]) {
            $this->assertSame($day, $this->personalDataSource()->exportFor($this->subjectOf($user))->data['members'][0]['kept_until']);
            $this->assertSame($day, $this->erase($this->subjectOf($user))->retainedUntil?->toDateString());
        }

        // Only the export tells: erasing empties the record at once, whether its period ended in 2016 or ends today
        $this->assertSame('2016-01-01', $this->personalDataSource()->exportFor($this->subjectOf($endedYesterday))->data['members'][0]['kept_until'], 'A membership that ended yesterday puts nothing off');
        $this->assertSame($inAMonth, $this->erase(PersonalDataSubject::forEmail('familia@example.test'))->retainedUntil?->toDateString());
    }

    /**
     * @return array<string, array{string, string, string, string}> instant, and in Madrid: six years later, the next day and a month later
     */
    public static function nightsWhenTheDaysDiffer(): array
    {
        return [
            'winter, 00:30' => ['2026-12-24T23:30:00Z', '2032-12-25', '2026-12-26', '2027-01-25'],
            'summer, 00:30' => ['2027-07-14T22:30:00Z', '2033-07-15', '2027-07-16', '2027-08-15'],
            'summer, 01:30' => ['2027-07-14T23:30:00Z', '2033-07-15', '2027-07-16', '2027-08-15'],
            'new year, 00:30' => ['2026-12-31T23:30:00Z', '2033-01-01', '2027-01-02', '2027-02-01'],
        ];
    }

    /**
     * Written by hand, like the nights above: the years count from the day they left, never from today.
     *
     * @param  array<string, mixed>  $attributes
     */
    #[DataProvider('recordsOnTheLeapDay')]
    public function test_the_period_never_goes_past_the_end_of_february_on_the_leap_day(array $attributes, string $until): void
    {
        $this->travelTo(CarbonImmutable::parse('2028-02-29T12:00:00Z'));
        [$user] = $this->accountAndRecord($attributes);

        $this->assertSame($until, $this->personalDataSource()->exportFor($this->subjectOf($user))->data['members'][0]['kept_until']);
        $this->assertSame($until, $this->erase($this->subjectOf($user))->retainedUntil?->toDateString());
    }

    /** @return array<string, array{array<string, mixed>, string}> the record, and the day six years after they left */
    public static function recordsOnTheLeapDay(): array
    {
        return [
            'leaving today' => [['status' => 'inactive'], '2034-02-28'],
            'left on the leap day before' => [['status' => 'inactive', 'left_on' => '2024-02-29'], '2030-02-28'],
            'left on the last day of February' => [['status' => 'inactive', 'left_on' => '2026-02-28'], '2032-02-28'],
            'left on the first day of March' => [['status' => 'inactive', 'left_on' => '2026-03-01'], '2032-03-01'],
        ];
    }

    public function test_a_record_with_the_same_address_linked_to_another_account_is_left_alone(): void
    {
        $parent = UserModel::factory()->create(['email' => 'familia@example.test', 'email_verified_at' => now()]);
        $child = UserModel::factory()->create();
        $this->memberWith(['email' => 'Familia@example.test ', 'user_id' => $child->id]);

        $this->assertTrue($this->personalDataSource()->exportFor($this->subjectOf($parent))->isEmpty());
        $this->assertSame(PersonalDataErasureOutcome::Erased, $this->erase($this->subjectOf($parent))->outcome);
        $this->assertFalse($this->personalDataSource()->exportFor($this->subjectOf($child))->isEmpty());
    }

    /** Families share an address: an account with its own record never takes the others */
    public function test_an_account_with_a_record_never_takes_others_with_its_address(): void
    {
        [$user, $own] = $this->accountAndRecord(['first_name' => 'Marta', 'email' => 'cuenta@example.test']);
        $child = $this->memberWith(['email' => 'cuenta@example.test']);
        $before = $this->contentOf($child);

        $export = $this->personalDataSource()->exportFor($this->subjectOf($user));
        $this->assertCount(1, $export->data['members']);
        $this->assertStringNotContainsString('Lucía', (string) json_encode([$export->data, $export->records], JSON_UNESCAPED_UNICODE));

        $this->erase($this->subjectOf($user));

        $this->assertNull($this->stored($own)->user_id);
        $this->assertSame($before, $this->contentOf($child));
    }

    public function test_several_records_with_the_address_are_neither_handed_over_nor_touched(): void
    {
        $user = UserModel::factory()->create(['email' => 'familia@example.test', 'email_verified_at' => now()]);
        $records = [$this->memberWith(['email' => 'familia@example.test']), $this->memberWith(['first_name' => 'Marta', 'email' => 'FAMILIA@example.test', 'status' => 'inactive', 'left_on' => '2010-01-01'])];
        $before = array_map(fn (MemberModel $member): array => $this->stored($member)->getAttributes(), $records);

        foreach ([$this->subjectOf($user), PersonalDataSubject::forEmail('familia@example.test')] as $subject) {
            $export = $this->personalDataSource()->exportFor($subject);
            $this->assertSame(['notice'], array_keys($export->data));
            $this->assertStringContainsString('No podemos confirmar', $export->records[0]->fields['Aviso']);
            $said = (string) json_encode([$export->data, $export->records], JSON_UNESCAPED_UNICODE);

            foreach (['Lucía', 'Marta', 'Prado', $records[0]->member_number, '2010'] as $detail) {
                $this->assertStringNotContainsString($detail, $said);
            }

            $erasure = $this->erase($subject);
            $this->assertSame(PersonalDataErasureOutcome::RetainedByLaw, $erasure->outcome);
            $this->assertSame($this->today()->addMonthNoOverflow()->toDateString(), $erasure->retainedUntil?->toDateString());
            $this->assertStringContainsString('no se cambia nada', (string) $erasure->retentionReason);
            $this->assertSame($before, array_map(fn (MemberModel $member): array => $this->stored($member)->getAttributes(), $records));
        }
    }

    /**
     * Whoever answers the request is told what was found and where to sort it out, and the person never is
     *
     * @param  list<array<string, mixed>>  $records
     * @param  non-empty-string  $start
     */
    #[DataProvider('recordsOfNobodyKnowsWhom')]
    public function test_whoever_answers_is_told_what_to_do_with_records_nobody_knows_whose_are(array $records, bool $isOfAnAccount, string $start): void
    {
        $person = PersonalDataPerson::make();
        $account = $isOfAnAccount ? UserModel::factory()->create()->id : null;

        foreach ($records as $record) {
            $this->memberWith(['first_name' => $person->firstName, 'last_name' => $person->lastName, 'email' => $person->email, 'user_id' => $account, ...$record]);
        }

        $subject = PersonalDataSubject::forEmail($person->email);
        $erasure = $this->assertPersonalDataReviewIsTrue($subject, $person);
        $export = $this->personalDataSource()->exportFor($subject);

        $this->assertFalse($erasure->restErased);
        $this->assertTrue($export->needsReview);
        $this->assertSame(['notice'], array_keys($export->data));
        $this->assertPersonalDataNoteStaysApart($export);
        $this->assertSame($erasure->forStaff, $export->forStaff);
        $this->assertStringStartsWith($start, (string) $erasure->forStaff);
        $this->assertStringNotContainsString('Nadie', (string) $erasure->forStaff);
    }

    /** @return iterable<string, array{list<array<string, mixed>>, bool, non-empty-string}> */
    public static function recordsOfNobodyKnowsWhom(): iterable
    {
        yield 'one marked' => [[['email_is_shared' => true]], false, 'Hay una ficha de socio con este email, con la casilla'];
        yield 'one of an account that never proved the address' => [[[]], true, 'Hay una ficha de socio con este email, pero es de una cuenta'];
        yield 'both at once: the account is the way out' => [[['email_is_shared' => true]], true, 'Hay una ficha de socio con este email, pero es de una cuenta'];
        yield 'several, one of who left' => [[[], ['first_name' => 'Nadie', 'status' => 'inactive', 'left_on' => '2010-01-01']], false, 'Hay 2 fichas de socio con este email.'];
    }

    #[DataProvider('languages')]
    public function test_the_notes_fit_and_name_everything_as_the_panel_does(string $locale): void
    {
        $this->app->setLocale($locale);
        $panel = [
            'marked' => ['memberships::memberships.fields.email_is_shared', 'memberships::memberships.empty_record.label', 'filament.data_requests.title'],
            'of_account' => ['filament.users.actions.personalData'],
            'several' => ['memberships::memberships.empty_record.label', 'filament.users.actions.personalData'],
        ];

        foreach ($panel as $case => $labels) {
            $note = __("memberships::memberships.personal_data.shared.staff.{$case}", ['count' => 9999]);
            $this->assertLessThanOrEqual(PersonalDataErasureDTO::MAX_REASON_LENGTH, mb_strlen($note), $case);

            foreach ([...$labels, 'memberships::memberships.navigation.members', 'memberships::memberships.filters.blocked', 'memberships::memberships.filters.blocked_with'] as $label) {
                $this->assertStringContainsString(__($label), $note);
            }
        }
    }

    /** @return iterable<string, array{string}> */
    public static function languages(): iterable
    {
        yield 'Spanish' => ['es'];
        yield 'English' => ['en'];
    }

    /** The one with no account may be of anybody in the family, and not of who asks */
    public function test_a_record_sharing_the_address_with_one_of_another_account_is_nobodys_to_take(): void
    {
        $user = UserModel::factory()->create(['email' => 'familia@example.test', 'email_verified_at' => now()]);
        $records = [
            $this->memberWith(['email' => 'familia@example.test', 'user_id' => UserModel::factory()->create()->id]),
            $this->memberWith(['first_name' => 'Marta', 'email' => 'Familia@example.test ']),
        ];
        $before = array_map(fn (MemberModel $member): array => $this->stored($member)->getAttributes(), $records);

        foreach ([$this->subjectOf($user), PersonalDataSubject::forEmail('familia@example.test')] as $subject) {
            $this->assertSame(['notice'], array_keys($this->personalDataSource()->exportFor($subject)->data));
            $this->assertStringContainsString('no se cambia nada', (string) $this->erase($subject)->retentionReason);
            $this->assertSame($before, array_map(fn (MemberModel $member): array => $this->stored($member)->getAttributes(), $records));
        }
    }

    public function test_records_with_the_address_all_of_other_accounts_are_nothing_of_who_asks(): void
    {
        $user = UserModel::factory()->create(['email' => 'familia@example.test', 'email_verified_at' => now()]);
        $this->memberWith(['email' => 'familia@example.test', 'user_id' => UserModel::factory()->create()->id]);
        $this->memberWith(['email' => 'familia@example.test', 'user_id' => UserModel::factory()->create()->id]);

        $this->assertTrue($this->personalDataSource()->exportFor($this->subjectOf($user))->isEmpty());
        $this->assertSame(PersonalDataErasureOutcome::Erased, $this->erase($this->subjectOf($user))->outcome);
    }

    /** Once the account has lost its record, asking again looks by the address and may find somebody else's */
    public function test_asking_again_writes_nothing_on_a_record_with_no_account_to_lose(): void
    {
        $leftOn = $this->today()->subYears(2);
        [$user] = $this->accountAndRecord(['email' => 'otra@example.test']);
        $other = $this->memberWith(['email' => 'cuenta@example.test', 'status' => 'inactive']);
        $this->forgetLeavingDay($other, $leftOn->format('Y-m-d 10:00:00'));
        $before = $this->stored($other)->getAttributes();

        $this->erase($this->subjectOf($user));
        $again = $this->erase($this->subjectOf($user));

        $this->assertSame($before, $this->stored($other)->getAttributes());
        $this->assertSame($this->keptUntil($leftOn), $again->retainedUntil?->toDateString());
    }

    /** Only once it is done: the erasure also runs for a preview that is rolled back */
    public function test_several_records_with_the_address_leave_a_warning_with_the_account_and_how_many(): void
    {
        $user = UserModel::factory()->create(['email' => 'familia@example.test', 'email_verified_at' => now()]);
        $this->memberWith(['email' => 'familia@example.test']);
        $this->memberWith(['email' => 'familia@example.test']);
        $warnings = collect();
        Log::listen(static function (MessageLogged $logged) use ($warnings): void {
            $warnings->push([$logged->level, $logged->message, $logged->context]);
        });

        DB::beginTransaction();
        $this->personalDataSource()->eraseFor($this->subjectOf($user));
        DB::rollBack();
        $this->assertCount(0, $warnings);

        $this->erase($this->subjectOf($user));
        $this->personalDataSource()->exportFor(PersonalDataSubject::forEmail('familia@example.test'));

        $this->assertSame([
            ['warning', self::SHARED_ADDRESS, ['asked' => 'erasure', 'user_id' => $user->id, 'records' => 2]],
            ['warning', self::SHARED_ADDRESS, ['asked' => 'copy', 'user_id' => null, 'records' => 2]],
        ], $warnings->all());
    }

    public function test_an_unverified_address_finds_nothing(): void
    {
        $user = UserModel::factory()->create(['email' => 'lucia@example.test']);
        $this->memberWith();

        $this->assertTrue($this->personalDataSource()->exportFor(PersonalDataSubject::forAccount((string) $user->id))->isEmpty());
    }

    public function test_the_export_says_what_people_read_and_hides_the_marks_of_the_module(): void
    {
        [$user, $member] = $this->accountAndRecord(['status' => 'inactive', 'left_on' => $this->today()->toDateString()]);
        $this->periodOf($member, fee: ['paid_at' => '2026-02-01 10:00:00', 'payment_method' => 'cash']);

        $export = $this->personalDataSource()->exportFor($this->subjectOf($user));
        $fields = $export->records[0]->fields;

        $this->assertSame('Ficha de socio '.$member->member_number, $export->records[0]->title);
        $this->assertSame('Inactivo', $fields['Estado']);
        $this->assertSame('Prefiere el teléfono', $fields['Notas']);
        $this->assertStringContainsString(CarbonImmutable::parse($this->keptUntil($this->today()))->format('d/m/Y'), $fields['Ficha bloqueada']);
        $this->assertSame('Lucía paga en mano', $export->records[1]->fields['Notas']);
        $this->assertSame('30,00 EUR', $export->records[2]->fields['Importe']);
        $this->assertSame('Efectivo', $export->records[2]->fields['Método de pago']);
        $data = $export->data['members'][0];
        $this->assertTrue($data['blocked']);
        $this->assertStringContainsString('ya no eres socio', $data['blocked_reason']);
        $this->assertSame($this->keptUntil($this->today()), $data['kept_until']);
        $json = (string) json_encode($export->data);
        $this->assertStringNotContainsString('NOTIFIED', $json);
        $this->assertStringNotContainsString($member->id, $json);
        $this->assertStringNotContainsString((string) $user->id, $json);
    }

    /** memberships#154: a day nobody kept is never handed over as the one they left */
    public function test_the_export_says_when_the_day_they_left_is_estimated(): void
    {
        [$user, $member] = $this->accountAndRecord(['status' => 'inactive', 'left_on' => '2025-06-30']);
        $export = fn (): PersonalDataExportDTO => $this->personalDataSource()->exportFor($this->subjectOf($user));

        $real = $export();
        $this->assertSame('30/06/2025', $real->records[0]->fields['Fecha de baja']);
        $this->assertFalse($real->data['members'][0]['left_on_is_estimated']);

        $this->forgetLeavingDay($member, '2025-02-01 10:00:00');
        $estimated = $export();
        $this->assertSame('01/02/2025 (estimada, no consta el día exacto)', $estimated->records[0]->fields['Fecha de baja']);
        $this->assertSame(['2025-02-01', true], [$estimated->data['members'][0]['left_on'], $estimated->data['members'][0]['left_on_is_estimated']]);

        $this->stored($member)->update(['status' => 'active']);
        $back = $export();
        $this->assertArrayNotHasKey('Fecha de baja', $back->records[0]->fields);
        $this->assertNull($back->data['members'][0]['left_on_is_estimated']);
    }

    public function test_an_unreadable_period_does_not_stop_the_export(): void
    {
        [$user] = $this->accountAndRecord(['status' => 'inactive']);
        $this->app->instance(RetentionPolicyInterface::class, FakeRetentionPolicy::failing());

        $export = $this->personalDataSource()->exportFor($this->subjectOf($user));
        $this->assertStringContainsString('Si la asociación tiene un plazo', $export->records[0]->fields['Ficha bloqueada']);
        $this->assertNull($export->data['members'][0]['kept_until']);
        $this->assertNotNull($export->data['members'][0]['blocked_reason']);
    }

    public function test_the_memberships_and_payments_stay_when_the_record_is_anonymized(): void
    {
        [$user, $member] = $this->accountAndRecord(['status' => 'inactive', 'left_on' => '2010-01-01']);
        $period = $this->periodOf($member, '2009-01-01', '2009-12-31', fee: ['paid_at' => '2026-02-01 10:00:00', 'transaction_reference' => 'Lucía Prado']);

        $this->erase($this->subjectOf($user));

        $this->assertSame(1, MembershipModel::query()->withBlocked()->whereKey($period->id)->whereNull('notes')->count());
        $fee = MembershipFeeModel::query()->withBlocked()->where('membership_id', $period->id)->firstOrFail();
        $this->assertSame('30.00', $fee->amount);
        $this->assertNotNull($fee->paid_at);
        $this->assertNull($fee->transaction_reference);
        $this->assertNull($fee->notes);
    }

    /** The day it is where the site is: around midnight it is not the one now() has, in UTC */
    private function today(): CarbonImmutable
    {
        return CarbonImmutable::instance(CalendarDate::today());
    }

    /** Counted from the day they left, as the module does: adding to today the years left may give another day */
    private function keptUntil(CarbonImmutable $leftOn, int $years = 6): string
    {
        return $leftOn->addYearsNoOverflow($years)->toDateString();
    }

    private function switchPeriodOff(): void
    {
        $this->app->instance(RetentionPolicyInterface::class, FakeRetentionPolicy::defaults()->disabled(RetentionPeriodKey::FormerMembers));
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @return array{UserModel, MemberModel}
     */
    private function accountAndRecord(array $attributes = []): array
    {
        $user = UserModel::factory()->create(['email' => 'cuenta@example.test', 'email_verified_at' => now()]);

        return [$user, $this->memberWith([...$attributes, 'user_id' => $user->id])];
    }

    /** @return array<string, mixed> what is stored, but for when it was last written */
    private function contentOf(MemberModel $member): array
    {
        return array_diff_key($this->stored($member)->getAttributes(), ['updated_at' => true]);
    }

    private function subjectOf(UserModel $user): PersonalDataSubject
    {
        return PersonalDataSubject::forAccount((string) $user->id, $user->email);
    }

    private function erase(PersonalDataSubject $subject): PersonalDataErasureDTO
    {
        return DB::transaction(fn (): PersonalDataErasureDTO => $this->personalDataSource()->eraseFor($subject));
    }
}
