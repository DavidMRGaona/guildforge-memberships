<?php

declare(strict_types=1);

namespace Modules\Memberships\Tests\Integration\PersonalData;

use App\Application\PersonalData\Contracts\PersonalDataSourceInterface;
use App\Application\PersonalData\DTOs\PersonalDataErasureDTO;
use App\Application\Privacy\Services\RetentionPolicyInterface;
use App\Domain\PersonalData\PersonalDataErasureOutcome;
use App\Domain\PersonalData\ValueObjects\PersonalDataSubject;
use App\Domain\Privacy\Enums\RetentionPeriodKey;
use App\Domain\Privacy\Exceptions\RetentionPolicyUnavailableException;
use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use Illuminate\Support\Facades\DB;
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

    /** Families share an address: the record linked to the other account is theirs */
    public function test_a_record_with_the_same_address_linked_to_another_account_is_left_alone(): void
    {
        $parent = UserModel::factory()->create(['email' => 'familia@example.test', 'email_verified_at' => now()]);
        $child = UserModel::factory()->create();
        $this->memberWith(['email' => 'Familia@example.test ', 'user_id' => $child->id]);

        $this->assertTrue($this->personalDataSource()->exportFor($this->subjectOf($parent))->isEmpty());
        $this->assertSame(PersonalDataErasureOutcome::Erased, $this->erase($this->subjectOf($parent))->outcome);
        $this->assertFalse($this->personalDataSource()->exportFor($this->subjectOf($child))->isEmpty());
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
        $json = (string) json_encode($export->data);
        $this->assertStringNotContainsString('NOTIFIED', $json);
        $this->assertStringNotContainsString($member->id, $json);
        $this->assertStringNotContainsString((string) $user->id, $json);
    }

    public function test_an_unreadable_period_does_not_stop_the_export(): void
    {
        [$user] = $this->accountAndRecord(['status' => 'inactive']);
        $this->app->instance(RetentionPolicyInterface::class, FakeRetentionPolicy::failing());

        $this->assertStringContainsString('plazo legal', $this->personalDataSource()->exportFor($this->subjectOf($user))->records[0]->fields['Ficha bloqueada']);
    }

    public function test_the_memberships_and_payments_stay_when_the_record_is_anonymized(): void
    {
        [$user, $member] = $this->accountAndRecord(['status' => 'inactive', 'left_on' => '2010-01-01']);
        $period = $this->periodOf($member, fee: ['paid_at' => '2026-02-01 10:00:00', 'transaction_reference' => 'Lucía Prado']);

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
