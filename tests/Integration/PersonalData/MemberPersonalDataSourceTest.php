<?php

declare(strict_types=1);

namespace Modules\Memberships\Tests\Integration\PersonalData;

use App\Application\Activity\Services\ActivityPublisherInterface;
use App\Application\Authorization\Services\AuthorizationServiceInterface;
use App\Application\PersonalData\Contracts\PersonalDataSourceInterface;
use App\Application\PersonalData\DTOs\PersonalDataErasureDTO;
use App\Application\Privacy\Services\RetentionPolicyInterface;
use App\Domain\Activity\Events\ActivityRecorded;
use App\Domain\PersonalData\PersonalDataErasureOutcome;
use App\Domain\PersonalData\ValueObjects\PersonalDataSubject;
use App\Domain\Privacy\Enums\RetentionPeriodKey;
use App\Domain\Privacy\Exceptions\RetentionPolicyUnavailableException;
use App\Infrastructure\Persistence\Eloquent\Models\RoleModel;
use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Modules\Memberships\Domain\Enums\MemberStatus;
use Modules\Memberships\Infrastructure\Persistence\Eloquent\Models\MemberModel;
use Modules\Memberships\Infrastructure\Persistence\Eloquent\Models\MembershipFeeModel;
use Modules\Memberships\Infrastructure\Persistence\Eloquent\Models\MembershipModel;
use Modules\Memberships\Infrastructure\Privacy\MemberPersonalDataSource;
use Modules\Memberships\Tests\Support\CreatesBlockedMembers;
use Tests\Support\PersonalData\PersonalDataPerson;
use Tests\Support\PersonalData\PersonalDataSourceTestCase;
use Tests\Support\Privacy\FakeRetentionPolicy;

require_once __DIR__.'/../../Support/CreatesBlockedMembers.php';

final class MemberPersonalDataSourceTest extends PersonalDataSourceTestCase
{
    use CreatesBlockedMembers;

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
        $period = $this->periodOf($member, now()->startOfYear()->toDateString(), now()->addMonth()->toDateString());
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

    public function test_closing_the_account_of_a_member_leaves_the_record_in_force_without_the_account(): void
    {
        [$user, $member] = $this->accountAndRecord();
        $this->periodOf($member, now()->startOfYear()->toDateString(), now()->toDateString());

        $erasure = $this->erase($this->subjectOf($user));

        $record = MemberModel::query()->findOrFail($member->id);
        $this->assertSame(MemberStatus::Active, $record->status);
        $this->assertNull($record->user_id);
        $this->assertSame('lucia@example.test', $record->email);
        $this->assertSame(PersonalDataErasureOutcome::RetainedByLaw, $erasure->outcome);
        $this->assertSame(now()->addYears(6)->year, $erasure->retainedUntil?->year);
        $this->assertStringContainsString('Sigues siendo socio', (string) $erasure->retentionReason);
    }

    public function test_a_renewal_waiting_or_a_permanent_type_is_still_a_member(): void
    {
        $renewing = $this->memberWith(['email' => 'renueva@example.test']);
        $this->periodOf($renewing, now()->addDay()->toDateString(), now()->addYear()->toDateString(), 'pending');
        $permanent = $this->memberWith(['email' => 'honor@example.test', 'member_type' => 'honorary']);

        $this->erase(PersonalDataSubject::forEmail('renueva@example.test'));
        $this->erase(PersonalDataSubject::forEmail('honor@example.test'));

        $this->assertFalse($this->stored($renewing)->isBlocked());
        $this->assertFalse($this->stored($permanent)->isBlocked());
    }

    public function test_the_record_of_who_is_no_longer_a_member_is_blocked_that_day(): void
    {
        [$user, $member] = $this->accountAndRecord();
        $this->periodOf($member, '2020-01-01', '2020-12-31', 'expired');

        $erasure = $this->erase($this->subjectOf($user));

        $record = $this->stored($member);
        $this->assertTrue($record->isBlocked());
        $this->assertSame(MemberStatus::Inactive, $record->status);
        $this->assertSame(now()->timezone(config('app.display_timezone', 'Europe/Madrid'))->toDateString(), $record->left_on?->toDateString());
        $this->assertSame('Lucía', $record->first_name);
        $this->assertNull($record->user_id);
        $this->assertSame(PersonalDataErasureOutcome::RetainedByLaw, $erasure->outcome);
        $this->assertStringContainsString('queda bloqueada', (string) $erasure->retentionReason);
    }

    public function test_the_period_counts_from_the_day_they_left(): void
    {
        [$user] = $this->accountAndRecord(['status' => 'expelled', 'left_on' => now()->subYears(2)->toDateString()]);

        $this->assertSame(now()->addYears(4)->toDateString(), $this->erase($this->subjectOf($user))->retainedUntil?->toDateString());
    }

    public function test_a_record_past_its_period_is_anonymized_at_once(): void
    {
        [$user, $member] = $this->accountAndRecord(['status' => 'inactive', 'left_on' => now()->subYears(7)->toDateString()]);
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

    public function test_somebody_with_no_record_needs_no_period(): void
    {
        $this->app->instance(RetentionPolicyInterface::class, FakeRetentionPolicy::failing());

        $this->assertSame(PersonalDataErasureOutcome::Erased, $this->erase($this->subjectOf(UserModel::factory()->create()))->outcome);
    }

    public function test_the_site_chooses_the_period(): void
    {
        $this->app->instance(RetentionPolicyInterface::class, FakeRetentionPolicy::defaults()->with(RetentionPeriodKey::FormerMembers, 10));
        [$user] = $this->accountAndRecord(['status' => 'inactive', 'left_on' => now()->subYears(7)->toDateString()]);

        $this->assertSame(now()->addYears(3)->toDateString(), $this->erase($this->subjectOf($user))->retainedUntil?->toDateString());
    }

    /** Erasing writes the record, which must not begin its period again */
    public function test_one_who_left_before_the_day_was_kept_keeps_counting_from_then(): void
    {
        [$user, $member] = $this->accountAndRecord(['status' => 'inactive']);
        $this->forgetLeavingDay($member, now()->subYears(2)->format('Y-m-d 10:00:00'));

        $first = $this->erase($this->subjectOf($user));

        $this->assertSame(now()->addYears(4)->toDateString(), $first->retainedUntil?->toDateString());
        $this->assertSame(now()->subYears(2)->toDateString(), $this->stored($member)->left_on?->toDateString());
        $this->assertNull($this->stored($member)->user_id);
    }

    public function test_one_who_left_before_the_day_was_kept_is_anonymized_when_its_period_is_over(): void
    {
        [$user, $member] = $this->accountAndRecord(['status' => 'inactive']);
        $this->forgetLeavingDay($member, now()->subYears(7)->format('Y-m-d 10:00:00'));

        $this->assertSame(PersonalDataErasureOutcome::Anonymized, $this->erase($this->subjectOf($user))->outcome);
        $this->assertSame(now()->subYears(7)->toDateString(), $this->stored($member)->left_on?->toDateString());
    }

    public function test_a_blocked_record_with_a_membership_that_has_not_ended_is_kept_from_today(): void
    {
        [$user, $member] = $this->accountAndRecord(['status' => 'inactive', 'left_on' => '2010-01-01']);
        $this->periodOf($member, now()->startOfYear()->toDateString(), now()->toDateString());

        $kept = now()->addYears(6)->toDateString();
        $this->assertSame($kept, $this->personalDataSource()->exportFor($this->subjectOf($user))->data['members'][0]['kept_until']);
        $this->assertSame($kept, $this->erase($this->subjectOf($user))->retainedUntil?->toDateString());
        $this->assertNull($this->stored($member)->anonymized_at);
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

        $export = $this->personalDataSource()->exportFor($this->subjectOf($user));
        $this->assertCount(1, $export->data['members']);
        $this->assertStringNotContainsString('Lucía', (string) json_encode([$export->data, $export->records], JSON_UNESCAPED_UNICODE));

        $this->erase($this->subjectOf($user));

        $this->assertTrue($this->stored($own)->isBlocked());
        $this->assertFalse($this->stored($child)->isBlocked());
    }

    public function test_several_records_with_the_address_are_neither_handed_over_nor_touched(): void
    {
        $user = UserModel::factory()->create(['email' => 'familia@example.test', 'email_verified_at' => now()]);
        $records = [$this->memberWith(['email' => 'familia@example.test']), $this->memberWith(['first_name' => 'Marta', 'email' => 'FAMILIA@example.test', 'status' => 'inactive', 'left_on' => '2010-01-01'])];
        $before = array_map(fn (MemberModel $member): array => $this->stored($member)->getAttributes(), $records);

        foreach ([$this->subjectOf($user), PersonalDataSubject::forEmail('familia@example.test')] as $subject) {
            $export = $this->personalDataSource()->exportFor($subject);
            $this->assertSame(['notice'], array_keys($export->data));
            $this->assertStringContainsString('más de una ficha', $export->records[0]->fields['Aviso']);
            $said = (string) json_encode([$export->data, $export->records], JSON_UNESCAPED_UNICODE);

            foreach (['Lucía', 'Marta', 'Prado', $records[0]->member_number, '2010'] as $detail) {
                $this->assertStringNotContainsString($detail, $said);
            }

            $erasure = $this->erase($subject);
            $this->assertSame(PersonalDataErasureOutcome::RetainedByLaw, $erasure->outcome);
            $this->assertSame(now()->addYears(6)->toDateString(), $erasure->retainedUntil?->toDateString());
            $this->assertStringContainsString('más de una ficha', (string) $erasure->retentionReason);
            $this->assertSame($before, array_map(fn (MemberModel $member): array => $this->stored($member)->getAttributes(), $records));
        }
    }

    /** The account stays, with a role and years its record no longer gives */
    public function test_blocking_the_record_of_an_account_that_stays_tells_the_role_and_the_years(): void
    {
        RoleModel::firstOrCreate(['name' => 'socio'], ['display_name' => 'Socio']);
        config()->set('modules.settings.memberships.enable_role_assignment', true);
        $account = UserModel::factory()->create();
        $this->periodOf($this->memberWith(['user_id' => $account->id]), '2020-01-01', '2020-12-31', 'expired');
        $this->app->make(AuthorizationServiceInterface::class)->assignRole($account, 'socio');
        $events = Event::fake([ActivityRecorded::class]);
        $this->app->forgetInstance(ActivityPublisherInterface::class);

        $this->erase(PersonalDataSubject::forEmail('lucia@example.test'));

        $this->assertFalse($account->roles()->where('name', 'socio')->exists());
        $years = $events->dispatched(ActivityRecorded::class, static fn (ActivityRecorded $event): bool => $event->sourceType === 'memberships.year');
        $this->assertSame([$account->id.':2020'], $years->map(static fn (array $event): string => $event[0]->subjectId)->unique()->values()->all());
    }

    public function test_an_unverified_address_finds_nothing(): void
    {
        $user = UserModel::factory()->create(['email' => 'lucia@example.test']);
        $this->memberWith();

        $this->assertTrue($this->personalDataSource()->exportFor(PersonalDataSubject::forAccount((string) $user->id))->isEmpty());
    }

    public function test_the_export_says_what_people_read_and_hides_the_marks_of_the_module(): void
    {
        [$user, $member] = $this->accountAndRecord(['status' => 'inactive', 'left_on' => now()->toDateString()]);
        $this->periodOf($member, fee: ['paid_at' => '2026-02-01 10:00:00', 'payment_method' => 'cash']);

        $export = $this->personalDataSource()->exportFor($this->subjectOf($user));
        $fields = $export->records[0]->fields;

        $this->assertSame('Ficha de socio '.$member->member_number, $export->records[0]->title);
        $this->assertSame('Inactivo', $fields['Estado']);
        $this->assertSame('Prefiere el teléfono', $fields['Notas']);
        $this->assertStringContainsString(now()->addYears(6)->format('d/m/Y'), $fields['Ficha bloqueada']);
        $this->assertSame('Lucía paga en mano', $export->records[1]->fields['Notas']);
        $this->assertSame('30,00 EUR', $export->records[2]->fields['Importe']);
        $this->assertSame('Efectivo', $export->records[2]->fields['Método de pago']);
        $data = $export->data['members'][0];
        $this->assertTrue($data['blocked']);
        $this->assertStringContainsString('ya no eres socio', $data['blocked_reason']);
        $this->assertSame(now()->addYears(6)->toDateString(), $data['kept_until']);
        $json = (string) json_encode($export->data);
        $this->assertStringNotContainsString('NOTIFIED', $json);
        $this->assertStringNotContainsString($member->id, $json);
        $this->assertStringNotContainsString((string) $user->id, $json);
    }

    public function test_an_unreadable_period_does_not_stop_the_export(): void
    {
        [$user] = $this->accountAndRecord(['status' => 'inactive']);
        $this->app->instance(RetentionPolicyInterface::class, FakeRetentionPolicy::failing());

        $export = $this->personalDataSource()->exportFor($this->subjectOf($user));
        $this->assertStringContainsString('plazo legal', $export->records[0]->fields['Ficha bloqueada']);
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

    /**
     * @param  array<string, mixed>  $attributes
     * @return array{UserModel, MemberModel}
     */
    private function accountAndRecord(array $attributes = []): array
    {
        $user = UserModel::factory()->create(['email' => 'cuenta@example.test', 'email_verified_at' => now()]);

        return [$user, $this->memberWith([...$attributes, 'user_id' => $user->id])];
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
